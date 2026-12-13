<?php

namespace App\Domain\Assessments;

use App\Domain\ApiInventory\Exceptions\ApiSpecificationLifecycleException;
use App\Domain\Projects\Exceptions\EnvironmentLifecycleException;
use App\Domain\Projects\ProjectTreeLock;
use App\Models\ApiSpecification;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\Organization;

/**
 * The lock order of every assessment transition (ADR-0015, item 8, on the
 * order of ADR-0012): Project and Application through ProjectTreeLock, then
 * the specification and the environment, all FOR SHARE and each rejected when
 * archived, and last the assessment FOR UPDATE. One place, so the three
 * Actions cannot drift into an order that deadlocks.
 */
class AssessmentLock
{
    /**
     * Returns the locked assessment, with its locked environment loaded: the
     * start copies the scope from it. Reading the link columns before the lock
     * is safe: a trigger keeps them immutable.
     */
    public static function forTransition(Organization $organization, Assessment $assessment): Assessment
    {
        $application = ProjectTreeLock::activeApplication($organization, $assessment->application);

        $specification = ApiSpecification::query()
            ->whereKey($assessment->api_specification_id)
            ->whereBelongsTo($application)
            ->sharedLock()
            ->firstOrFail();

        if ($specification->isArchived()) {
            throw ApiSpecificationLifecycleException::archived($specification);
        }

        $environment = Environment::query()
            ->whereKey($assessment->environment_id)
            ->whereBelongsTo($application)
            ->sharedLock()
            ->firstOrFail();

        if ($environment->isArchived()) {
            throw EnvironmentLifecycleException::archived($environment);
        }

        $locked = Assessment::query()
            ->whereKey($assessment->id)
            ->whereBelongsTo($organization)
            ->whereBelongsTo($environment)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked->setRelation('environment', $environment);
    }
}
