<?php

namespace App\Http\Requests;

use App\Models\Application;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\Project;
use App\Rules\StorableInstant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssessmentStoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $environment = $this->route('environment');
        $application = $this->route('application');
        $project = $this->route('project');
        $organization = $this->route('organization');

        return $environment instanceof Environment
            && $application instanceof Application
            && $project instanceof Project
            && $organization instanceof Organization
            && ($this->user()?->can('create', [Assessment::class, $environment, $application, $project, $organization]) ?? false);
    }

    /**
     * Get the validation rules that apply to the request. The environment,
     * the organization, the status and the author come from the route and the
     * actor, never from the body.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $application = $this->route('application');

        return [
            'title' => ['required', 'string', 'max:150'],
            // A version of a specification of this application. Whether that
            // specification is active is the Action's lock (409).
            'api_specification_version_id' => [
                'required',
                'ulid',
                Rule::exists('api_specification_versions', 'id')
                    ->where('organization_id', $application instanceof Application ? $application->organization_id : null)
                    ->where(fn ($query) => $query->whereIn(
                        'api_specification_id',
                        fn ($specifications) => $specifications
                            ->select('id')
                            ->from('api_specifications')
                            ->where('application_id', $application instanceof Application ? $application->id : null),
                    )),
            ],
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
