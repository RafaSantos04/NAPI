<?php

namespace App\Domain\Assessments\Actions;

use App\Domain\Assessments\AssessmentLock;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\IAM\AuditContext;
use App\Domain\Tenancy\Enums\OrganizationMembershipStatus;
use App\Events\AssessmentStarted;
use App\Models\Assessment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * draft → in_progress (ADR-0015, items 5, 8, 9, 10 and 12). Copies the
 * environment's current scope, reference and responsible under its lock.
 *
 * Internal until P4-T06 and P4-T07 are integrated: the scope hash
 * confirmation and the checklist are preconditions of the public start, so
 * nothing outside the tests may call this (GOVERNANCE §6.5; guarded by
 * AssessmentEntrypointTest). Engineering Owner decision of 2026-12-13,
 * option A.
 */
class StartAssessment
{
    public static function execute(Organization $organization, Assessment $assessment, User $actor, AuditContext $context): void
    {
        DB::transaction(function () use ($organization, $assessment, $actor, $context) {
            $locked = AssessmentLock::forTransition($organization, $assessment);

            if (! $locked->status->canTransitionTo(AssessmentStatus::InProgress)) {
                throw AssessmentLifecycleException::invalidTransition($locked, AssessmentStatus::InProgress);
            }

            if ($locked->authorized_from === null || $locked->authorized_until === null) {
                throw AssessmentLifecycleException::windowMissing($locked);
            }

            // Both ends included (Engineering Owner decision of 2026-12-13, U1).
            $now = now()->toImmutable();
            if ($now->lt($locked->authorized_from) || $now->gt($locked->authorized_until)) {
                throw AssessmentLifecycleException::outsideWindow($locked);
            }

            $environment = $locked->environment;

            // Active means the membership status, as when the environment
            // responsible is assigned (decision of 2026-12-13, U2).
            $responsible = OrganizationMembership::query()
                ->whereKey($environment->responsible_membership_id)
                ->whereBelongsTo($organization)
                ->where('status', OrganizationMembershipStatus::Active)
                ->sharedLock()
                ->first();

            if ($responsible === null) {
                throw AssessmentLifecycleException::responsibleInactive($locked);
            }

            // An empty scope authorizes nothing, so there is nothing to copy
            // (Engineering Owner decision of 2026-12-13, U5/S2). Read from
            // the locked row: the request validated it only when it was saved.
            if (trim($environment->authorized_scope) === '') {
                throw ValidationException::withMessages([
                    'authorized_scope' => 'The environment has no authorized scope to start from.',
                ]);
            }

            $locked->authorized_scope = $environment->authorized_scope;
            $locked->authorization_reference = $environment->authorization_reference;
            $locked->responsible_membership_id = $responsible->id;
            $locked->started_by_membership_id = $actor->organizationMemberships()->whereBelongsTo($organization)->sole()->id;
            $locked->started_at = $now;
            $locked->status = AssessmentStatus::InProgress;
            $locked->save();

            event(new AssessmentStarted($locked, $context->forOrganization($organization->id)));
        });
    }
}
