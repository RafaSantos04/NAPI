<?php

namespace App\Events;

use App\Domain\IAM\AuditContext;
use App\Events\Contracts\Auditable;
use App\Models\Assessment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssessmentCompleted implements Auditable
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
            'action' => 'assessment_completed',
            'subject_type' => Assessment::class,
            'subject_id' => $this->assessment->id,
        ];
    }
}
