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
}
