<?php

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Models\Assessment;
use App\Models\OrganizationMembership;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// P4-T03 (ADR-0015, items 5 and 6): `napi_guard_assessment_history()` keeps
// the order of the lifecycle and freezes the start in PostgreSQL, even when
// the Actions are bypassed. Every refused update below is coherent with the
// CHECKs of P4-T02, so only the trigger can refuse it.

/**
 * Updates $assessment's row directly, inside a savepoint so a rejected
 * statement does not abort the test transaction.
 *
 * @param  array<string, mixed>  $attributes
 */
function updateAssessmentRow(Assessment $assessment, array $attributes): void
{
    DB::transaction(fn () => DB::table('assessments')->where('id', $assessment->id)->update($attributes));
}

/**
 * @return array<string, mixed>
 */
function assessmentRow(Assessment $assessment): array
{
    return (array) DB::table('assessments')->where('id', $assessment->id)->first();
}

/**
 * A membership of the assessment's organization, for the columns that need one.
 */
function sameTenantMembershipId(Assessment $assessment): string
{
    return OrganizationMembership::factory()->create(['organization_id' => $assessment->organization_id])->id;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function expectHistoryGuardRefusal(Assessment $assessment, array $attributes, string $message): void
{
    $before = assessmentRow($assessment);

    expect(fn () => updateAssessmentRow($assessment, $attributes))
        ->toThrow(function (QueryException $exception) use ($message) {
            expect($exception->getCode())->toBe('55000')
                ->and($exception->getMessage())->toContain($message);
        });

    expect(assessmentRow($assessment))->toBe($before);
}

describe('Assessment history guard in PostgreSQL', function () {
    it('accepts every transition of the lifecycle', function (string $from, Closure $attributes, AssessmentStatus $to) {
        $factory = Assessment::factory();
        $assessment = $from === 'draft'
            ? $factory->create(['authorized_from' => now()->subHour(), 'authorized_until' => now()->addDay()])
            : $factory->inProgress()->create();

        updateAssessmentRow($assessment, $attributes($assessment));

        expect($assessment->fresh()->status)->toBe($to);
    })->with([
        'draft → in_progress' => ['draft', fn (Assessment $assessment) => [
            'status' => 'in_progress',
            'authorized_scope' => 'staging.example.test',
            'responsible_membership_id' => sameTenantMembershipId($assessment),
            'started_by_membership_id' => sameTenantMembershipId($assessment),
            'started_at' => now(),
        ], AssessmentStatus::InProgress],
        'draft → cancelled' => ['draft', fn (Assessment $assessment) => [
            'status' => 'cancelled',
            'finished_by_membership_id' => sameTenantMembershipId($assessment),
            'finished_at' => now(),
            'cancellation_reason' => 'The pilot was postponed.',
        ], AssessmentStatus::Cancelled],
        'in_progress → completed' => ['in_progress', fn (Assessment $assessment) => [
            'status' => 'completed',
            'finished_by_membership_id' => sameTenantMembershipId($assessment),
            'finished_at' => now(),
        ], AssessmentStatus::Completed],
        'in_progress → cancelled' => ['in_progress', fn (Assessment $assessment) => [
            'status' => 'cancelled',
            'finished_by_membership_id' => sameTenantMembershipId($assessment),
            'finished_at' => now(),
            'cancellation_reason' => 'The pilot was postponed.',
        ], AssessmentStatus::Cancelled],
    ]);

    it('refuses a state the lifecycle does not reach', function (string $from, Closure $attributes, string $message) {
        $assessment = $from === 'draft'
            ? Assessment::factory()->create()
            : Assessment::factory()->inProgress()->create(['authorization_reference' => 'SOW-1']);

        expectHistoryGuardRefusal($assessment, $attributes($assessment), $message);
    })->with([
        // Every column of a completed row is filled in, so the CHECKs accept it.
        'draft → completed in one statement' => ['draft', fn (Assessment $assessment) => [
            'status' => 'completed',
            'authorized_from' => now()->subHour(),
            'authorized_until' => now()->addDay(),
            'authorized_scope' => 'staging.example.test',
            'responsible_membership_id' => sameTenantMembershipId($assessment),
            'started_by_membership_id' => sameTenantMembershipId($assessment),
            'started_at' => now(),
            'finished_by_membership_id' => sameTenantMembershipId($assessment),
            'finished_at' => now(),
        ], 'assessments.status cannot change from draft to completed'],
        // The whole start cleared, so the CHECKs see a valid draft.
        'in_progress back to draft' => ['in_progress', fn () => [
            'status' => 'draft',
            'authorized_scope' => null,
            'authorization_reference' => null,
            'responsible_membership_id' => null,
            'started_by_membership_id' => null,
            'started_at' => null,
        ], 'assessments.status cannot change from in_progress to draft'],
    ]);

    it('never changes a final row', function (string $state, Closure $attributes) {
        $assessment = match ($state) {
            'completed' => Assessment::factory()->completed()->create(),
            'cancelled after the start' => Assessment::factory()->inProgress()->cancelled()->create(),
            'cancelled before the start' => Assessment::factory()->cancelled()->create(),
        };

        expectHistoryGuardRefusal($assessment, $attributes($assessment), 'assessments row is final');
    })->with([
        'completed reopened' => ['completed', fn () => ['status' => 'in_progress', 'finished_by_membership_id' => null, 'finished_at' => null]],
        'completed back to draft' => ['completed', fn () => [
            'status' => 'draft', 'authorized_scope' => null, 'responsible_membership_id' => null,
            'started_by_membership_id' => null, 'started_at' => null, 'finished_by_membership_id' => null, 'finished_at' => null,
        ]],
        'completed then cancelled' => ['completed', fn () => ['status' => 'cancelled', 'cancellation_reason' => 'Changed our minds.']],
        'completed retitled' => ['completed', fn () => ['title' => 'Another title']],
        'completed touched without a change' => ['completed', fn (Assessment $assessment) => ['title' => $assessment->title]],
        'cancelled resumed' => ['cancelled after the start', fn () => ['status' => 'in_progress', 'finished_by_membership_id' => null, 'finished_at' => null, 'cancellation_reason' => null]],
        'cancelled then completed' => ['cancelled after the start', fn () => ['status' => 'completed', 'cancellation_reason' => null]],
        'cancelled back to draft' => ['cancelled before the start', fn () => ['status' => 'draft', 'finished_by_membership_id' => null, 'finished_at' => null, 'cancellation_reason' => null]],
        'cancelled with another reason' => ['cancelled before the start', fn () => ['cancellation_reason' => 'Another reason.']],
        'cancelled with another date' => ['cancelled before the start', fn () => ['updated_at' => now()->addMinute()]],
    ]);

    it('freezes the scope copy, the window and the start once started', function (string $column, Closure $replacement) {
        $assessment = Assessment::factory()->inProgress()->create();

        expectHistoryGuardRefusal($assessment, [$column => $replacement($assessment)], "assessments.{$column} is frozen after the start");
    })->with([
        'authorized_scope' => ['authorized_scope', fn () => 'production.example.test'],
        'authorization_reference' => ['authorization_reference', fn () => 'SOW-2'],
        'responsible_membership_id' => ['responsible_membership_id', fn (Assessment $assessment) => sameTenantMembershipId($assessment)],
        'authorized_from' => ['authorized_from', fn (Assessment $assessment) => $assessment->authorized_from->subDay()],
        'authorized_until' => ['authorized_until', fn (Assessment $assessment) => $assessment->authorized_until->addDay()],
        'started_by_membership_id' => ['started_by_membership_id', fn (Assessment $assessment) => sameTenantMembershipId($assessment)],
        'started_at' => ['started_at', fn (Assessment $assessment) => $assessment->started_at->subMinute()],
    ]);

    it('keeps the start frozen in the same statement that ends the assessment', function () {
        $assessment = Assessment::factory()->inProgress()->create();

        expectHistoryGuardRefusal($assessment, [
            'status' => 'completed',
            'finished_by_membership_id' => sameTenantMembershipId($assessment),
            'finished_at' => now(),
            'authorized_scope' => 'production.example.test',
        ], 'assessments.authorized_scope is frozen after the start');
    });

    // The title is not frozen by ADR-0015, item 6; whether it may change after
    // the draft is for P4-T04 (decision of 2026-12-13, U4).
    it('leaves a draft editable and the title of a started assessment', function (string $state, array $attributes) {
        $assessment = $state === 'draft' ? Assessment::factory()->create() : Assessment::factory()->inProgress()->create();

        updateAssessmentRow($assessment, $attributes);

        expect(assessmentRow($assessment))->toMatchArray($attributes);
    })->with([
        'draft window' => ['draft', ['authorized_from' => '2026-12-14 09:00:00', 'authorized_until' => '2026-12-20 18:00:00']],
        'draft title' => ['draft', ['title' => 'Another title']],
        'in progress title' => ['in_progress', ['title' => 'Another title']],
    ]);
});
