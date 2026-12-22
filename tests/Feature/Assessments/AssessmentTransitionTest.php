<?php

use App\Domain\ApiInventory\Exceptions\ApiSpecificationLifecycleException;
use App\Domain\Assessments\Actions\CancelAssessment;
use App\Domain\Assessments\Actions\CompleteAssessment;
use App\Domain\Assessments\Actions\StartAssessment;
use App\Domain\Assessments\Actions\UpdateAssessment;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\Assessments\ScopeConfirmationHash;
use App\Domain\IAM\AuditContext;
use App\Domain\Projects\Exceptions\ApplicationLifecycleException;
use App\Domain\Projects\Exceptions\EnvironmentLifecycleException;
use App\Domain\Projects\Exceptions\ProjectLifecycleException;
use App\Domain\Tenancy\Enums\OrganizationMembershipStatus;
use App\DTOs\UpdateAssessmentDto;
use App\Events\AssessmentStarted;
use App\Models\ApiSpecification;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

// P4-T03 (ADR-0015, items 5 to 9, 12 and 21; Engineering Owner decision of
// 2026-12-13): the transitions as Actions. They have no route until P4-T04,
// so they are called directly; the 409 rendering is the exception's.

const ASSESSMENT_CANCELLATION_REASON = 'The pilot was postponed.';

/**
 * A draft that can start now: the test clock is 2026-12-13 12:00 UTC.
 *
 * @param  array<string, mixed>  $attributes
 */
function startableAssessment(array $attributes = []): Assessment
{
    return Assessment::factory()->create([
        'authorized_from' => '2026-12-13 10:00:00',
        'authorized_until' => '2026-12-13 14:00:00',
        ...$attributes,
    ]);
}

function assessmentInState(string $state): Assessment
{
    return match ($state) {
        'draft' => startableAssessment(),
        'in_progress' => Assessment::factory()->inProgress()->create(),
        'completed' => Assessment::factory()->completed()->create(),
        'cancelled' => Assessment::factory()->cancelled()->create(),
    };
}

/**
 * A user with an active membership in the assessment's organization.
 */
function assessmentActor(Assessment $assessment): User
{
    $user = User::factory()->create();
    OrganizationMembership::factory()->for($assessment->organization)->for($user)->create();

    return $user;
}

/**
 * The confirmation of the environment's authorization and the assessment's
 * window as stored now, through
 * the production algorithm: the unit vectors pin that algorithm, so the tests
 * that are not about the confirmation start with a valid one.
 */
function currentScopeConfirmation(Assessment $assessment): string
{
    $environment = Environment::findOrFail($assessment->environment_id);
    $window = Assessment::findOrFail($assessment->id);

    return ScopeConfirmationHash::hash($environment->authorized_scope, $environment->authorization_reference, $environment->responsible_membership_id, $window->authorized_from, $window->authorized_until);
}

function transitionAssessment(string $transition, Assessment $assessment, User $actor, ?Organization $organization = null): void
{
    $organization ??= $assessment->organization;
    $context = new AuditContext($actor->id);

    match ($transition) {
        'start' => StartAssessment::execute($organization, $assessment, $actor, currentScopeConfirmation($assessment), $context),
        'complete' => CompleteAssessment::execute($organization, $assessment, $actor, $context),
        'cancel' => CancelAssessment::execute($organization, $assessment, $actor, ASSESSMENT_CANCELLATION_REASON, $context),
    };
}

function startAssessmentWith(Assessment $assessment, User $actor, string $confirmation, ?Organization $organization = null): void
{
    StartAssessment::execute($organization ?? $assessment->organization, $assessment, $actor, $confirmation, new AuditContext($actor->id));
}

/**
 * The query log as "<verb> <table>[ share|update]", in order. Bindings are
 * never read.
 *
 * @return list<string>
 */
function assessmentStatements(): array
{
    return collect(DB::getQueryLog())->pluck('query')->map(function (string $query): string {
        $sql = strtolower((string) preg_replace('/\s+/', ' ', trim($query)));
        preg_match('/^(select|insert|update|delete)\b/', $sql, $verb);
        if (preg_match('/^(?:insert into|update|delete from) "?(\w+)"?/', $sql, $table) !== 1) {
            preg_match('/ from "?(\w+)"?/', $sql, $table);
        }
        $lock = preg_match('/ for (share|update)$/', $sql, $mode) === 1 ? ' '.$mode[1] : '';

        return ($verb[1] ?? 'other').' '.($table[1] ?? '?').$lock;
    })->values()->all();
}

/**
 * @param  list<string>  $statements
 * @return list<string>
 */
function assessmentLockingStatements(array $statements): array
{
    return array_values(array_filter($statements, fn (string $statement) => preg_match('/ (share|update)$/', $statement) === 1));
}

/**
 * @param  list<string>  $statements
 * @return array<int, string>
 */
function assessmentWritingStatements(array $statements): array
{
    return array_filter($statements, fn (string $statement) => preg_match('/^(insert|update|delete) /', $statement) === 1);
}

/**
 * The state each transition starts from in the tests that are not about it.
 */
function assessmentReadyFor(string $transition): Assessment
{
    return $transition === 'start' ? startableAssessment() : Assessment::factory()->inProgress()->create();
}

