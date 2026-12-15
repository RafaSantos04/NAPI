<?php

namespace App\Events;

use App\Domain\IAM\AuditContext;
use App\Events\Contracts\Auditable;
use App\Models\Assessment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssessmentUpdated implements Auditable
{
    use Dispatchable, SerializesModels;

    /**
     * @param  array<int, string>  $fields
     */
    public function __construct(
        public Assessment $assessment,
        public array $fields,
        public AuditContext $context,
    ) {}

    public function auditEntry(): array
    {
        // Field names only, never the title (ADR-0015, item 21).
        return [
            ...$this->context->toAuditAttributes(),
            'action' => 'assessment_updated',
            'subject_type' => Assessment::class,
            'subject_id' => $this->assessment->id,
            'meta' => ['fields' => $this->fields],
        ];
    }
}
