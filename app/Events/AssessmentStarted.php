<?php

namespace App\Events;

use App\Domain\Assessments\ScopeConfirmationHash;
use App\Domain\IAM\AuditContext;
use App\Events\Contracts\Auditable;
use App\Models\Assessment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssessmentStarted implements Auditable
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Assessment $assessment,
        public AuditContext $context,
    ) {}

    public function auditEntry(): array
    {
        return [
            ...$this->context->toAuditAttributes(),
            'action' => 'assessment_started',
            'subject_type' => Assessment::class,
            'subject_id' => $this->assessment->id,
            // Never the scope text (ADR-0015, item 21): its confirmation hash,
            // computed from the copy just frozen with the same algorithm the
            // show and the start use (ScopeConfirmationHash, v2), window
            // included. The copy is never stored hashed, so this entry keeps
            // the value of the start.
            'meta' => [
                'environment_id' => $this->assessment->environment_id,
                'api_specification_version_id' => $this->assessment->api_specification_version_id,
                'authorized_from' => $this->assessment->authorized_from?->toIso8601String(),
                'authorized_until' => $this->assessment->authorized_until?->toIso8601String(),
                'authorized_scope_sha256' => ScopeConfirmationHash::hash(
                    $this->assessment->authorized_scope,
                    $this->assessment->authorization_reference,
                    $this->assessment->responsible_membership_id,
                    $this->assessment->authorized_from,
                    $this->assessment->authorized_until,
                ),
            ],
        ];
    }
}
