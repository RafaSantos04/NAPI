<?php

namespace App\Domain\Assessments\Actions;

use App\Domain\Assessments\AssessmentLock;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\IAM\AuditContext;
use App\Events\AssessmentCancelled;
use App\Models\Assessment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * draft or in_progress → cancelled (ADR-0015, items 5, 8 and 9). A started
 * assessment keeps its scope copy. The reason stays out of the audit trail
 * (item 21); its limits belong to the request that collects it (P4-T04).
 */
class CancelAssessment
{
    public static function execute(Organization $organization, Assessment $assessment, User $actor, string $reason, AuditContext $context): void
    {
        DB::transaction(function () use ($organization, $assessment, $actor, $reason, $context) {
            $locked = AssessmentLock::forTransition($organization, $assessment);

            if (! $locked->status->canTransitionTo(AssessmentStatus::Cancelled)) {
                throw AssessmentLifecycleException::invalidTransition($locked, AssessmentStatus::Cancelled);
            }

            $locked->finished_by_membership_id = $actor->organizationMemberships()->whereBelongsTo($organization)->sole()->id;
            $locked->finished_at = now()->toImmutable();
            $locked->cancellation_reason = $reason;
            $locked->status = AssessmentStatus::Cancelled;
            $locked->save();

            event(new AssessmentCancelled($locked, $context->forOrganization($organization->id)));
        });
    }
}
