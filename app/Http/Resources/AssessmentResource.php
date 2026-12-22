<?php

namespace App\Http\Resources;

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\ScopeConfirmationHash;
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
     * authorized_scope_sha256 is the confirmation hash of exactly those three
     * values and the assessment's own window (item 11; ScopeConfirmationHash,
     * v2): in draft the one the start must receive, afterwards the one of the
     * frozen copy. The window always comes from the assessment itself. A
     * draft cancelled before the start has no copy, so it has no hash (null),
     * never the hash of nulls.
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
            'authorized_scope_sha256' => $source->authorized_scope === null ? null : ScopeConfirmationHash::hash(
                $source->authorized_scope,
                $source->authorization_reference,
                $source->responsible_membership_id,
                $this->authorized_from,
                $this->authorized_until,
            ),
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
