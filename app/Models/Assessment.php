<?php

namespace App\Models;

use App\Domain\Assessments\Enums\AssessmentStatus;
use Database\Factories\AssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manual evaluation of one environment against one version of its
 * application's contract (ADR-0015). Not a SecurityTestRun: the Security Lab
 * only runs synthetic checks.
 */
// Only what a draft may edit is fillable. Links and authorship come from the
// route and the actor; state, scope copy and dates come from the transitions.
#[Fillable(['title', 'authorized_from', 'authorized_until'])]
class Assessment extends Model
{
    /** @use HasFactory<AssessmentFactory> */
    use HasFactory, HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => AssessmentStatus::Draft->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'authorized_from' => 'immutable_datetime',
            'authorized_until' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<Environment, $this>
     */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /**
     * @return BelongsTo<ApiSpecificationVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ApiSpecificationVersion::class, 'api_specification_version_id');
    }
}