/**
 * @return array<string, mixed>
 */
function assessmentSnapshot(Assessment $assessment): array
{
    return (array) DB::table('assessments')->where('id', $assessment->id)->first();
}

function assessmentAncestor(Assessment $assessment, string $ancestor): Model
{
    return match ($ancestor) {
        'project' => $assessment->application->project,
        'application' => $assessment->application,
        'specification' => ApiSpecification::findOrFail($assessment->api_specification_id),
        'environment' => $assessment->environment,
    };
}

dataset('assessment transitions', ['start', 'complete', 'cancel']);

dataset('assessment ancestors', [
    'project' => ['project', ProjectLifecycleException::class],
    'application' => ['application', ApplicationLifecycleException::class],
    'specification' => ['specification', ApiSpecificationLifecycleException::class],
    'environment' => ['environment', EnvironmentLifecycleException::class],
]);

beforeEach(fn () => $this->travelTo('2026-12-13 12:00:00'));

describe('Assessment transitions', function () {
    it('starts a draft with a copy of the environment authorization', function () {
        $assessment = startableAssessment();
        $environment = $assessment->environment;
        $environment->forceFill(['authorized_scope' => 'api.staging.example.test, read-only accounts', 'authorization_reference' => 'SOW-7'])->save();
        $actor = assessmentActor($assessment);

        transitionAssessment('start', $assessment, $actor);

        $started = $assessment->fresh();
        expect($started->status)->toBe(AssessmentStatus::InProgress)
            ->and($started->authorized_scope)->toBe('api.staging.example.test, read-only accounts')
            ->and($started->authorization_reference)->toBe('SOW-7')
            ->and($started->responsible_membership_id)->toBe($environment->responsible_membership_id)
            ->and($started->started_by_membership_id)->toBe($actor->organizationMemberships()->sole()->id)
            ->and($started->started_at->toDateTimeString())->toBe('2026-12-13 12:00:00')
            ->and($started->finished_at)->toBeNull();

        $entry = AuditLog::sole();
        expect($entry->action)->toBe('assessment_started')
            ->and($entry->user_id)->toBe($actor->id)
            ->and($entry->organization_id)->toBe($assessment->organization_id)
            ->and($entry->subject_type)->toBe(Assessment::class)
            ->and($entry->subject_id)->toBe($assessment->id)
            // jsonb keeps its own key order.
            ->and($entry->meta)->toEqual([
                'environment_id' => $assessment->environment_id,
                'api_specification_version_id' => $assessment->api_specification_version_id,
                'authorized_from' => '2026-12-13T10:00:00+00:00',
                'authorized_until' => '2026-12-13T14:00:00+00:00',
                // Algorithm v2 written out: the copy and its window, as JSON, hashed.
                'authorized_scope_sha256' => hash('sha256', '["api.staging.example.test, read-only accounts","SOW-7","'.$environment->responsible_membership_id.'","2026-12-13T10:00:00.000000Z","2026-12-13T14:00:00.000000Z"]'),
            ])
            ->and(json_encode(DB::table('audit_logs')->sole()))->not->toContain('api.staging')->not->toContain('SOW-7');
    });

    it('completes an assessment in progress', function () {
        $assessment = Assessment::factory()->inProgress()->create();
        $start = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        transitionAssessment('complete', $assessment, $actor);

        $completed = $assessment->fresh();
        expect($completed->status)->toBe(AssessmentStatus::Completed)
            ->and($completed->finished_by_membership_id)->toBe($actor->organizationMemberships()->sole()->id)
            ->and($completed->finished_at->toDateTimeString())->toBe('2026-12-13 12:00:00')
            ->and($completed->cancellation_reason)->toBeNull()
            ->and($completed->authorized_scope)->toBe($start['authorized_scope'])
            ->and($completed->started_at->toDateTimeString())->toBe($start['started_at']);

        $entry = AuditLog::sole();
        expect($entry->action)->toBe('assessment_completed')
            ->and($entry->user_id)->toBe($actor->id)
            ->and($entry->organization_id)->toBe($assessment->organization_id)
            ->and($entry->subject_id)->toBe($assessment->id)
            ->and($entry->meta)->toBeNull();
    });

    it('cancels a draft or a started assessment, keeping what was started', function (string $state) {
        $assessment = assessmentInState($state);
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        transitionAssessment('cancel', $assessment, $actor);

        $cancelled = $assessment->fresh();
        expect($cancelled->status)->toBe(AssessmentStatus::Cancelled)
            ->and($cancelled->cancellation_reason)->toBe(ASSESSMENT_CANCELLATION_REASON)
            ->and($cancelled->finished_by_membership_id)->toBe($actor->organizationMemberships()->sole()->id)
            ->and($cancelled->finished_at->toDateTimeString())->toBe('2026-12-13 12:00:00');
        expect(collect(assessmentSnapshot($assessment))->only(['authorized_scope', 'authorization_reference', 'responsible_membership_id', 'started_by_membership_id', 'started_at'])->all())
            ->toBe(collect($before)->only(['authorized_scope', 'authorization_reference', 'responsible_membership_id', 'started_by_membership_id', 'started_at'])->all());

        // The reason never reaches the trail (ADR-0015, item 21).
        $entry = AuditLog::sole();
        expect($entry->action)->toBe('assessment_cancelled')
            ->and($entry->user_id)->toBe($actor->id)
            ->and($entry->organization_id)->toBe($assessment->organization_id)
            ->and($entry->subject_id)->toBe($assessment->id)
            ->and($entry->meta)->toBeNull();
    })->with(['draft', 'in_progress']);

    it('refuses every transition the lifecycle does not allow', function (string $state, string $transition, string $message) {
        $assessment = assessmentInState($state);
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        expect(fn () => transitionAssessment($transition, $assessment, $actor))
            ->toThrow(AssessmentLifecycleException::class, $message);

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with([
        'complete a draft' => ['draft', 'complete', 'from draft to completed'],
        'start twice' => ['in_progress', 'start', 'from in_progress to in_progress'],
        'start a completed one' => ['completed', 'start', 'from completed to in_progress'],
        'complete twice' => ['completed', 'complete', 'from completed to completed'],
        'cancel a completed one' => ['completed', 'cancel', 'from completed to cancelled'],
        'start a cancelled one' => ['cancelled', 'start', 'from cancelled to in_progress'],
        'complete a cancelled one' => ['cancelled', 'complete', 'from cancelled to completed'],
        'cancel twice' => ['cancelled', 'cancel', 'from cancelled to cancelled'],
    ]);

    it('renders a refused transition as 409', function () {
        $assessment = Assessment::factory()->completed()->create();

        $response = AssessmentLifecycleException::invalidTransition($assessment, AssessmentStatus::InProgress)->render();

        expect($response->getStatusCode())->toBe(409)
            ->and(json_decode((string) $response->getContent(), true))
            ->toBe(['message' => 'The assessment cannot go from completed to in_progress.']);
    });
});

describe('Assessment start preconditions', function () {
    it('refuses to start without a whole authorized window', function (array $window) {
        $assessment = startableAssessment($window);
        $before = assessmentSnapshot($assessment);

        expect(fn () => transitionAssessment('start', $assessment, assessmentActor($assessment)))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment has no authorized window.');

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with([
        'no window' => [['authorized_from' => null, 'authorized_until' => null]],
        'no end' => [['authorized_until' => null]],
        'no beginning' => [['authorized_from' => null]],
    ]);

    it('refuses to start outside the authorized window', function (string $now) {
        $assessment = startableAssessment();
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);
        $this->travelTo($now);

        expect(fn () => transitionAssessment('start', $assessment, $actor))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment is outside its authorized window.');

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with(['one second before it opens' => '2026-12-13 09:59:59', 'one second after it closes' => '2026-12-13 14:00:01']);

    it('starts at either end of the authorized window', function (string $now) {
        $assessment = startableAssessment();
        $actor = assessmentActor($assessment);
        $this->travelTo($now);

        transitionAssessment('start', $assessment, $actor);

        expect($assessment->fresh()->status)->toBe(AssessmentStatus::InProgress);
    })->with(['when it opens' => '2026-12-13 10:00:00', 'when it closes' => '2026-12-13 14:00:00']);

    it('refuses to start when the environment responsible is not active', function () {
        $assessment = startableAssessment();
        $assessment->environment->responsible->forceFill(['status' => OrganizationMembershipStatus::Disabled])->save();
        $before = assessmentSnapshot($assessment);

        expect(fn () => transitionAssessment('start', $assessment, assessmentActor($assessment)))
            ->toThrow(AssessmentLifecycleException::class, 'The environment responsible has no active membership.');

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    });

    it('completes and cancels after the window has closed', function (string $transition, AssessmentStatus $status) {
        $assessment = Assessment::factory()->inProgress()->create();
        $actor = assessmentActor($assessment);
        $this->travelTo($assessment->authorized_until->addWeek());

        transitionAssessment($transition, $assessment, $actor);

        expect($assessment->fresh()->status)->toBe($status);
    })->with([
        'complete' => ['complete', AssessmentStatus::Completed],
        'cancel' => ['cancel', AssessmentStatus::Cancelled],
    ]);

    it('keeps the copy when the environment is edited after the start', function () {
        $assessment = startableAssessment();
        transitionAssessment('start', $assessment, assessmentActor($assessment));
        $copy = assessmentSnapshot($assessment);

        $assessment->environment->forceFill(['authorized_scope' => 'production.example.test', 'authorization_reference' => 'SOW-9'])->save();

        expect(assessmentSnapshot($assessment))->toBe($copy);
    });

    // The copy is the scope in force when the lock is taken (ADR-0015, item 8),
    // not whatever the caller's model happened to load earlier.
    it('copies the environment row it locked, not the one already in memory', function () {
        $assessment = startableAssessment();
        $assessment->load('environment');
        DB::table('environments')->where('id', $assessment->environment_id)
            ->update(['authorized_scope' => 'api.staging.example.test, edited just before the start', 'authorization_reference' => 'SOW-11']);

        transitionAssessment('start', $assessment, assessmentActor($assessment));

        $started = $assessment->fresh();
        expect($started->authorized_scope)->toBe('api.staging.example.test, edited just before the start')
            ->and($started->authorization_reference)->toBe('SOW-11');
    });
});

describe('Assessment text that says nothing', function () {
    // Engineering Owner decision of 2026-12-13 (U5/S2): 422 for a value that
    // is empty after trim(). The database CHECKs still accept it (ENG-FIND-038).
    it('refuses a cancellation reason that is empty after trimming', function (string $state, string $reason) {
        $assessment = assessmentInState($state);
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        expect(fn () => CancelAssessment::execute($assessment->organization, $assessment, $actor, $reason, new AuditContext($actor->id)))
            ->toThrow(function (ValidationException $exception) {
                expect($exception->status)->toBe(422)
                    ->and($exception->errors())->toBe(['cancellation_reason' => ['The cancellation reason is required.']]);
            });

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with(['draft', 'in_progress'])->with(['empty' => '', 'spaces' => '   ', 'newline and tab' => "\n\t"]);

    // The reason check runs before any lock or read, so a blank reason is a
    // 422 even where the transition itself would be a 409.
    it('refuses a blank cancellation reason before looking at the state', function () {
        $assessment = assessmentInState('completed');
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        expect(fn () => CancelAssessment::execute($assessment->organization, $assessment, $actor, '   ', new AuditContext($actor->id)))
            ->toThrow(function (ValidationException $exception) {
                expect($exception->status)->toBe(422)
                    ->and($exception->errors())->toBe(['cancellation_reason' => ['The cancellation reason is required.']]);
            });

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    });

    it('stores a valid cancellation reason exactly as given', function () {
        $assessment = assessmentInState('draft');
        $actor = assessmentActor($assessment);

        CancelAssessment::execute($assessment->organization, $assessment, $actor, '  The pilot was postponed.  ', new AuditContext($actor->id));

        expect($assessment->fresh()->cancellation_reason)->toBe('  The pilot was postponed.  ');
    });

    // The environment request refuses a blank scope over HTTP, so the row is
    // changed directly, as a seeder, tinker or a later bug could. The
    // environment is loaded first with its valid scope, so the check must
    // read the locked row, not the model the caller already holds.
    it('refuses to start when the environment scope is empty after trimming', function (string $scope) {
        $assessment = startableAssessment();
        $assessment->load('environment');
        DB::table('environments')->where('id', $assessment->environment_id)->update(['authorized_scope' => $scope]);
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        expect(fn () => transitionAssessment('start', $assessment, $actor))
            ->toThrow(function (ValidationException $exception) {
                expect($exception->status)->toBe(422)
                    ->and($exception->errors())->toBe(['authorized_scope' => ['The environment has no authorized scope to start from.']]);
            });

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with(['empty' => '', 'spaces' => '   ', 'newline and tab' => "\n\t"]);
});

describe('Assessment under an archived ancestor', function () {
    it('freezes every transition', function (string $ancestor, string $exception, string $transition) {
        $assessment = assessmentReadyFor($transition);
        assessmentAncestor($assessment, $ancestor)->forceFill(['archived_at' => now()])->save();
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        expect(fn () => transitionAssessment($transition, $assessment, $actor))->toThrow($exception);

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with('assessment ancestors')->with('assessment transitions');

    it('releases the assessment when the ancestor is restored', function (string $ancestor) {
        $assessment = startableAssessment();
        $model = assessmentAncestor($assessment, $ancestor);
        $model->forceFill(['archived_at' => now()])->save();
        $model->forceFill(['archived_at' => null])->save();

        transitionAssessment('start', $assessment, assessmentActor($assessment));

        expect($assessment->fresh()->status)->toBe(AssessmentStatus::InProgress);
    })->with(['project', 'application', 'specification', 'environment']);
});

describe('Assessment transition locks and audit', function () {
    it('locks the ancestors shared, top-down, and the assessment for update', function (string $transition, array $expected) {
        $assessment = assessmentReadyFor($transition);
        $actor = assessmentActor($assessment);
        DB::enableQueryLog();

        transitionAssessment($transition, $assessment, $actor);

        $locks = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query) => preg_match('/ for (share|update)$/', $query) === 1)
            ->map(function (string $query) {
                preg_match('/from "(\w+)"/', $query, $table);
                preg_match('/ for (share|update)$/', $query, $mode);

                return $table[1].' '.$mode[1];
            })
            ->values()
            ->all();
        expect($locks)->toBe($expected);
    })->with([
        'start' => ['start', [
            'projects share', 'applications share', 'api_specifications share', 'environments share',
            'assessments update', 'organization_memberships share',
        ]],
        'complete' => ['complete', ['projects share', 'applications share', 'api_specifications share', 'environments share', 'assessments update']],
        'cancel' => ['cancel', ['projects share', 'applications share', 'api_specifications share', 'environments share', 'assessments update']],
    ]);

    it('undoes the transition when its audit entry cannot be stored', function (string $transition) {
        $assessment = assessmentReadyFor($transition);
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);
        AuditLog::creating(fn () => throw new RuntimeException('Audit storage unavailable.'));

        expect(fn () => transitionAssessment($transition, $assessment, $actor))
            ->toThrow(RuntimeException::class, 'Audit storage unavailable.');

        expect(assessmentSnapshot($assessment))->toBe($before);
    })->with('assessment transitions');
});

describe('Assessment transition isolation', function () {
    it('does not reach an assessment of another organization', function (string $transition) {
        $assessment = assessmentReadyFor($transition);
        $before = assessmentSnapshot($assessment);
        $outsider = User::factory()->create();
        $otherOrganization = organizationFor($outsider);

        expect(fn () => transitionAssessment($transition, $assessment, $outsider, $otherOrganization))
            ->toThrow(ModelNotFoundException::class);

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with('assessment transitions');

    // A user may belong to several organizations; the transition records the
    // membership of the assessment's own.
    it('records the actor membership of this organization when the actor belongs to others too', function (string $transition, string $column, AssessmentStatus $status) {
        $assessment = assessmentReadyFor($transition);
        $actor = assessmentActor($assessment);
        organizationFor($actor);

        transitionAssessment($transition, $assessment, $actor);

        $changed = $assessment->fresh();
        expect($changed->status)->toBe($status)
            ->and($changed->{$column})->toBe($actor->organizationMemberships()->whereBelongsTo($assessment->organization)->sole()->id);
    })->with([
        'start' => ['start', 'started_by_membership_id', AssessmentStatus::InProgress],
        'complete' => ['complete', 'finished_by_membership_id', AssessmentStatus::Completed],
        'cancel' => ['cancel', 'finished_by_membership_id', AssessmentStatus::Cancelled],
    ]);

    it('needs the actor to be a member of the organization', function (string $transition) {
        $assessment = assessmentReadyFor($transition);
        $before = assessmentSnapshot($assessment);

        expect(fn () => transitionAssessment($transition, $assessment, User::factory()->create()))
            ->toThrow(ModelNotFoundException::class);

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with('assessment transitions');
});

// P4-T05 (G1): each second call holds a model loaded before the first call
// ran, so the decision must come from the row the Action locks. These run one
// after the other in a single connection; they show the sequential outcome of
// both arrival orders, not a concurrent run.
describe('Assessment decisions taken on the locked row', function () {
    it('refuses a second start from a model loaded before the first one', function () {
        $assessment = startableAssessment();
        $stale = Assessment::findOrFail($assessment->id);
        $first = assessmentActor($assessment);
        $second = assessmentActor($assessment);

        transitionAssessment('start', $assessment, $first);

        expect(fn () => transitionAssessment('start', $stale, $second))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment cannot go from in_progress to in_progress.');

        $final = $assessment->fresh();
        expect($final->status)->toBe(AssessmentStatus::InProgress)
            ->and($final->started_by_membership_id)->toBe($first->organizationMemberships()->sole()->id)
            ->and(AuditLog::where('action', 'assessment_started')->count())->toBe(1);
    });

    it('refuses a second cancel from a model loaded before the first one, keeping the first reason', function () {
        $assessment = startableAssessment();
        $stale = Assessment::findOrFail($assessment->id);
        $first = assessmentActor($assessment);
        $second = assessmentActor($assessment);

        CancelAssessment::execute($assessment->organization, $assessment, $first, 'First reason.', new AuditContext($first->id));

        expect(fn () => CancelAssessment::execute($stale->organization, $stale, $second, 'Second reason.', new AuditContext($second->id)))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment cannot go from cancelled to cancelled.');

        $final = $assessment->fresh();
        expect($final->status)->toBe(AssessmentStatus::Cancelled)
            ->and($final->cancellation_reason)->toBe('First reason.')
            ->and($final->finished_by_membership_id)->toBe($first->organizationMemberships()->sole()->id)
            ->and(AuditLog::where('action', 'assessment_cancelled')->count())->toBe(1);
    });

    it('refuses to cancel from a stale model an assessment already completed', function () {
        $assessment = Assessment::factory()->inProgress()->create();
        $stale = Assessment::findOrFail($assessment->id);
        $first = assessmentActor($assessment);
        $second = assessmentActor($assessment);

        transitionAssessment('complete', $assessment, $first);

        expect(fn () => transitionAssessment('cancel', $stale, $second))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment cannot go from completed to cancelled.');

        $final = $assessment->fresh();
        expect($final->status)->toBe(AssessmentStatus::Completed)
            ->and($final->cancellation_reason)->toBeNull()
            ->and($final->finished_by_membership_id)->toBe($first->organizationMemberships()->sole()->id)
            ->and(AuditLog::where('action', 'assessment_completed')->count())->toBe(1)
            ->and(AuditLog::where('action', 'assessment_cancelled')->count())->toBe(0);
    });

    it('refuses to complete from a stale model an assessment already cancelled', function () {
        $assessment = Assessment::factory()->inProgress()->create();
        $stale = Assessment::findOrFail($assessment->id);
        $first = assessmentActor($assessment);
        $second = assessmentActor($assessment);

        transitionAssessment('cancel', $assessment, $first);

        expect(fn () => transitionAssessment('complete', $stale, $second))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment cannot go from cancelled to completed.');

        $final = $assessment->fresh();
        expect($final->status)->toBe(AssessmentStatus::Cancelled)
            ->and($final->cancellation_reason)->toBe(ASSESSMENT_CANCELLATION_REASON)
            ->and($final->finished_by_membership_id)->toBe($first->organizationMemberships()->sole()->id)
            ->and(AuditLog::where('action', 'assessment_cancelled')->count())->toBe(1)
            ->and(AuditLog::where('action', 'assessment_completed')->count())->toBe(0);
    });

    // Edit first, cancel second: the cancel keeps the edit, no lost update.
    it('cancels from a stale model a draft edited in between, keeping the new title', function () {
        $assessment = startableAssessment();
        $stale = Assessment::findOrFail($assessment->id);
        $first = assessmentActor($assessment);
        $second = assessmentActor($assessment);

        UpdateAssessment::execute($assessment->organization, $assessment, new UpdateAssessmentDto(['title' => 'Renamed']), new AuditContext($first->id));
        transitionAssessment('cancel', $stale, $second);

        $final = $assessment->fresh();
        expect($final->status)->toBe(AssessmentStatus::Cancelled)
            ->and($final->title)->toBe('Renamed')
            ->and($final->finished_by_membership_id)->toBe($second->organizationMemberships()->sole()->id)
            ->and(AuditLog::where('action', 'assessment_updated')->count())->toBe(1)
            ->and(AuditLog::where('action', 'assessment_updated')->sole()->meta['fields'])->toBe(['title'])
            ->and(AuditLog::where('action', 'assessment_cancelled')->count())->toBe(1);
    });

    // Cancel first, edit second: the edit is refused (409 over HTTP).
    it('refuses to edit from a stale model a draft cancelled in between', function () {
        $assessment = startableAssessment();
        $title = $assessment->title;
        $stale = Assessment::findOrFail($assessment->id);
        $first = assessmentActor($assessment);
        $second = assessmentActor($assessment);

        transitionAssessment('cancel', $assessment, $first);

        expect(fn () => UpdateAssessment::execute($stale->organization, $stale, new UpdateAssessmentDto(['title' => 'Renamed']), new AuditContext($second->id)))
            ->toThrow(AssessmentLifecycleException::class, 'The assessment can only be edited in draft, not in cancelled.');

        $final = $assessment->fresh();
        expect($final->status)->toBe(AssessmentStatus::Cancelled)
            ->and($final->title)->toBe($title)
            ->and(AuditLog::where('action', 'assessment_updated')->count())->toBe(0)
            ->and(AuditLog::where('action', 'assessment_cancelled')->count())->toBe(1);
    });
});

describe('Assessment update locks', function () {
    // P4-T05 (G2): the same order as the transitions (AssessmentLock).
    it('locks the ancestors shared, top-down, and the assessment for update when a draft is edited', function () {
        $assessment = startableAssessment();
        $actor = assessmentActor($assessment);
        $organization = $assessment->organization;
        DB::enableQueryLog();

        UpdateAssessment::execute($organization, $assessment, new UpdateAssessmentDto(['title' => 'Renamed']), new AuditContext($actor->id));

        $locks = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query) => preg_match('/ for (share|update)$/', $query) === 1)
            ->map(function (string $query) {
                preg_match('/from "(\w+)"/', $query, $table);
                preg_match('/ for (share|update)$/', $query, $mode);

                return $table[1].' '.$mode[1];
            })
            ->values()
            ->all();
        expect($locks)->toBe(['projects share', 'applications share', 'api_specifications share', 'environments share', 'assessments update'])
            ->and($assessment->fresh()->title)->toBe('Renamed');
    });
});

// P4-T06 (ADR-0015, item 11; Engineering Owner decisions D1 to D3 of
// 2026-12-21): the start copies the authorization only when it receives the
// confirmation hash of the environment row it locked. The start has no route
// until P4-T07, so the 409 is the exception's own rendering.
describe('Assessment scope confirmation', function () {
    it('refuses a confirmation that does not match the locked authorization, writing nothing', function (string $case) {
        $assessment = startableAssessment();
        $assessment->environment->forceFill(['authorized_scope' => 'api.staging.example.test, read-only accounts', 'authorization_reference' => 'SOW-7'])->save();
        $current = currentScopeConfirmation($assessment);
        $confirmation = match ($case) {
            'empty' => '',
            'one digit changed' => substr($current, 0, -1).($current[63] === '0' ? '1' : '0'),
            'uppercase' => strtoupper($current),
            'padded' => " {$current}\n",
            'of another authorization' => hash('sha256', '["api.staging.example.test, read-only accounts","SOW-8","'.$assessment->environment->responsible_membership_id.'","2026-12-13T10:00:00.000000Z","2026-12-13T14:00:00.000000Z"]'),
        };
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);
        $started = [];
        // A spy, not Event::fake(): faking would also silence the audit
        // listener and make "no audit entry" prove nothing.
        Event::listen(AssessmentStarted::class, function (AssessmentStarted $event) use (&$started) {
            $started[] = $event;
        });

        expect($confirmation)->not->toBe($current);
        expect(fn () => startAssessmentWith($assessment, $actor, $confirmation))
            ->toThrow(function (AssessmentLifecycleException $exception) use ($confirmation, $current) {
                $response = $exception->render();
                expect($response->getStatusCode())->toBe(409)
                    ->and(json_decode((string) $response->getContent(), true))
                    ->toBe(['message' => 'The authorization changed since it was confirmed: read the assessment again and confirm its current scope, reference, responsible and window.']);
                expect($exception->getMessage())->not->toContain('api.staging')->not->toContain('SOW-7')->not->toContain($current);
                if (trim($confirmation) !== '') {
                    expect($exception->getMessage())->not->toContain(trim($confirmation));
                }
                expect($exception->assessment->getRelations())->toBe([])
                    ->and($exception->assessment->authorized_scope)->toBeNull();
            });

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and($assessment->fresh()->status)->toBe(AssessmentStatus::Draft)
            ->and(AuditLog::count())->toBe(0)
            ->and($started)->toBe([]);
    })->with(['empty', 'one digit changed', 'uppercase', 'padded', 'of another authorization']);

    // The G1 analogue: the caller's model was loaded, and confirmed, before
    // the row changed; the start must compare with the row it locks.
    it('compares against the environment row it locked, not the one already in memory', function () {
        $assessment = startableAssessment();
        $assessment->load('environment');
        $confirmed = ScopeConfirmationHash::hash($assessment->environment->authorized_scope, $assessment->environment->authorization_reference, $assessment->environment->responsible_membership_id, $assessment->authorized_from, $assessment->authorized_until);
        DB::table('environments')->where('id', $assessment->environment_id)->update(['authorization_reference' => 'SOW-11']);
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        expect(fn () => startAssessmentWith($assessment, $actor, $confirmed))
            ->toThrow(AssessmentLifecycleException::class, 'The authorization changed since it was confirmed');

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    });

    // EA-1 (Engineering Owner decision of 2026-12-22): the manager confirmed
    // the hash the show returned; the window was widened afterwards, through
    // the same action a member uses in draft.
    it('refuses a confirmation read before the window was edited', function () {
        $assessment = startableAssessment();
        $actor = assessmentActor($assessment);
        $stale = currentScopeConfirmation($assessment);
        UpdateAssessment::execute($assessment->organization, $assessment, new UpdateAssessmentDto(['authorized_until' => '2026-12-14 14:00:00']), new AuditContext($actor->id));
        $before = assessmentSnapshot($assessment);
        $auditEntries = AuditLog::count();
        $started = [];
        Event::listen(AssessmentStarted::class, function () use (&$started) {
            $started[] = true;
        });

        expect(fn () => startAssessmentWith($assessment, $actor, $stale))
            ->toThrow(AssessmentLifecycleException::class, 'The authorization changed since it was confirmed');

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and($assessment->fresh()->status)->toBe(AssessmentStatus::Draft)
            ->and(AuditLog::where('action', 'assessment_started')->count())->toBe(0)
            ->and(AuditLog::count())->toBe($auditEntries)
            ->and($started)->toBe([])
            ->and(currentScopeConfirmation($assessment))->not->toBe($stale);

        // The hash read after the edit is the one that starts it.
        startAssessmentWith($assessment, $actor, currentScopeConfirmation($assessment));
        expect($assessment->fresh()->status)->toBe(AssessmentStatus::InProgress);
    });

    it('answers not found, not a stale confirmation, outside the organization', function (string $case) {
        $assessment = startableAssessment();
        $before = assessmentSnapshot($assessment);
        $outsider = User::factory()->create();
        $organization = $case === 'assessment of another organization' ? organizationFor($outsider) : $assessment->organization;

        expect(fn () => startAssessmentWith($assessment, $outsider, '', $organization))
            ->toThrow(ModelNotFoundException::class);

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with(['assessment of another organization', 'actor without a membership in it']);

    // The order of the start's docblock: every earlier refusal wins over a
    // stale confirmation, the blank scope's 422 included.
    it('reports the earlier refusal, not the stale confirmation, when a precondition also fails', function (string $case) {
        $assessment = $case === 'cannot start' ? Assessment::factory()->inProgress()->create() : startableAssessment(
            $case === 'no window' ? ['authorized_from' => null, 'authorized_until' => null] : [],
        );
        match ($case) {
            'outside the window' => $this->travelTo('2026-12-13 14:00:01'),
            'inactive responsible' => $assessment->environment->responsible->forceFill(['status' => OrganizationMembershipStatus::Disabled])->save(),
            'archived environment' => $assessment->environment->forceFill(['archived_at' => now()])->save(),
            'blank scope' => DB::table('environments')->where('id', $assessment->environment_id)->update(['authorized_scope' => '   ']),
            default => null,
        };
        $before = assessmentSnapshot($assessment);
        $actor = assessmentActor($assessment);

        $refusal = expect(fn () => startAssessmentWith($assessment, $actor, hash('sha256', 'not this authorization')));

        match ($case) {
            'cannot start' => $refusal->toThrow(AssessmentLifecycleException::class, 'The assessment cannot go from in_progress to in_progress.'),
            'no window' => $refusal->toThrow(AssessmentLifecycleException::class, 'The assessment has no authorized window.'),
            'outside the window' => $refusal->toThrow(AssessmentLifecycleException::class, 'The assessment is outside its authorized window.'),
            'inactive responsible' => $refusal->toThrow(AssessmentLifecycleException::class, 'The environment responsible has no active membership.'),
            'archived environment' => $refusal->toThrow(EnvironmentLifecycleException::class),
            'blank scope' => $refusal->toThrow(function (ValidationException $exception) {
                expect($exception->status)->toBe(422)
                    ->and($exception->errors())->toBe(['authorized_scope' => ['The environment has no authorized scope to start from.']]);
            }),
        };

        expect(assessmentSnapshot($assessment))->toBe($before)
            ->and(AuditLog::count())->toBe(0);
    })->with(['cannot start', 'no window', 'outside the window', 'inactive responsible', 'archived environment', 'blank scope']);

    // D3: the audit keeps the value of the start. An event built later, for
    // an environment that has since changed, must still record the copy.
    it('records the hash of the assessment\'s frozen copy, never of its environment', function () {
        $assessment = Assessment::factory()->inProgress()->create([
            'authorized_scope' => 'copied at the start',
            'authorization_reference' => 'SOW-1',
        ]);
        $replacement = OrganizationMembership::factory()->for($assessment->organization)->create();
        $assessment->environment->forceFill([
            'authorized_scope' => 'edited later',
            'authorization_reference' => 'SOW-2',
            'responsible_membership_id' => $replacement->id,
        ])->save();
        $copyHash = ScopeConfirmationHash::hash('copied at the start', 'SOW-1', $assessment->responsible_membership_id, $assessment->authorized_from, $assessment->authorized_until);
        $environmentHash = currentScopeConfirmation($assessment);

        $meta = (new AssessmentStarted($assessment->fresh(), new AuditContext(assessmentActor($assessment)->id)))->auditEntry()['meta'];
        $windowless = ScopeConfirmationHash::hash('copied at the start', 'SOW-1', $assessment->responsible_membership_id, null, null);

        expect($assessment->responsible_membership_id)->not->toBe($replacement->id)
            ->and($copyHash)->not->toBe($environmentHash)
            ->and($meta['authorized_scope_sha256'])->toBe($copyHash)
            ->and($meta['authorized_scope_sha256'])->not->toBe($environmentHash)
            // The frozen window is part of what the entry records.
            ->and($assessment->authorized_from)->not->toBeNull()
            ->and($meta['authorized_scope_sha256'])->not->toBe($windowless);
    });
});

// P4-T06 (Engineering Owner decision D4 of 2026-12-21; Security Assurance
// finding SA-3 of P4-T05): the order of the statements on one connection.
// Evidence of the order and lock mode of each read and write, not a
// concurrency proof: nothing here interleaves two transactions (RK4 stays
// open).
describe('Assessment statement order', function () {
    it('reads the assessment only through its FOR UPDATE lock before deciding, and writes after it', function (string $operation) {
        $assessment = $operation === 'update' ? startableAssessment() : assessmentReadyFor($operation);
        $actor = assessmentActor($assessment);
        $organization = $assessment->organization;
        $context = new AuditContext($actor->id);
        $confirmation = $operation === 'start' ? currentScopeConfirmation($assessment) : '';
        DB::enableQueryLog();

        match ($operation) {
            'start' => StartAssessment::execute($organization, $assessment, $actor, $confirmation, $context),
            'complete' => CompleteAssessment::execute($organization, $assessment, $actor, $context),
            'cancel' => CancelAssessment::execute($organization, $assessment, $actor, ASSESSMENT_CANCELLATION_REASON, $context),
            'update' => UpdateAssessment::execute($organization, $assessment, new UpdateAssessmentDto(['title' => 'Renamed']), $context),
        };

        $statements = assessmentStatements();
        $lockAt = array_search('select assessments update', $statements, true);
        $writes = assessmentWritingStatements($statements);
        expect($lockAt)->toBeInt()
            ->and(array_values(array_filter(array_slice($statements, 0, (int) $lockAt), fn (string $statement) => str_starts_with($statement, 'select assessments'))))->toBe([])
            ->and($writes)->not->toBe([])
            ->and(min(array_keys($writes)))->toBeGreaterThan($lockAt);
    })->with(['start', 'complete', 'cancel', 'update']);

    it('writes only after every lock when the start succeeds', function () {
        $assessment = startableAssessment();
        $actor = assessmentActor($assessment);
        $organization = $assessment->organization;
        $confirmation = currentScopeConfirmation($assessment);
        DB::enableQueryLog();

        startAssessmentWith($assessment, $actor, $confirmation, $organization);

        $statements = assessmentStatements();
        $locks = array_filter($statements, fn (string $statement) => preg_match('/ (share|update)$/', $statement) === 1);
        $writes = assessmentWritingStatements($statements);
        expect(array_values($writes))->toBe(['update assessments', 'insert audit_logs'])
            ->and(min(array_keys($writes)))->toBeGreaterThan(max(array_keys($locks)));
    });

    it('compares the confirmation only after every lock and writes nothing when it differs', function () {
        $assessment = startableAssessment();
        $actor = assessmentActor($assessment);
        $organization = $assessment->organization;
        DB::enableQueryLog();

        expect(fn () => startAssessmentWith($assessment, $actor, hash('sha256', 'not this authorization'), $organization))
            ->toThrow(AssessmentLifecycleException::class, 'The authorization changed since it was confirmed');

        $statements = assessmentStatements();
        expect(assessmentLockingStatements($statements))->toBe([
            'select projects share', 'select applications share', 'select api_specifications share',
            'select environments share', 'select assessments update', 'select organization_memberships share',
        ])
            ->and(assessmentWritingStatements($statements))->toBe([]);
    });
});
