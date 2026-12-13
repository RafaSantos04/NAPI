<?php

use App\Domain\Assessments\Enums\AssessmentStatus;

// ADR-0015, item 5, written out by hand: draft → in_progress → completed, and
// cancelled from the first two. Final states lead nowhere; no state leads to
// draft, and none "transitions" to itself.
dataset('assessment transition matrix', [
    'draft → draft' => [AssessmentStatus::Draft, AssessmentStatus::Draft, false],
    'draft → in_progress' => [AssessmentStatus::Draft, AssessmentStatus::InProgress, true],
    'draft → completed' => [AssessmentStatus::Draft, AssessmentStatus::Completed, false],
    'draft → cancelled' => [AssessmentStatus::Draft, AssessmentStatus::Cancelled, true],
    'in_progress → draft' => [AssessmentStatus::InProgress, AssessmentStatus::Draft, false],
    'in_progress → in_progress' => [AssessmentStatus::InProgress, AssessmentStatus::InProgress, false],
    'in_progress → completed' => [AssessmentStatus::InProgress, AssessmentStatus::Completed, true],
    'in_progress → cancelled' => [AssessmentStatus::InProgress, AssessmentStatus::Cancelled, true],
    'completed → draft' => [AssessmentStatus::Completed, AssessmentStatus::Draft, false],
    'completed → in_progress' => [AssessmentStatus::Completed, AssessmentStatus::InProgress, false],
    'completed → completed' => [AssessmentStatus::Completed, AssessmentStatus::Completed, false],
    'completed → cancelled' => [AssessmentStatus::Completed, AssessmentStatus::Cancelled, false],
    'cancelled → draft' => [AssessmentStatus::Cancelled, AssessmentStatus::Draft, false],
    'cancelled → in_progress' => [AssessmentStatus::Cancelled, AssessmentStatus::InProgress, false],
    'cancelled → completed' => [AssessmentStatus::Cancelled, AssessmentStatus::Completed, false],
    'cancelled → cancelled' => [AssessmentStatus::Cancelled, AssessmentStatus::Cancelled, false],
]);

it('allows exactly the transitions of the lifecycle', function (AssessmentStatus $from, AssessmentStatus $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with('assessment transition matrix');
