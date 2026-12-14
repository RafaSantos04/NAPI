<?php

namespace App\Events;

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
            // Never the scope text (ADR-0015, item 21). Its SHA-256 joins
            // these fields in P4-T06, which defines the hash.
            'meta' => [
                'environment_id' => $this->assessment->environment_id,
                'api_specification_version_id' => $this->assessment->api_specification_version_id,
                'authorized_from' => $this->assessment->authorized_from?->toIso8601String(),
                'authorized_until' => $this->assessment->authorized_until?->toIso8601String(),
            ],
        ];
    }
}
