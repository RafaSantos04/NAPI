<?php

namespace App\Events;

use App\Domain\IAM\AuditContext;
use App\Events\Contracts\Auditable;
use App\Models\Assessment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssessmentCancelled implements Auditable
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Assessment $assessment,
        public AuditContext $context,
    ) {}

    public function auditEntry(): array
    {
        // Never the cancellation reason (ADR-0015, item 21).
        return [
            ...$this->context->toAuditAttributes(),
            'action' => 'assessment_cancelled',
            'subject_type' => Assessment::class,
            'subject_id' => $this->assessment->id,
        ];
    }
}
