<?php

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Models\ApiSpecification;
use App\Models\ApiSpecificationVersion;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\OrganizationMembership;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// P4-T02 (ADR-0015, items 1 to 6): what the database refuses on its own, even
// when Eloquent and the Actions are bypassed.

/**
 * A copy of $assessment's row under another id, with $attributes on top.
 *
 * @param  array<string, mixed>  $attributes
 */
function insertAssessmentRow(Assessment $assessment, array $attributes = []): void
{
    $row = (array) DB::table('assessments')->where('id', $assessment->id)->first();

    // Savepoint, so a rejected statement does not abort the test transaction.
    DB::transaction(fn () => DB::table('assessments')->insert([...$row, 'id' => (string) Str::ulid(), ...$attributes]));
}

/**
 * Parents that do not fit $assessment, one per way of not fitting.
 *
 * @return array<string, mixed>
 */
function mismatchedAssessmentLinks(Assessment $assessment, string $mismatch): array
{
    $siblingApplication = fn () => Application::factory()->for($assessment->application->project)->create();

    return match ($mismatch) {
        'environment of another application' => ['environment_id' => Environment::factory()->for($siblingApplication())->create()->id],
        'specification of another application' => [
            'api_specification_version_id' => ($version = ApiSpecificationVersion::factory()
                ->for(ApiSpecification::factory()->for($siblingApplication()), 'specification')
                ->create())->id,
            'api_specification_id' => $version->api_specification_id,
        ],
        'version of another specification' => ['api_specification_version_id' => ApiSpecificationVersion::factory()
            ->for(ApiSpecification::factory()->for($assessment->application), 'specification')
            ->create()->id],
        'application of another organization' => ['application_id' => Application::factory()->create()->id],
        'environment of another organization' => ['environment_id' => Environment::factory()->create()->id],
        'organization of another tenant' => ['organization_id' => Application::factory()->create()->organization_id],
    };
}

describe('Assessment integrity in PostgreSQL', function () {
    it('accepts an environment and a version of the same application', function () {
        $assessment = Assessment::factory()->create();

        insertAssessmentRow($assessment);

        expect(Assessment::count())->toBe(2)
            ->and($assessment->status)->toBe(AssessmentStatus::Draft)
            ->and($assessment->environment->application_id)->toBe($assessment->application_id)
            ->and($assessment->version->specification->application_id)->toBe($assessment->application_id);
    });

    it('rejects parents that do not belong together', function (string $mismatch, string $constraint) {
        $assessment = Assessment::factory()->create();
        $links = mismatchedAssessmentLinks($assessment, $mismatch);

        expect(fn () => insertAssessmentRow($assessment, $links))->toThrow(QueryException::class, $constraint);

        expect(Assessment::count())->toBe(1);
    })->with([
        ['environment of another application', 'assessments_environment_foreign'],
        ['specification of another application', 'assessments_specification_foreign'],
        ['version of another specification', 'assessments_version_foreign'],
        ['application of another organization', 'assessments_environment_foreign'],
        ['environment of another organization', 'assessments_environment_foreign'],
        ['organization of another tenant', 'assessments_environment_foreign'],
    ]);

    it('rejects a membership of another organization', function (string $column, string $constraint) {
        $assessment = Assessment::factory()->completed()->create();
        $foreignMembership = OrganizationMembership::factory()->create();

        expect(fn () => insertAssessmentRow($assessment, [$column => $foreignMembership->id]))
            ->toThrow(QueryException::class, $constraint);
    })->with([
        ['created_by_membership_id', 'assessments_creator_foreign'],
        ['responsible_membership_id', 'assessments_responsible_foreign'],
        ['started_by_membership_id', 'assessments_starter_foreign'],
        ['finished_by_membership_id', 'assessments_finisher_foreign'],
    ]);

    // The other environment, version and creator would satisfy every foreign
    // key, so only the trigger can refuse them.
    it('keeps an assessment bound to what it evaluates and to its creator', function (string $column) {
        $assessment = Assessment::factory()->create();
        $replacement = match ($column) {
            'organization_id' => Application::factory()->create()->organization_id,
            'application_id' => Application::factory()->for($assessment->application->project)->create()->id,
            'environment_id' => Environment::factory()->for($assessment->application)->create()->id,
            'api_specification_id' => ApiSpecification::factory()->for($assessment->application)->create()->id,
            'api_specification_version_id' => ApiSpecificationVersion::factory()->for($assessment->version->specification, 'specification')->create()->id,
            'created_by_membership_id' => OrganizationMembership::factory()->create(['organization_id' => $assessment->organization_id])->id,
        };

        expect(fn () => DB::transaction(fn () => DB::table('assessments')->where('id', $assessment->id)->update([$column => $replacement])))
            ->toThrow(QueryException::class, "assessments.{$column} is immutable");

        expect($assessment->fresh()->{$column})->toBe($assessment->{$column});
    })->with([
        'organization_id',
        'application_id',
        'environment_id',
        'api_specification_id',
        'api_specification_version_id',
        'created_by_membership_id',
    ]);

    it('never deletes an assessment', function () {
        $assessment = Assessment::factory()->create();

        expect(fn () => DB::transaction(fn () => DB::table('assessments')->where('id', $assessment->id)->delete()))
            ->toThrow(QueryException::class, 'assessments is append-only');

        $this->assertModelExists($assessment);
    });

    it('does not delete an environment that was assessed', function () {
        $assessment = Assessment::factory()->create();

        expect(fn () => DB::transaction(fn () => DB::table('environments')->where('id', $assessment->environment_id)->delete()))
            ->toThrow(QueryException::class, 'assessments_environment_foreign');
    });
});

