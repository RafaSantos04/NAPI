<?php

namespace App\Domain\Assessments\Actions;

use App\Domain\ApiInventory\Exceptions\ApiSpecificationLifecycleException;
use App\Domain\IAM\AuditContext;
use App\Domain\Projects\Exceptions\EnvironmentLifecycleException;
use App\Domain\Projects\ProjectTreeLock;
use App\DTOs\CreateAssessmentDto;
use App\Events\AssessmentCreated;
use App\Models\ApiSpecification;
use App\Models\ApiSpecificationVersion;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a draft (ADR-0015, items 1, 2 and 21; P4-T04). The environment and
 * the version are fixed here for good. Locks follow AssessmentLock: Project and
 * Application, then the specification and the environment, all FOR SHARE and
 * each rejected when archived (409). A version that is not of one of this
 * application's specifications is a 422 on the input.
 */
class CreateAssessment
{
    public static function execute(
        Organization $organization,
        Application $application,
        Environment $environment,
        CreateAssessmentDto $dto,
        User $actor,
        AuditContext $context,
    ): Assessment {
        return DB::transaction(function () use ($organization, $application, $environment, $dto, $actor, $context) {
            $lockedApplication = ProjectTreeLock::activeApplication($organization, $application);

            // Append-only in the database, so reading it before the lock is safe.
            $version = ApiSpecificationVersion::query()
                ->whereKey($dto->apiSpecificationVersionId)
                ->whereBelongsTo($organization)
                ->first();

            $specification = $version === null ? null : ApiSpecification::query()
                ->whereKey($version->api_specification_id)
                ->whereBelongsTo($lockedApplication)
                ->sharedLock()
                ->first();

            if ($version === null || $specification === null) {
                throw ValidationException::withMessages([
                    'api_specification_version_id' => 'The version must belong to a specification of this application.',
                ]);
            }

            if ($specification->isArchived()) {
                throw ApiSpecificationLifecycleException::archived($specification);
            }

            $lockedEnvironment = Environment::query()
                ->whereKey($environment->id)
                ->whereBelongsTo($lockedApplication)
                ->sharedLock()
                ->firstOrFail();

            if ($lockedEnvironment->isArchived()) {
                throw EnvironmentLifecycleException::archived($lockedEnvironment);
            }

            $assessment = new Assessment([
                'title' => $dto->title,
                'authorized_from' => $dto->authorizedFrom,
                'authorized_until' => $dto->authorizedUntil,
            ]);
            $assessment->organization()->associate($organization);
            $assessment->application()->associate($lockedApplication);
            $assessment->environment()->associate($lockedEnvironment);
            $assessment->version()->associate($version);
            $assessment->api_specification_id = $specification->id;
            $assessment->created_by_membership_id = $actor->organizationMemberships()->whereBelongsTo($organization)->sole()->id;
            $assessment->save();

            event(new AssessmentCreated($assessment, $context->forOrganization($organization->id)));

            return $assessment;
        });
    }
}
