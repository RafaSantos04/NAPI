<?php

namespace App\Http\Requests;

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Models\Assessment;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssessmentIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $organization = $this->route('organization');

        return $organization instanceof Organization
            && ($this->user()?->can('viewAny', [Assessment::class, $organization]) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(AssessmentStatus::class)],
            'environment' => ['sometimes', 'string', 'ulid'],
            'application' => ['sometimes', 'string', 'ulid'],
        ];
    }
}
