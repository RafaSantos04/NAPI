<?php

namespace Database\Factories;

use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Models\ApiSpecification;
use App\Models\ApiSpecificationVersion;
use App\Models\Assessment;
use App\Models\Environment;
use App\Models\OrganizationMembership;
use Closure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
{
    /**
     * Define the model's default state: a draft.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'environment_id' => Environment::factory(),
            // Everything below hangs from the environment's application and
            // organization (composite FKs).
            'organization_id' => fn (array $attributes) => Environment::findOrFail($attributes['environment_id'])->organization_id,
            'application_id' => fn (array $attributes) => Environment::findOrFail($attributes['environment_id'])->application_id,
            'api_specification_id' => fn (array $attributes) => ApiSpecification::factory()
                ->create(['application_id' => $attributes['application_id']])
                ->id,
            'api_specification_version_id' => fn (array $attributes) => ApiSpecificationVersion::factory()
                ->create(['api_specification_id' => $attributes['api_specification_id']])
                ->id,
            'created_by_membership_id' => self::membership(),
            'title' => fake()->sentence(3),
        ];
    }

    public function inProgress(): static
    {
        return $this->state(fn () => [
            'status' => AssessmentStatus::InProgress,
            'authorized_from' => now()->subHour(),
            'authorized_until' => now()->addDay(),
            'authorized_scope' => 'staging.example.test, read-only accounts',
            'responsible_membership_id' => self::membership(),
            'started_by_membership_id' => self::membership(),
            'started_at' => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->inProgress()->state(fn () => [
            'status' => AssessmentStatus::Completed,
            'finished_by_membership_id' => self::membership(),
            'finished_at' => now(),
        ]);
    }

    /**
     * Of a draft, or of one that had started: `inProgress()->cancelled()`.
     */
    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => AssessmentStatus::Cancelled,
            'finished_by_membership_id' => self::membership(),
            'finished_at' => now(),
            'cancellation_reason' => 'The pilot was postponed.',
        ]);
    }

    /**
     * A membership of the assessment's own organization.
     */
    private static function membership(): Closure
    {
        return fn (array $attributes) => OrganizationMembership::factory()
            ->create(['organization_id' => $attributes['organization_id']])
            ->id;
    }
}
