<?php

namespace App\Domain\Assessments\Actions;

use App\Domain\Assessments\AssessmentLock;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\IAM\AuditContext;
use App\DTOs\UpdateAssessmentDto;
use App\Events\AssessmentUpdated;
use App\Models\Assessment;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Title and window, in draft only (ADR-0015, items 5 and 7; Engineering Owner
 * decision of 2026-12-15, T6). Anything else is a 409. The environment, the
 * version and the status are not input. Only the field names reach the audit
 * trail.
 */
class UpdateAssessment
{
    public static function execute(Organization $organization, Assessment $assessment, UpdateAssessmentDto $dto, AuditContext $context): void
    {
        DB::transaction(function () use ($organization, $assessment, $dto, $context) {
            $locked = AssessmentLock::forTransition($organization, $assessment);

            if ($locked->status !== AssessmentStatus::Draft) {
                throw AssessmentLifecycleException::notDraft($locked);
            }

            $locked->fill($dto->attributes);

            // The database refuses it too; this answers 422 instead of a 500.
            if ($locked->authorized_from !== null
                && $locked->authorized_until !== null
                && $locked->authorized_until <= $locked->authorized_from) {
                throw ValidationException::withMessages([
                    'authorized_until' => 'The authorized until must be a date after authorized from.',
                ]);
            }

            $fields = array_keys($locked->getDirty());

            if ($fields === []) {
                return;
            }

            $locked->save();
            event(new AssessmentUpdated($locked, $fields, $context->forOrganization($organization->id)));
        });
    }
}
