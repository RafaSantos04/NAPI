<?php

namespace App\Http\Requests;

use App\Models\Assessment;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AssessmentCancelRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $assessment = $this->route('assessment');
        $organization = $this->route('organization');

        return $assessment instanceof Assessment
            && $organization instanceof Organization
            && ($this->user()?->can('cancel', [$assessment, $organization]) ?? false);
    }

    /**
     * Get the validation rules that apply to the request. The 2000 limit is
     * the Engineering Owner's decision for the P4-T04 contract (T7), not a
     * consequence of the column type.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cancellation_reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
