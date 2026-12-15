<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assessments\Actions\CancelAssessment;
use App\Domain\IAM\AuditContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssessmentCancelRequest;
use App\Http\Resources\AssessmentResource;
use App\Models\Assessment;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;

/**
 * Cancelling as an explicit operation, like EnvironmentStatusController: who
 * may cancel depends on who created the assessment (ADR-0015, item 18). The
 * other transitions have no route yet.
 */
class AssessmentStatusController extends Controller
{
    public function cancel(AssessmentCancelRequest $request, Organization $organization, Assessment $assessment): JsonResponse
    {
        CancelAssessment::execute(
            $organization,
            $assessment,
            $request->user(),
            $request->validated('cancellation_reason'),
            AuditContext::fromRequest($request),
        );

        return response()->json([
            'message' => 'Assessment cancelled.',
            'data' => AssessmentResource::make($assessment->refresh()),
        ]);
    }
}
