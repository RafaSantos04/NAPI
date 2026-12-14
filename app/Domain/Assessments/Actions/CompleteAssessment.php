<?php

namespace App\Domain\Assessments\Actions;

use App\Domain\Assessments\AssessmentLock;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\IAM\AuditContext;
use App\Events\AssessmentCompleted;
use App\Models\Assessment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * in_progress → completed (ADR-0015, items 5, 8 and 9). The window is not
 * checked: the report often comes after the test (item 12).
 *
 * Internal until P4-T07 is integrated: "no pending checklist item" is a
 * precondition of the public complete, so nothing outside the tests may call
 * this (GOVERNANCE §6.5; guarded by AssessmentEntrypointTest).
 */
class CompleteAssessment
{
    public static function execute(Organization $organization, Assessment $assessment, User $actor, AuditContext $context): void
    {
        DB::transaction(function () use ($organization, $assessment, $actor, $context) {
            $locked = AssessmentLock::forTransition($organization, $assessment);

            if (! $locked->status->canTransitionTo(AssessmentStatus::Completed)) {
                throw AssessmentLifecycleException::invalidTransition($locked, AssessmentStatus::Completed);
            }

            $locked->finished_by_membership_id = $actor->organizationMemberships()->whereBelongsTo($organization)->sole()->id;
            $locked->finished_at = now()->toImmutable();
            $locked->status = AssessmentStatus::Completed;
            $locked->save();

            event(new AssessmentCompleted($locked, $context->forOrganization($organization->id)));
        });
    }
}
