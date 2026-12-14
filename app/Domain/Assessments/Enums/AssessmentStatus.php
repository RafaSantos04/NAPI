<?php

namespace App\Domain\Assessments\Enums;

/**
 * draft → in_progress → completed, and cancelled from the first two. The last
 * two are final (ADR-0015, item 5).
 */
enum AssessmentStatus: string
{
    case Draft = 'draft';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * The PHP side of the lifecycle; `napi_guard_assessment_history()` holds
     * the same pairs in PostgreSQL. A state does not "transition" to itself.
     */
    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Draft => in_array($target, [self::InProgress, self::Cancelled], true),
            self::InProgress => in_array($target, [self::Completed, self::Cancelled], true),
            self::Completed, self::Cancelled => false,
        };
    }
}
