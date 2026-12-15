<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assessments\Actions\CreateAssessment;
use App\Domain\Assessments\Actions\UpdateAssessment;
use App\Domain\IAM\AuditContext;
use App\DTOs\CreateAssessmentDto;
use App\DTOs\UpdateAssessmentDto;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssessmentIndexRequest;
use App\Http\Requests\AssessmentStoreRequest;
use App\Http\Requests\AssessmentUpdateRequest;
use App\Http\Resources\AssessmentResource;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

/**
 * Listing, showing and updating are shallow, under the organization; creating
 * needs the parent environment (ADR-0015, item 20).
 */
class AssessmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(AssessmentIndexRequest $request, Organization $organization): JsonResponse
    {
        $environment = $request->validated('environment');
        $application = $request->validated('application');
        $status = $request->validated('status');

        // Always starts from the organization: another tenant's id filters to nothing.
        $assessments = $organization->assessments()
            ->with('environment')
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($environment !== null, fn ($query) => $query->where('environment_id', $environment))
            ->when($application !== null, fn ($query) => $query->where('application_id', $application))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15);

        return response()->json([
            'data' => AssessmentResource::collection($assessments),
            'meta' => [
                'total' => $assessments->total(),
                'per_page' => $assessments->perPage(),
                'current_page' => $assessments->currentPage(),
            ],
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(
        AssessmentStoreRequest $request,
        Organization $organization,
        Project $project,
        Application $application,
        Environment $environment,
    ): JsonResponse {
        $assessment = CreateAssessment::execute(
            $organization,
            $application,
            $environment,
            CreateAssessmentDto::from($request),
            $request->user(),
            AuditContext::fromRequest($request),
        );

        return AssessmentResource::make($assessment)->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Organization $organization, Assessment $assessment): AssessmentResource
    {
        $this->authorize('view', [$assessment, $organization]);

        return AssessmentResource::make($assessment);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(AssessmentUpdateRequest $request, Organization $organization, Assessment $assessment): AssessmentResource
    {
        UpdateAssessment::execute($organization, $assessment, UpdateAssessmentDto::from($request), AuditContext::fromRequest($request));

        return AssessmentResource::make($assessment->refresh());
    }
}