describe('Assessment state coherence in PostgreSQL', function () {
    it('accepts every state the lifecycle reaches', function (string $state, AssessmentStatus $status) {
        $factory = Assessment::factory();

        $assessment = match ($state) {
            'draft' => $factory->create(),
            'in progress' => $factory->inProgress()->create(),
            'completed' => $factory->completed()->create(),
            'cancelled before the start' => $factory->cancelled()->create(),
            'cancelled after the start' => $factory->inProgress()->cancelled()->create(),
        };

        expect($assessment->fresh()->status)->toBe($status);
    })->with([
        ['draft', AssessmentStatus::Draft],
        ['in progress', AssessmentStatus::InProgress],
        ['completed', AssessmentStatus::Completed],
        ['cancelled before the start', AssessmentStatus::Cancelled],
        ['cancelled after the start', AssessmentStatus::Cancelled],
    ]);

    it('rejects a row whose columns contradict its state', function (string $state, array $attributes, string $constraint) {
        $factory = Assessment::factory();
        $assessment = $state === 'draft' ? $factory->create() : $factory->{$state}()->create();

        expect(fn () => insertAssessmentRow($assessment, $attributes))->toThrow(QueryException::class, $constraint);
    })->with([
        'unknown status' => ['draft', ['status' => 'reopened'], 'assessments_status_check'],
        'window that ends before it starts' => ['draft', ['authorized_from' => '2026-12-02 10:00:00', 'authorized_until' => '2026-12-02 09:00:00'], 'assessments_window_check'],
        'empty window' => ['draft', ['authorized_from' => '2026-12-02 10:00:00', 'authorized_until' => '2026-12-02 10:00:00'], 'assessments_window_check'],
        'draft with a scope' => ['draft', ['authorized_scope' => 'staging.example.test'], 'assessments_start_check'],
        'draft with an authorization reference' => ['draft', ['authorization_reference' => 'SOW-1'], 'assessments_start_check'],
        'draft with a start date' => ['draft', ['started_at' => '2026-12-02 10:00:00'], 'assessments_start_check'],
        'draft with a whole start' => ['inProgress', ['status' => 'draft'], 'assessments_start_check'],
        'started without a scope' => ['inProgress', ['authorized_scope' => null], 'assessments_start_check'],
        'started without a responsible' => ['inProgress', ['responsible_membership_id' => null], 'assessments_start_check'],
        'started without its author' => ['inProgress', ['started_by_membership_id' => null], 'assessments_start_check'],
        'started without a date' => ['inProgress', ['started_at' => null], 'assessments_start_check'],
        'started without the beginning of the window' => ['inProgress', ['authorized_from' => null], 'assessments_start_check'],
        'started without the end of the window' => ['inProgress', ['authorized_until' => null], 'assessments_start_check'],
        'completed without ever starting' => ['cancelled', ['status' => 'completed', 'cancellation_reason' => null], 'assessments_start_check'],
        'cancelled with half a start' => ['cancelled', ['started_at' => '2026-12-02 10:00:00'], 'assessments_start_check'],
        'cancelled before the start with an authorization reference' => ['cancelled', ['authorization_reference' => 'SOW-1'], 'assessments_start_check'],
        'in progress with an end date' => ['inProgress', ['finished_at' => '2026-12-02 10:00:00'], 'assessments_finish_check'],
        'completed without its author' => ['completed', ['finished_by_membership_id' => null], 'assessments_finish_check'],
        'completed without a date' => ['completed', ['finished_at' => null], 'assessments_finish_check'],
        'completed with a cancellation reason' => ['completed', ['cancellation_reason' => 'Changed our minds'], 'assessments_cancellation_check'],
        'cancelled without a reason' => ['cancelled', ['cancellation_reason' => null], 'assessments_cancellation_check'],
    ]);

    it('does not mass assign the state, the links or the authorship', function (string $column) {
        expect(fn () => new Assessment([$column => 'x']))->toThrow(MassAssignmentException::class);
    })->with([
        'status', 'organization_id', 'application_id', 'environment_id', 'api_specification_id', 'api_specification_version_id',
        'created_by_membership_id', 'authorized_scope', 'authorization_reference', 'responsible_membership_id',
        'started_by_membership_id', 'started_at', 'finished_by_membership_id', 'finished_at', 'cancellation_reason',
    ]);
});
