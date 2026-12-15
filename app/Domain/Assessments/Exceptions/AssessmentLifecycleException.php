<?php

namespace App\Domain\Assessments\Exceptions;

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Models\Assessment;
use DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A transition the lifecycle does not allow, or a start whose preconditions
 * do not hold (ADR-0015, items 5, 7 and 12). Archived ancestors are reported
 * by their own lifecycle exceptions. The message never carries the scope or
 * the cancellation reason.
 */
class AssessmentLifecycleException extends DomainException
{
    public function __construct(public readonly Assessment $assessment, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidTransition(Assessment $assessment, AssessmentStatus $target): self
    {
        return new self($assessment, "The assessment cannot go from {$assessment->status->value} to {$target->value}.");
    }

    public static function notDraft(Assessment $assessment): self
    {
        return new self($assessment, "The assessment can only be edited in draft, not in {$assessment->status->value}.");
    }

    public static function windowMissing(Assessment $assessment): self
    {
        return new self($assessment, 'The assessment has no authorized window.');
    }

    public static function outsideWindow(Assessment $assessment): self
    {
        return new self($assessment, 'The assessment is outside its authorized window.');
    }

    public static function responsibleInactive(Assessment $assessment): self
    {
        return new self($assessment, 'The environment responsible has no active membership.');
    }

    public function render(): Response
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
