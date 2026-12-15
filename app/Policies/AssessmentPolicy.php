<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;

/**
 * Listing, showing, updating and cancelling are shallow, under the
 * organization only; creating is nested under the environment (ADR-0015, item
 * 20). The composite foreign keys hold the rest of the chain in the database.
 */
class AssessmentPolicy
{
    public function viewAny(User $user, Organization $organization): bool
    {
        return $user->hasPermission('assessments.view', $organization);
    }

    public function view(User $user, Assessment $assessment, Organization $organization): bool
    {
        return $assessment->organization_id === $organization->id
            && $user->hasPermission('assessments.view', $organization);
    }

    public function create(User $user, Environment $environment, Application $application, Project $project, Organization $organization): bool
    {
        return $environment->application_id === $application->id
            && $environment->organization_id === $organization->id
            && $application->project_id === $project->id
            && $application->organization_id === $organization->id
            && $project->organization_id === $organization->id
            && $user->hasPermission('assessments.create', $organization);
    }

    public function update(User $user, Assessment $assessment, Organization $organization): bool
    {
        return $assessment->organization_id === $organization->id
            && $user->hasPermission('assessments.update', $organization);
    }

    /**
     * `assessments.cancel` reaches any assessment of the organization;
     * `assessments.cancel_own` only one the user's membership created
     * (ADR-0015, item 18).
     */
    public function cancel(User $user, Assessment $assessment, Organization $organization): bool
    {
        if ($assessment->organization_id !== $organization->id) {
            return false;
        }

        if ($user->hasPermission('assessments.cancel', $organization)) {
            return true;
        }

        return $user->hasPermission('assessments.cancel_own', $organization)
            && $assessment->created_by_membership_id === $user->organizationMemberships()
                ->whereBelongsTo($organization)
                ->value('id');
    }
}
