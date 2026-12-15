<?php

namespace App\Http\Requests;

use App\Models\Assessment;
use App\Models\Organization;
use App\Rules\StorableInstant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AssessmentUpdateRequest extends FormRequest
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
            && ($this->user()?->can('update', [$assessment, $organization]) ?? false);
    }

    /**
     * Get the validation rules that apply to the request. The environment and
     * the version are fixed at creation and are not accepted here.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'authorized_from' => ['sometimes', 'nullable', 'string', 'date', new StorableInstant],
            'authorized_until' => [
                'sometimes',
                'nullable',
                'string',
                'date',
                new StorableInstant,
                ...($this->filled('authorized_from') ? ['after:authorized_from'] : []),
            ],
        ];
    }
}
