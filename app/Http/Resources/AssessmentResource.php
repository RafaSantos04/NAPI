<?php

namespace App\Http\Resources;

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Models\Assessment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Assessment
 */
class AssessmentResource extends JsonResource
{
    /**
     * Transform the resource into an array. In draft the scope, the reference
     * and the responsible are the environment's current ones; from the start
     * they are the assessment's own copy (ADR-0015, item 10).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $source = $this->status === AssessmentStatus::Draft ? $this->resource->loadMissing('environment')->environment : $this->resource;

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'application_id' => $this->application_id,
            'environment_id' => $this->environment_id,
            'api_specification_id' => $this->api_specification_id,
            'api_specification_version_id' => $this->api_specification_version_id,
            'created_by_membership_id' => $this->created_by_membership_id,
            'title' => $this->title,
            'status' => $this->status->value,
            'authorized_from' => $this->authorized_from,
            'authorized_until' => $this->authorized_until,
            'authorized_scope' => $source->authorized_scope,
            'authorization_reference' => $source->authorization_reference,
            'responsible_membership_id' => $source->responsible_membership_id,
            'started_by_membership_id' => $this->started_by_membership_id,
            'started_at' => $this->started_at,
            'finished_by_membership_id' => $this->finished_by_membership_id,
            'finished_at' => $this->finished_at,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
