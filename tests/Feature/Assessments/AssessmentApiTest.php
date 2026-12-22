<?php

use App\Domain\Assessments\Actions\CreateAssessment;
use App\Domain\Assessments\Actions\StartAssessment;
use App\Domain\Assessments\Actions\UpdateAssessment;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\IAM\AuditContext;
use App\Domain\Tenancy\Enums\OrganizationRole;
use App\DTOs\CreateAssessmentDto;
use App\DTOs\UpdateAssessmentDto;
use App\Models\ApiSpecification;
use App\Models\ApiSpecificationVersion;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// P4-T04 (ADR-0015, items 18 to 21; Engineering Owner decisions of 2026-12-15,
// T1 to T10): the Assessment API, with real bearer tokens.

function assessmentsApiUrl(Organization $organization, string $suffix = ''): string
{
    return "/api/v1/organizations/{$organization->id}/assessments{$suffix}";
}

function environmentAssessmentsUrl(Environment $environment): string
{
    $application = $environment->application;

    return "/api/v1/organizations/{$environment->organization_id}/projects/{$application->project_id}"
        ."/applications/{$application->id}/environments/{$environment->id}/assessments";
}

/**
 * An environment and a version of a specification of its application, under a
 * project the user created.
 *
 * @return array{0: Environment, 1: ApiSpecificationVersion}
 */
function assessableTreeOf(User $user, Organization $organization): array
{
    $application = Application::factory()->for(projectCreatedBy($user, $organization))->create();
    $environment = Environment::factory()->for($application)->create();
    $version = ApiSpecificationVersion::factory()->for(ApiSpecification::factory()->for($application)->create(), 'specification')->create();

    return [$environment, $version];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validAssessmentPayload(ApiSpecificationVersion $version, array $overrides = []): array
{
    return [
        'title' => 'Pilot assessment',
        'api_specification_version_id' => $version->id,
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function draftOf(Environment $environment, ApiSpecificationVersion $version, OrganizationMembership $creator, array $attributes = []): Assessment
{
    return Assessment::factory()->create([
        'environment_id' => $environment->id,
        'api_specification_id' => $version->api_specification_id,
        'api_specification_version_id' => $version->id,
        'created_by_membership_id' => $creator->id,
        ...$attributes,
    ]);
}

function addMemberTo(Organization $organization, OrganizationRole $role): User
{
    $user = User::factory()->create();
    OrganizationMembership::factory()->for($organization)->for($user)->create(['role' => $role]);

    return $user;
}

describe('Creating assessments', function () {
    it('creates a draft for the caller, ignoring status, links and authorship in the body, and audits it', function () {
        $member = User::factory()->create();
        $organization = organizationFor($member, OrganizationRole::Member);
        [$environment, $version] = assessableTreeOf($member, $organization);
        $otherEnvironment = Environment::factory()->for($environment->application)->create();

        $id = asToken($member, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [
            'authorized_from' => '2026-12-20T10:00:00',
            'authorized_until' => '2026-12-20T18:00:00',
            'status' => 'in_progress',
            'organization_id' => Organization::factory()->create()->id,
            'environment_id' => $otherEnvironment->id,
            'application_id' => Application::factory()->create()->id,
            'api_specification_id' => ApiSpecification::factory()->create()->id,
            'created_by_membership_id' => OrganizationMembership::factory()->create()->id,
            'authorized_scope' => 'everything',
            'cancellation_reason' => 'x',
        ]))->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.environment_id', $environment->id)
            ->assertJsonPath('data.api_specification_version_id', $version->id)
            ->assertJsonPath('data.created_by_membership_id', $member->organizationMemberships()->sole()->id)
            ->assertJsonPath('data.authorized_scope', $environment->authorized_scope)
            ->assertJsonPath('data.cancellation_reason', null)
            ->json('data.id');

        $assessment = Assessment::findOrFail($id);
        $audit = AuditLog::where('action', 'assessment_created')->sole();

        expect($assessment->status)->toBe(AssessmentStatus::Draft)
            ->and($assessment->organization_id)->toBe($organization->id)
            ->and($assessment->application_id)->toBe($environment->application_id)
            ->and($assessment->api_specification_id)->toBe($version->api_specification_id)
            ->and($assessment->authorized_scope)->toBeNull()
            ->and($assessment->authorized_from->toDateTimeString())->toBe('2026-12-20 10:00:00')
            ->and($audit->organization_id)->toBe($organization->id)
            ->and($audit->user_id)->toBe($member->id)
            ->and($audit->subject_id)->toBe($id)
            ->and(json_encode($audit->getAttributes()))->not->toContain('Pilot assessment')->not->toContain($environment->authorized_scope);
    });

    it('rejects invalid input with 422 and writes nothing', function (string $case) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $overrides = match ($case) {
            'missing title' => ['title' => null],
            'title of 151 characters' => ['title' => str_repeat('a', 151)],
            'missing version' => ['api_specification_version_id' => null],
            'unknown version' => ['api_specification_version_id' => (string) Str::ulid()],
            'version of another application of the same organization' => ['api_specification_version_id' => ApiSpecificationVersion::factory()->for(
                ApiSpecification::factory()->for(Application::factory()->for(projectCreatedBy($owner, $organization))->create())->create(),
                'specification',
            )->create()->id],
            'version of another organization' => ['api_specification_version_id' => ApiSpecificationVersion::factory()->create()->id],
            'window ending before it starts' => ['authorized_from' => '2026-12-20T18:00:00', 'authorized_until' => '2026-12-20T10:00:00'],
            'window of zero length' => ['authorized_from' => '2026-12-20T10:00:00', 'authorized_until' => '2026-12-20T10:00:00'],
            'invalid date' => ['authorized_from' => 'tomorrow-ish'],
        };

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, $overrides))
            ->assertUnprocessable();

        expect(Assessment::count())->toBe(0)
            ->and(AuditLog::where('action', 'assessment_created')->exists())->toBeFalse();
    })->with([
        'missing title', 'title of 151 characters', 'missing version', 'unknown version',
        'version of another application of the same organization', 'version of another organization',
        'window ending before it starts', 'window of zero length', 'invalid date',
    ]);

    it('accepts a title of exactly 150 characters and a window left open', function () {
        $owner = User::factory()->create();
        [$environment, $version] = assessableTreeOf($owner, organizationFor($owner));

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, ['title' => str_repeat('a', 150)]))
            ->assertCreated()
            ->assertJsonPath('data.authorized_from', null);
    });

    it('counts the title in characters, not bytes', function (string $title, int $status) {
        $owner = User::factory()->create();
        [$environment, $version] = assessableTreeOf($owner, organizationFor($owner));

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, ['title' => $title]))
            ->assertStatus($status);

        expect(Assessment::pluck('title')->all())->toBe($status === 201 ? [$title] : []);
    })->with([
        '150 emoji' => [str_repeat("\u{1F600}", 150), 201],
        '151 accented letters' => [str_repeat("\u{00E9}", 151), 422],
    ]);

    it('answers 409 when the project, application, environment or specification is archived', function (string $archived) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        match ($archived) {
            'project' => $environment->application->project->forceFill(['archived_at' => now()])->save(),
            'application' => $environment->application->forceFill(['archived_at' => now()])->save(),
            'environment' => $environment->forceFill(['archived_at' => now()])->save(),
            'specification' => $version->specification->forceFill(['archived_at' => now()])->save(),
        };

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version))
            ->assertConflict();

        expect(Assessment::count())->toBe(0)
            ->and(AuditLog::where('action', 'assessment_created')->exists())->toBeFalse();
    })->with(['project', 'application', 'environment', 'specification']);

    it('returns 404 for an environment of another organization reached through this organization', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [, $version] = assessableTreeOf($owner, $organization);
        $foreignOwner = User::factory()->create();
        [$foreignEnvironment] = assessableTreeOf($foreignOwner, organizationFor($foreignOwner));
        $application = $foreignEnvironment->application;
        $crossed = "/api/v1/organizations/{$organization->id}/projects/{$application->project_id}/applications/{$application->id}/environments/{$foreignEnvironment->id}/assessments";

        asToken($owner, 'POST', $crossed, validAssessmentPayload($version))->assertNotFound();
        asToken($owner, 'POST', environmentAssessmentsUrl($foreignEnvironment), validAssessmentPayload($version))->assertNotFound();

        expect(Assessment::count())->toBe(0);
    });

    it('returns 404 to a caller without an active membership and to a disabled one', function (string $caller) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $user = User::factory()->create();

        if ($caller === 'disabled') {
            OrganizationMembership::factory()->disabled()->for($organization)->for($user)->create();
        }

        asToken($user, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version))->assertNotFound();

        expect(Assessment::count())->toBe(0);
    })->with(['outsider', 'disabled']);

    it('refuses an environment outside the given chain in the policy, without relying on the route binding', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        [$siblingEnvironment] = assessableTreeOf($owner, $organization);
        $application = $environment->application;
        $gate = Gate::forUser($owner);

        expect($gate->allows('create', [Assessment::class, $environment, $application, $application->project, $organization]))->toBeTrue()
            ->and($gate->allows('create', [Assessment::class, $siblingEnvironment, $application, $application->project, $organization]))->toBeFalse();
    });
});

describe('Listing assessments', function () {
    it('lists newest first, 15 per page, in the envelope, only the organization\'s own', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $creator = $owner->organizationMemberships()->sole();
        $this->travelTo('2026-12-15 08:00:00');
        $oldest = draftOf($environment, $version, $creator);
        $this->travelTo('2026-12-15 09:00:00');
        foreach (range(1, 15) as $ignored) {
            draftOf($environment, $version, $creator);
        }
        $newest = draftOf($environment, $version, $creator);
        Assessment::factory()->create();

        $page1 = asToken($owner, 'GET', assessmentsApiUrl($organization))->assertOk()
            ->assertJsonPath('meta', ['total' => 17, 'per_page' => 15, 'current_page' => 1]);
        $page2 = asToken($owner, 'GET', assessmentsApiUrl($organization, '?page=2'))->assertOk()
            ->assertJsonPath('meta.current_page', 2);

        expect($page1->json('data'))->toHaveCount(15)
            ->and($page2->json('data'))->toHaveCount(2)
            ->and($page2->json('data.1.id'))->toBe($oldest->id)
            ->and(array_column($page1->json('data'), 'id'))->toContain($newest->id)
            ->and(collect($page1->json('data'))->pluck('organization_id')->unique()->all())->toBe([$organization->id]);

        $createdAt = collect([...$page1->json('data'), ...$page2->json('data')])->pluck('created_at')->all();
        expect($createdAt)->toBe(collect($createdAt)->sortDesc()->values()->all());
    });

    it('filters by status, environment and application', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        [$otherEnvironment, $otherVersion] = assessableTreeOf($owner, $organization);
        $creator = $owner->organizationMemberships()->sole();
        $draft = draftOf($environment, $version, $creator);
        $cancelled = draftOf($environment, $version, $creator, ['status' => AssessmentStatus::Cancelled, 'finished_by_membership_id' => $creator->id, 'finished_at' => now(), 'cancellation_reason' => 'Postponed.']);
        $other = draftOf($otherEnvironment, $otherVersion, $creator);
        $ids = fn (string $query) => collect(asToken($owner, 'GET', assessmentsApiUrl($organization, $query))->assertOk()->json('data'))->pluck('id')->all();

        expect($ids('?status=draft'))->toEqualCanonicalizing([$draft->id, $other->id])
            ->and($ids('?status=cancelled'))->toBe([$cancelled->id])
            ->and($ids("?environment={$environment->id}"))->toEqualCanonicalizing([$draft->id, $cancelled->id])
            ->and($ids("?application={$otherEnvironment->application_id}"))->toBe([$other->id])
            ->and($ids("?environment={$environment->id}&status=draft"))->toBe([$draft->id]);
    });

    it('returns an empty list for an environment or application id of another tenant', function (string $filter) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $foreign = Assessment::factory()->create();
        $query = $filter === 'environment' ? "environment={$foreign->environment_id}" : "application={$foreign->application_id}";

        asToken($owner, 'GET', assessmentsApiUrl($organization, "?{$query}"))->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    })->with(['environment', 'application']);

    it('rejects an invalid filter with 422', function (string $query) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);

        asToken($owner, 'GET', assessmentsApiUrl($organization, "?{$query}"))->assertUnprocessable();
    })->with(['status=archived', 'environment=not-a-ulid', 'application[]=x', 'status=DRAFT', 'status[]=draft']);

    it('answers a page past the end, an oversized per_page and a page that is not a number with the defaults', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $creator = $owner->organizationMemberships()->sole();
        foreach (range(1, 16) as $ignored) {
            draftOf($environment, $version, $creator);
        }

        asToken($owner, 'GET', assessmentsApiUrl($organization, '?page=99'))->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.current_page', 99);
        $oversized = asToken($owner, 'GET', assessmentsApiUrl($organization, '?per_page=1000'))->assertOk()
            ->assertJsonPath('meta.per_page', 15);
        $notANumber = asToken($owner, 'GET', assessmentsApiUrl($organization, '?page=abc'))->assertOk()
            ->assertJsonPath('meta.current_page', 1);

        expect($oversized->json('data'))->toHaveCount(15)
            ->and($notANumber->json('data'))->toHaveCount(15);
    });

    it('does not list another organization through its URL, nor to a non-member', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        $foreignOrganization = organizationFor(User::factory()->create());

        asToken($owner, 'GET', assessmentsApiUrl($foreignOrganization))->assertNotFound();
        asToken(User::factory()->create(), 'GET', assessmentsApiUrl($organization))->assertNotFound();
    });
});

describe('Showing assessments', function () {
    it('shows the environment\'s current authorization in draft and its own copy after the start', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $draft = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $started = Assessment::factory()->inProgress()->create([
            'environment_id' => $environment->id,
            'api_specification_id' => $version->api_specification_id,
            'api_specification_version_id' => $version->id,
            'authorized_scope' => 'copied at the start',
            'authorization_reference' => 'SOW-1',
        ]);
        $environment->forceFill(['authorized_scope' => 'edited later', 'authorization_reference' => 'SOW-2'])->save();

        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.authorized_scope', 'edited later')
            ->assertJsonPath('data.authorization_reference', 'SOW-2')
            ->assertJsonPath('data.responsible_membership_id', $environment->responsible_membership_id)
            // P4-T06: the confirmation hash of exactly what is shown
            // (algorithm v2 written out, window included).
            ->assertJsonPath('data.authorized_scope_sha256', hash('sha256', '["edited later","SOW-2","'.$environment->responsible_membership_id.'",'.confirmedWindowOf($draft).']'));
        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$started->id}"))->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.authorized_scope', 'copied at the start')
            ->assertJsonPath('data.authorization_reference', 'SOW-1')
            ->assertJsonPath('data.responsible_membership_id', $started->responsible_membership_id)
            ->assertJsonPath('data.authorized_scope_sha256', hash('sha256', '["copied at the start","SOW-1","'.$started->responsible_membership_id.'",'.confirmedWindowOf($started).']'));
    });

    it('shows the cancellation reason', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        $cancelled = Assessment::factory()->cancelled()->create(['environment_id' => $environment->id]);

        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$cancelled->id}"))->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'The pilot was postponed.');
    });

    // The copy is only written at the start, so a draft cancelled before it
    // shows none, not the environment's current authorization.
    it('shows no authorization for an assessment cancelled before the start', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        $environment->forceFill(['authorized_scope' => 'api.staging.example.test, read-only accounts', 'authorization_reference' => 'SOW-3'])->save();
        $cancelled = Assessment::factory()->cancelled()->create(['environment_id' => $environment->id]);

        expect($environment->fresh()->responsible_membership_id)->not->toBeNull()
            ->and($cancelled->fresh()->started_at)->toBeNull();

        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$cancelled->id}"))->assertOk()
            ->assertJsonStructure(['data' => ['authorized_scope', 'authorization_reference', 'responsible_membership_id', 'authorized_scope_sha256']])
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.authorized_scope', null)
            ->assertJsonPath('data.authorization_reference', null)
            ->assertJsonPath('data.responsible_membership_id', null)
            // No copy, so nothing was confirmed: not the hash of nulls.
            ->assertJsonPath('data.authorized_scope_sha256', null);
    });

    it('shows a draft whose environment is archived', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $environment->forceFill(['archived_at' => now()])->save();

        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$assessment->id}"))->assertOk()
            ->assertJsonPath('data.id', $assessment->id)
            ->assertJsonPath('data.status', 'draft');
    });

    it('returns 404 for an assessment of another organization on every route', function (string $method, string $suffix) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        $foreign = Assessment::factory()->create();
        $foreignOwner = addMemberTo($foreign->organization, OrganizationRole::Owner);
        $body = ['title' => 'Hijacked', 'cancellation_reason' => 'Hijacked'];

        asToken($owner, $method, assessmentsApiUrl($organization, "/{$foreign->id}{$suffix}"), $body)->assertNotFound();
        // The foreign tenant's own owner cannot reach it through the wrong organization either.
        asToken($foreignOwner, $method, assessmentsApiUrl($organization, "/{$foreign->id}{$suffix}"), $body)->assertNotFound();

        expect($foreign->fresh()->status)->toBe(AssessmentStatus::Draft)
            ->and($foreign->fresh()->title)->toBe($foreign->title);
    })->with([
        'show' => ['GET', ''],
        'update' => ['PATCH', ''],
        'cancel' => ['POST', '/cancel'],
    ]);

    it('returns 404 to a non-member and to a global administrator', function (string $actor) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $user = match ($actor) {
            'outsider' => User::factory()->create(),
            'global admin' => (function () {
                $this->seed();

                return seededUser('admin');
            })->call($this),
        };

        asToken($user, 'GET', assessmentsApiUrl($organization))->assertNotFound();
        asToken($user, 'GET', assessmentsApiUrl($organization, "/{$assessment->id}"))->assertNotFound();
    })->with(['outsider', 'global admin']);

    it('denies an assessment of another organization in the policy, without relying on the route binding', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        $foreign = Assessment::factory()->create();
        $gate = Gate::forUser($owner);

        expect($gate->allows('view', [$foreign, $organization]))->toBeFalse()
            ->and($gate->allows('update', [$foreign, $organization]))->toBeFalse()
            ->and($gate->allows('cancel', [$foreign, $organization]))->toBeFalse();
    });
});

describe('Updating assessments', function () {
    it('changes the title and the window of a draft and audits only the field names', function () {
        $member = User::factory()->create();
        $organization = organizationFor($member, OrganizationRole::Member);
        [$environment, $version] = assessableTreeOf($member, $organization);
        $otherEnvironment = Environment::factory()->for($environment->application)->create();
        $otherVersion = ApiSpecificationVersion::factory()->for($version->specification, 'specification')->create();
        $assessment = draftOf($environment, $version, OrganizationMembership::factory()->for($organization)->create());

        asToken($member, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), [
            'title' => 'Renamed secretly',
            'authorized_from' => '2026-12-21T10:00:00',
            'authorized_until' => '2026-12-21T18:00:00',
            'status' => 'completed',
            'environment_id' => $otherEnvironment->id,
            'api_specification_version_id' => $otherVersion->id,
            'organization_id' => Organization::factory()->create()->id,
            'created_by_membership_id' => $member->organizationMemberships()->sole()->id,
        ])->assertOk()
            ->assertJsonPath('data.title', 'Renamed secretly')
            ->assertJsonPath('data.status', 'draft');

        $fresh = $assessment->fresh();
        $audit = AuditLog::where('action', 'assessment_updated')->sole();

        expect($fresh->title)->toBe('Renamed secretly')
            ->and($fresh->authorized_until->toDateTimeString())->toBe('2026-12-21 18:00:00')
            ->and($fresh->environment_id)->toBe($environment->id)
            ->and($fresh->api_specification_version_id)->toBe($version->id)
            ->and($fresh->organization_id)->toBe($organization->id)
            ->and($fresh->created_by_membership_id)->toBe($assessment->created_by_membership_id)
            ->and($audit->meta['fields'])->toEqualCanonicalizing(['title', 'authorized_from', 'authorized_until'])
            ->and(json_encode($audit->getAttributes()))->not->toContain('Renamed secretly');
    });

    it('answers 409 outside draft, in the action, and changes nothing', function (string $state) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        $factory = match ($state) {
            'in_progress' => Assessment::factory()->inProgress(),
            'completed' => Assessment::factory()->completed(),
            'cancelled' => Assessment::factory()->cancelled(),
        };
        $assessment = $factory->create(['environment_id' => $environment->id]);

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['title' => 'Too late'])
            ->assertConflict();

        expect($assessment->fresh()->title)->toBe($assessment->title)
            ->and(AuditLog::where('action', 'assessment_updated')->exists())->toBeFalse();
    })->with(['in_progress', 'completed', 'cancelled']);

    it('answers 409 when an ancestor is archived', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $environment->forceFill(['archived_at' => now()])->save();

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['title' => 'Frozen'])->assertConflict();

        expect($assessment->fresh()->title)->toBe($assessment->title);
    });

    it('rejects invalid input with 422', function (array $payload) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole(), [
            'authorized_from' => '2026-12-21T10:00:00',
            'authorized_until' => '2026-12-21T18:00:00',
        ]);

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), $payload)->assertUnprocessable();

        expect($assessment->fresh()->title)->toBe($assessment->title);
    })->with([
        'blank title' => [['title' => '']],
        'title of 151 characters' => [['title' => str_repeat('a', 151)]],
        'window ending before it starts' => [['authorized_from' => '2026-12-22T10:00:00', 'authorized_until' => '2026-12-21T10:00:00']],
        'new end before the stored start' => [['authorized_until' => '2026-12-21T09:00:00']],
        'new start after the stored end' => [['authorized_from' => '2026-12-22T09:00:00']],
    ]);

    it('does not audit a request that changes nothing', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['title' => $assessment->title])->assertOk();

        expect(AuditLog::where('action', 'assessment_updated')->exists())->toBeFalse();
    });
});

describe('Cancelling assessments', function () {
    it('lets a member cancel what its membership created, auditing no reason', function () {
        $member = User::factory()->create();
        $organization = organizationFor($member, OrganizationRole::Member);
        [$environment, $version] = assessableTreeOf($member, $organization);
        $assessment = draftOf($environment, $version, $member->organizationMemberships()->sole());

        asToken($member, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'Secret client reason.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Secret client reason.');

        $audit = AuditLog::where('action', 'assessment_cancelled')->sole();

        expect($assessment->fresh()->status)->toBe(AssessmentStatus::Cancelled)
            ->and(json_encode($audit->getAttributes()))->not->toContain('Secret client reason');
    });

    it('answers 403 to a member cancelling another member\'s assessment, which stays as it was', function () {
        $member = User::factory()->create();
        $organization = organizationFor($member, OrganizationRole::Member);
        $colleague = addMemberTo($organization, OrganizationRole::Member);
        [$environment, $version] = assessableTreeOf($member, $organization);
        $assessment = draftOf($environment, $version, $colleague->organizationMemberships()->sole());

        asToken($member, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'Not mine.'])
            ->assertForbidden();
        // The policy answers before the validation: a blank reason is no way around it.
        asToken($member, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => ' '])
            ->assertForbidden();

        expect($assessment->fresh()->status)->toBe(AssessmentStatus::Draft)
            ->and(AuditLog::where('action', 'assessment_cancelled')->exists())->toBeFalse();
    });

    // The policy decides the reach before the lifecycle, so the state of an
    // assessment out of reach does not leak as a 409.
    it('answers 403, not 409, to a member cancelling a colleague\'s assessment that is already cancelled', function () {
        $member = User::factory()->create();
        $organization = organizationFor($member, OrganizationRole::Member);
        $colleague = addMemberTo($organization, OrganizationRole::Member);
        [$environment] = assessableTreeOf($member, $organization);
        $assessment = Assessment::factory()->cancelled()->create([
            'environment_id' => $environment->id,
            'created_by_membership_id' => $colleague->organizationMemberships()->sole()->id,
        ]);
        $before = $assessment->fresh();

        asToken($member, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'Not mine either.'])
            ->assertForbidden();

        $after = $assessment->fresh();
        expect($after->status)->toBe(AssessmentStatus::Cancelled)
            ->and($after->cancellation_reason)->toBe('The pilot was postponed.')
            ->and($after->finished_by_membership_id)->toBe($before->finished_by_membership_id)
            ->and($after->finished_at->toDateTimeString())->toBe($before->finished_at->toDateTimeString())
            ->and(AuditLog::where('action', 'assessment_cancelled')->count())->toBe(0);
    });

    it('lets an owner and a manager cancel any assessment of the organization', function (OrganizationRole $role) {
        $creator = User::factory()->create();
        $organization = organizationFor($creator, OrganizationRole::Member);
        $caller = addMemberTo($organization, $role);
        [$environment, $version] = assessableTreeOf($creator, $organization);
        $assessment = draftOf($environment, $version, $creator->organizationMemberships()->sole());

        asToken($caller, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'Rescheduled.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    })->with([OrganizationRole::Owner, OrganizationRole::Manager]);

    it('rejects a blank, missing or oversized reason with 422 and accepts 2000 characters', function (?string $reason, int $status) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());

        asToken($owner, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), $reason === null ? [] : ['cancellation_reason' => $reason])
            ->assertStatus($status);

        expect($assessment->fresh()->status)->toBe($status === 200 ? AssessmentStatus::Cancelled : AssessmentStatus::Draft);
    })->with([
        'missing' => [null, 422],
        'empty' => ['', 422],
        'whitespace' => ["  \n\t ", 422],
        '2001 characters' => [str_repeat('a', 2001), 422],
        '2000 characters' => [str_repeat('a', 2000), 200],
    ]);

    it('answers 409 for a cancelled or completed assessment and for an archived ancestor', function (string $case) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = match ($case) {
            'cancelled' => Assessment::factory()->cancelled()->create(['environment_id' => $environment->id]),
            'completed' => Assessment::factory()->completed()->create(['environment_id' => $environment->id]),
            'archived environment' => draftOf($environment, $version, $owner->organizationMemberships()->sole()),
        };

        if ($case === 'archived environment') {
            $environment->forceFill(['archived_at' => now()])->save();
        }

        asToken($owner, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'Again.'])
            ->assertConflict();

        expect(AuditLog::where('action', 'assessment_cancelled')->exists())->toBeFalse();
    })->with(['cancelled', 'completed', 'archived environment']);
});

describe('Assessment routes and permissions', function () {
    it('has no start, complete or delete route', function () {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'assessments'))
            ->map(fn ($route) => $route->methods()[0].' '.$route->uri())
            ->sort()
            ->values()
            ->all();

        expect($routes)->toBe([
            'GET api/v1/organizations/{organization}/assessments',
            'GET api/v1/organizations/{organization}/assessments/{assessment}',
            'PATCH api/v1/organizations/{organization}/assessments/{assessment}',
            'POST api/v1/organizations/{organization}/assessments/{assessment}/cancel',
            'POST api/v1/organizations/{organization}/projects/{project}/applications/{application}/environments/{environment}/assessments',
        ]);

        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());

        foreach (['start', 'complete'] as $transition) {
            asToken($owner, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/{$transition}"))->assertNotFound();
        }
        asToken($owner, 'DELETE', assessmentsApiUrl($organization, "/{$assessment->id}"))->assertStatus(405);

        expect($assessment->fresh()->status)->toBe(AssessmentStatus::Draft);
    });

    it('grants view, create, update and cancel_own to every role, and cancel to owner and manager only', function () {
        $organization = Organization::factory()->create();
        $matrix = [
            [OrganizationRole::Owner, 'assessments.cancel', true],
            [OrganizationRole::Manager, 'assessments.cancel', true],
            [OrganizationRole::Member, 'assessments.cancel', false],
            [OrganizationRole::Member, 'assessments.cancel_own', true],
            [OrganizationRole::Member, 'assessments.update', true],
            [OrganizationRole::Member, 'assessments.create', true],
            [OrganizationRole::Member, 'assessments.view', true],
            [OrganizationRole::Owner, 'assessments.start', false],
            [OrganizationRole::Owner, 'assessments.complete', false],
        ];

        foreach ($matrix as [$role, $permission, $expected]) {
            expect(addMemberTo($organization, $role)->hasPermission($permission, $organization))->toBe($expected, "{$role->value} {$permission}");
        }
    });
});

describe('Creating assessments in the action', function () {
    it('rechecks that the version belongs to a specification of the application', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        [, $foreignVersion] = assessableTreeOf($owner, $organization);

        expect(fn () => CreateAssessment::execute(
            $organization,
            $environment->application,
            $environment,
            new CreateAssessmentDto('Crossed', $foreignVersion->id, null, null),
            $owner,
            AuditContext::system(),
        ))->toThrow(ValidationException::class);

        expect(Assessment::count())->toBe(0);
    });
});

describe('Assessment windows with an offset', function () {
    it('stores the same instant in UTC on POST and on PATCH', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);

        $id = asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [
            'authorized_from' => '2026-12-21T10:00:00-03:00',
            'authorized_until' => '2026-12-21T14:00:00-03:00',
        ]))->assertCreated()->json('data.id');

        $assessment = Assessment::findOrFail($id);
        expect($assessment->authorized_from->toDateTimeString())->toBe('2026-12-21 13:00:00')
            ->and($assessment->authorized_until->toDateTimeString())->toBe('2026-12-21 17:00:00');

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$id}"), [
            'authorized_from' => '2026-12-22T08:00:00+02:00',
            'authorized_until' => '2026-12-22T09:00:00+02:00',
        ])->assertOk()->assertJsonPath('data.authorized_from', '2026-12-22T06:00:00.000000Z');

        expect($assessment->fresh()->authorized_until->toDateTimeString())->toBe('2026-12-22 07:00:00');
    });

    it('compares instants, not wall-clock times, against the stored window', function (string $until, int $status) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole(), [
            'authorized_from' => '2026-12-21T10:00:00',
            'authorized_until' => '2026-12-21T18:00:00',
        ]);

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['authorized_until' => $until])
            ->assertStatus($status);

        expect($assessment->fresh()->authorized_until->toDateTimeString())
            ->toBe($status === 200 ? '2026-12-21 13:30:00' : '2026-12-21 18:00:00');
    })->with([
        'later instant, earlier wall clock' => ['2026-12-21T09:30:00-04:00', 200],
        'same instant as the start' => ['2026-12-21T06:00:00-04:00', 422],
    ]);

    it('rejects a window whose instants are reversed even if the wall clocks are not', function () {
        $owner = User::factory()->create();
        [$environment, $version] = assessableTreeOf($owner, organizationFor($owner));

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [
            'authorized_from' => '2026-12-21T10:00:00+00:00',
            'authorized_until' => '2026-12-21T11:00:00+03:00',
        ]))->assertUnprocessable();
    });
});

describe('Assessment policy chain', function () {
    it('refuses create when the project, the organization or the application chain does not match', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        $otherOrganization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        $application = $environment->application;
        $siblingProject = projectCreatedBy($owner, $organization);
        $foreignProject = projectCreatedBy($owner, $otherOrganization);
        $gate = Gate::forUser($owner);

        expect($gate->allows('create', [Assessment::class, $environment, $application, $application->project, $organization]))->toBeTrue()
            ->and($gate->allows('create', [Assessment::class, $environment, $application, $siblingProject, $organization]))->toBeFalse()
            ->and($gate->allows('create', [Assessment::class, $environment, $application, $foreignProject, $organization]))->toBeFalse()
            ->and($gate->allows('create', [Assessment::class, $environment, $application, $application->project, $otherOrganization]))->toBeFalse();
    });
});

describe('Assessment windows outside the storable range', function () {
    it('answers 422 with an error on the field, never 500, on POST and on PATCH', function (string $field, string $value) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [$field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), [$field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        expect(Assessment::count())->toBe(1)
            ->and($assessment->fresh()->$field)->toBeNull();
    })->with([
        'from before year 1 in UTC' => ['authorized_from', '0001-01-01T00:30:00+01:00'],
        'until after year 9999 in UTC' => ['authorized_until', '9999-12-31T23:30:00-03:00'],
        'from after year 9999 in UTC' => ['authorized_from', '9999-12-31T23:30:00-03:00'],
        'until before year 1 in UTC' => ['authorized_until', '0001-01-01T00:30:00+01:00'],
    ]);

    it('accepts the first and the last storable second', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);

        $id = asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [
            'authorized_from' => '0001-01-01T00:00:00Z',
            'authorized_until' => '9999-12-31T23:59:59Z',
        ]))->assertCreated()->json('data.id');

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$id}"), [
            'authorized_from' => '0001-01-01T01:00:00+01:00',
            'authorized_until' => '9999-12-31T20:59:59-03:00',
        ])->assertOk()->assertJsonPath('data.authorized_until', '9999-12-31T23:59:59.000000Z');

        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$id}"))->assertOk();
    });
});

describe('Assessment window input forms', function () {
    it('refuses lenient forms with 422 on POST and PATCH, never 500', function (string $value) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, ['authorized_from' => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors('authorized_from');
        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['authorized_until' => $value])
            ->assertUnprocessable()->assertJsonValidationErrors('authorized_until');

        expect($assessment->fresh()->authorized_until)->toBeNull();
    })->with([
        'five-digit year' => '99999-01-01',
        'unix timestamp' => '@1735689600',
        'free text' => 'tomorrow',
        'space separator' => '2026-12-20 10:00:00',
        'day past the month' => '2026-02-30',
        'hour 24' => '2026-12-20T24:00:00Z',
        'offset without colon' => '2026-12-20T10:00:00+0300',
    ]);

    it('accepts a date, a +14:00 offset and fractional seconds, stored as UTC seconds', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);

        $id = asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [
            'authorized_from' => '2026-12-20',
            'authorized_until' => '2026-12-21T10:00:00+14:00',
        ]))->assertCreated()->json('data.id');

        $assessment = Assessment::findOrFail($id);
        expect($assessment->authorized_from->toDateTimeString())->toBe('2026-12-20 00:00:00')
            ->and($assessment->authorized_until->toDateTimeString())->toBe('2026-12-20 20:00:00');

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$id}"), ['authorized_until' => '2026-12-21T10:00:00.987Z'])
            ->assertOk();

        expect($assessment->fresh()->authorized_until->toDateTimeString())->toBe('2026-12-21 10:00:00');
    });

    it('clears the window when the value is empty', function (string $value) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole(), ['authorized_until' => '2026-12-21 10:00:00']);

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['authorized_until' => $value])->assertOk();

        expect($assessment->fresh()->authorized_until)->toBeNull();
    })->with(['empty' => '', 'whitespace' => '   ']);
});

describe('Assessment window values that are not strings', function () {
    it('refuses a JSON number, float or boolean with 422 on POST and PATCH, never 500', function (mixed $value) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());

        foreach (['authorized_from', 'authorized_until'] as $field) {
            asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, [$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
            asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), [$field => $value])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        expect(Assessment::count())->toBe(1)
            ->and($assessment->fresh()->authorized_from)->toBeNull()
            ->and($assessment->fresh()->authorized_until)->toBeNull();
    })->with([
        'int that rolls over to year 10000' => [999912312400],
        'int that shifts to year 1260' => [202601011260],
        'float' => [20260101.0],
        'boolean' => [true],
    ]);

    it('refuses an offset of 24 hours or more with 422', function (string $offset) {
        $owner = User::factory()->create();
        [$environment, $version] = assessableTreeOf($owner, organizationFor($owner));

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version, ['authorized_from' => "2026-12-20T10:00:00{$offset}"]))
            ->assertUnprocessable()->assertJsonValidationErrors('authorized_from');
    })->with(['+24:00', '-24:00', '+10:60']);
});

describe('Assessment lifecycle exceptions', function () {
    it('does not report a 409 refusal', function () {
        Exceptions::fake();
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment] = assessableTreeOf($owner, $organization);
        $assessment = Assessment::factory()->completed()->create(['environment_id' => $environment->id]);

        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['title' => 'Late'])->assertConflict();

        Exceptions::assertNotReported(AssessmentLifecycleException::class);
    });
});

// P4-T05: probes recorded in the T04 adversarial verification.
describe('Assessment API authentication and token abilities', function () {
    it('answers 403 to a token without the ability its method needs and writes nothing', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $before = (array) DB::table('assessments')->where('id', $assessment->id)->first();

        asToken($owner, 'POST', environmentAssessmentsUrl($environment), validAssessmentPayload($version), abilities: ['read'])
            ->assertForbidden();
        asToken($owner, 'PATCH', assessmentsApiUrl($organization, "/{$assessment->id}"), ['title' => 'Renamed'], abilities: ['read'])
            ->assertForbidden();
        asToken($owner, 'POST', assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'No ability.'], abilities: ['read'])
            ->assertForbidden();
        asToken($owner, 'GET', assessmentsApiUrl($organization), abilities: ['write'])
            ->assertForbidden();
        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$assessment->id}"), abilities: ['write'])
            ->assertForbidden();

        expect(Assessment::count())->toBe(1)
            ->and((array) DB::table('assessments')->where('id', $assessment->id)->first())->toBe($before)
            ->and(AuditLog::whereIn('action', ['assessment_created', 'assessment_updated', 'assessment_cancelled'])->count())->toBe(0);
    });

    it('answers 401 without a token on every route', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $before = (array) DB::table('assessments')->where('id', $assessment->id)->first();
        app('auth')->forgetGuards();

        $this->getJson(assessmentsApiUrl($organization))->assertUnauthorized();
        $this->getJson(assessmentsApiUrl($organization, "/{$assessment->id}"))->assertUnauthorized();
        $this->postJson(environmentAssessmentsUrl($environment), validAssessmentPayload($version))->assertUnauthorized();
        $this->patchJson(assessmentsApiUrl($organization, "/{$assessment->id}"), ['title' => 'Renamed'])->assertUnauthorized();
        $this->postJson(assessmentsApiUrl($organization, "/{$assessment->id}/cancel"), ['cancellation_reason' => 'No token.'])->assertUnauthorized();

        expect(Assessment::count())->toBe(1)
            ->and((array) DB::table('assessments')->where('id', $assessment->id)->first())->toBe($before)
            ->and(AuditLog::whereIn('action', ['assessment_created', 'assessment_updated', 'assessment_cancelled'])->count())->toBe(0);
    });

    it('answers 404, never 500, to an id that is not a ULID', function (string $method, string $suffix) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);

        asToken($owner, $method, assessmentsApiUrl($organization, "/not-a-ulid{$suffix}"), ['title' => 'Renamed', 'cancellation_reason' => 'Not an id.'])
            ->assertNotFound();
    })->with([
        'show' => ['GET', ''],
        'update' => ['PATCH', ''],
        'cancel' => ['POST', '/cancel'],
    ]);
});

// P4-T05 (G3): audit is atomic with the write (ADR-0005).
describe('Assessment writes whose audit entry cannot be stored', function () {
    it('creates no assessment when the audit entry of the creation fails', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        AuditLog::creating(fn () => throw new RuntimeException('Audit storage unavailable.'));

        expect(fn () => CreateAssessment::execute(
            $organization,
            $environment->application,
            $environment,
            new CreateAssessmentDto('Pilot assessment', $version->id, null, null),
            $owner,
            new AuditContext($owner->id),
        ))->toThrow(RuntimeException::class, 'Audit storage unavailable.');

        expect(Assessment::where('environment_id', $environment->id)->count())->toBe(0);
    });

    it('keeps the stored title when the audit entry of the update fails', function () {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $assessment = draftOf($environment, $version, $owner->organizationMemberships()->sole());
        $title = $assessment->title;
        AuditLog::creating(fn () => throw new RuntimeException('Audit storage unavailable.'));

        expect(fn () => UpdateAssessment::execute($organization, $assessment, new UpdateAssessmentDto(['title' => 'Renamed']), new AuditContext($owner->id)))
            ->toThrow(RuntimeException::class, 'Audit storage unavailable.');

        expect($assessment->fresh()->title)->toBe($title)
            ->and($assessment->fresh()->status)->toBe(AssessmentStatus::Draft);
    });
});

/**
 * A draft that can start at 2026-12-21 12:00 UTC, on an environment of the
 * owner's organization whose authorization is known.
 *
 * @return array{0: Assessment, 1: Environment, 2: Organization}
 */
function scopeConfirmationDraft(User $owner): array
{
    $organization = organizationFor($owner);
    [$environment, $version] = assessableTreeOf($owner, $organization);
    $environment->forceFill(['authorized_scope' => 'api.staging.example.test, read-only accounts', 'authorization_reference' => 'SOW-7'])->save();
    $draft = draftOf($environment, $version, $owner->organizationMemberships()->sole(), [
        'authorized_from' => '2026-12-21 10:00:00',
        'authorized_until' => '2026-12-21 18:00:00',
    ]);

    return [$draft, $environment, $organization];
}

/**
 * The window as the algorithm v2 writes it inside the hashed list: UTC with
 * microseconds, as the show prints it, or null. Read from the stored row.
 */
function confirmedWindowOf(Assessment $assessment): string
{
    $stored = Assessment::findOrFail($assessment->id);

    return collect([$stored->authorized_from, $stored->authorized_until])
        ->map(fn ($instant) => $instant === null ? 'null' : '"'.$instant->utc()->format('Y-m-d\TH:i:s.u\Z').'"')
        ->implode(',');
}

function startAssessmentFor(Organization $organization, Assessment $assessment, User $actor, string $confirmation): void
{
    StartAssessment::execute($organization, $assessment, $actor, $confirmation, new AuditContext($actor->id));
}

// P4-T06 (ADR-0015, items 10 and 11; Engineering Owner decisions D1 to D3 of
// 2026-12-21): the hash the show returns is the one the internal start
// accepts, and a started assessment keeps it whatever happens to its
// environment. The start has no route until P4-T07.
describe('Assessment scope confirmation through the show', function () {
    beforeEach(fn () => $this->travelTo('2026-12-21 12:00:00'));

    it('shows the confirmation hash of the copy once started, not of the environment', function (string $state) {
        $owner = User::factory()->create();
        $organization = organizationFor($owner);
        [$environment, $version] = assessableTreeOf($owner, $organization);
        $factory = match ($state) {
            'in progress' => Assessment::factory()->inProgress(),
            'completed' => Assessment::factory()->completed(),
            'cancelled after the start' => Assessment::factory()->inProgress()->cancelled(),
        };
        $assessment = $factory->create([
            'environment_id' => $environment->id,
            'api_specification_id' => $version->api_specification_id,
            'api_specification_version_id' => $version->id,
            'authorized_scope' => 'copied at the start',
            'authorization_reference' => null,
        ]);
        $environment->forceFill(['authorized_scope' => 'edited later', 'authorization_reference' => 'SOW-2'])->save();

        expect($assessment->responsible_membership_id)->not->toBe($environment->responsible_membership_id);
        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$assessment->id}"))->assertOk()
            ->assertJsonPath('data.authorized_scope_sha256', hash('sha256', '["copied at the start",null,"'.$assessment->responsible_membership_id.'",'.confirmedWindowOf($assessment).']'));
    })->with(['in progress', 'completed', 'cancelled after the start']);

    it('starts with the confirmation the show returned and records it', function () {
        $owner = User::factory()->create();
        [$draft, $environment, $organization] = scopeConfirmationDraft($owner);

        $confirmation = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->assertOk()->json('data.authorized_scope_sha256');
        startAssessmentFor($organization, $draft, $owner, $confirmation);

        expect($confirmation)->toBe(hash('sha256', '["api.staging.example.test, read-only accounts","SOW-7","'.$environment->responsible_membership_id.'","2026-12-21T10:00:00.000000Z","2026-12-21T18:00:00.000000Z"]'))
            ->and(AuditLog::where('action', 'assessment_started')->sole()->meta['authorized_scope_sha256'])->toBe($confirmation);
        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.authorized_scope_sha256', $confirmation);
    });

    it('lists the confirmation hash on every row: the environment\'s for a draft, the copy once started', function () {
        $owner = User::factory()->create();
        [$draft, $environment, $organization] = scopeConfirmationDraft($owner);
        $version = ApiSpecificationVersion::findOrFail($draft->api_specification_version_id);
        $creator = $owner->organizationMemberships()->sole();
        $started = draftOf($environment, $version, $creator, ['authorized_from' => '2026-12-21 10:00:00', 'authorized_until' => '2026-12-21 18:00:00']);
        $startedConfirmation = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$started->id}"))->json('data.authorized_scope_sha256');
        startAssessmentFor($organization, $started, $owner, $startedConfirmation);
        $environment->forceFill(['authorized_scope' => 'edited later', 'authorization_reference' => 'SOW-2'])->save();

        $rows = collect(asToken($owner, 'GET', assessmentsApiUrl($organization))->assertOk()->json('data'))->keyBy('id');

        expect($rows[$draft->id]['authorized_scope_sha256'])->toBe(hash('sha256', '["edited later","SOW-2","'.$environment->responsible_membership_id.'","2026-12-21T10:00:00.000000Z","2026-12-21T18:00:00.000000Z"]'))
            ->and($rows[$started->id]['authorized_scope_sha256'])->toBe($startedConfirmation)
            ->and($startedConfirmation)->toBe(hash('sha256', '["api.staging.example.test, read-only accounts","SOW-7","'.$environment->responsible_membership_id.'","2026-12-21T10:00:00.000000Z","2026-12-21T18:00:00.000000Z"]'));
    });

    it('keeps the confirmation of a started assessment when its environment changes', function () {
        $owner = User::factory()->create();
        [$draft, $environment, $organization] = scopeConfirmationDraft($owner);
        $confirmation = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');
        startAssessmentFor($organization, $draft, $owner, $confirmation);
        $replacement = OrganizationMembership::factory()->for($organization)->create();

        // Every field of the confirmation changes, so a show that read any
        // one of them from the environment would change too.
        $environment->forceFill(['authorized_scope' => 'production.example.test', 'authorization_reference' => 'SOW-9', 'responsible_membership_id' => $replacement->id])->save();

        $edited = $environment->fresh();
        expect([$edited->authorized_scope, $edited->authorization_reference, $edited->responsible_membership_id])
            ->toBe(['production.example.test', 'SOW-9', $replacement->id]);
        asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->assertOk()
            ->assertJsonPath('data.authorized_scope', 'api.staging.example.test, read-only accounts')
            ->assertJsonPath('data.authorized_scope_sha256', $confirmation);
        expect(AuditLog::where('action', 'assessment_started')->sole()->meta['authorized_scope_sha256'])->toBe($confirmation);
        // The environment's own confirmation did change: a new draft shows it.
        $other = draftOf($environment, ApiSpecificationVersion::findOrFail($draft->api_specification_version_id), $owner->organizationMemberships()->sole());
        $otherConfirmation = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$other->id}"))->assertOk()->json('data.authorized_scope_sha256');
        expect($otherConfirmation)->toBe(hash('sha256', '["production.example.test","SOW-9","'.$replacement->id.'",'.confirmedWindowOf($other).']'))
            ->and($otherConfirmation)->not->toBe($confirmation);
    });

    // EA-1 (Engineering Owner decision of 2026-12-22): the window is part of
    // what the manager confirms.
    it('changes the show hash when only the window is edited in draft', function (string $field) {
        $owner = User::factory()->create();
        [$draft, , $organization] = scopeConfirmationDraft($owner);
        $old = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');

        UpdateAssessment::execute($organization, $draft, new UpdateAssessmentDto([$field => $field === 'authorized_from' ? '2026-12-21 09:00:00' : '2026-12-21 19:00:00']), new AuditContext($owner->id));

        $new = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');
        $rows = collect(asToken($owner, 'GET', assessmentsApiUrl($organization))->json('data'))->keyBy('id');
        expect($new)->not->toBe($old)
            ->and($rows[$draft->id]['authorized_scope_sha256'])->toBe($new);
    })->with(['authorized_from', 'authorized_until']);

    // V2-6: the response carries no algorithm marker (an entry without one is
    // v2). The exact key set fails on any new key, whatever its name: a new
    // key in a public resource is a contract change to review.
    it('shows exactly the documented keys, with no algorithm marker, in draft and after the start', function () {
        $owner = User::factory()->create();
        [$draft, $environment, $organization] = scopeConfirmationDraft($owner);
        $version = ApiSpecificationVersion::findOrFail($draft->api_specification_version_id);
        $started = draftOf($environment, $version, $owner->organizationMemberships()->sole(), ['authorized_from' => '2026-12-21 10:00:00', 'authorized_until' => '2026-12-21 18:00:00']);
        startAssessmentFor($organization, $started, $owner, asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$started->id}"))->json('data.authorized_scope_sha256'));
        $expected = [
            'id', 'organization_id', 'application_id', 'environment_id', 'api_specification_id', 'api_specification_version_id',
            'created_by_membership_id', 'title', 'status', 'authorized_from', 'authorized_until', 'authorized_scope',
            'authorization_reference', 'responsible_membership_id', 'authorized_scope_sha256', 'started_by_membership_id',
            'started_at', 'finished_by_membership_id', 'finished_at', 'cancellation_reason', 'created_at', 'updated_at',
        ];
        $index = collect(asToken($owner, 'GET', assessmentsApiUrl($organization))->assertOk()->json('data'))->keyBy('id');

        foreach ([$draft, $started] as $assessment) {
            expect(array_keys(asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$assessment->id}"))->assertOk()->json('data')))->toEqualCanonicalizing($expected)
                ->and(array_keys($index[$assessment->id]))->toEqualCanonicalizing($expected);
        }
        expect($index[$draft->id]['status'])->toBe('draft')
            ->and($index[$started->id]['status'])->toBe('in_progress');
    });

    it('refuses the hash read before the window was widened, then accepts the one read after', function () {
        $owner = User::factory()->create();
        [$draft, , $organization] = scopeConfirmationDraft($owner);
        $old = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');
        UpdateAssessment::execute($organization, $draft, new UpdateAssessmentDto(['authorized_until' => '2026-12-22 18:00:00']), new AuditContext($owner->id));
        $before = (array) DB::table('assessments')->where('id', $draft->id)->first();
        $entries = AuditLog::count();

        expect(fn () => startAssessmentFor($organization, $draft, $owner, $old))
            ->toThrow(AssessmentLifecycleException::class, 'The authorization changed since it was confirmed');
        expect((array) DB::table('assessments')->where('id', $draft->id)->first())->toBe($before)
            ->and(AuditLog::count())->toBe($entries);

        $new = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');
        startAssessmentFor($organization, $draft, $owner, $new);

        expect($draft->fresh()->status)->toBe(AssessmentStatus::InProgress)
            ->and(AuditLog::where('action', 'assessment_started')->sole()->meta['authorized_scope_sha256'])->toBe($new);
    });

    it('refuses a confirmation the environment changed since the show, and accepts the new one', function (string $field) {
        $owner = User::factory()->create();
        [$draft, $environment, $organization] = scopeConfirmationDraft($owner);
        $old = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');
        $value = match ($field) {
            'authorized_scope' => 'api.staging.example.test, write accounts too',
            'authorization_reference' => 'SOW-8',
            'responsible_membership_id' => OrganizationMembership::factory()->for($organization)->create()->id,
        };

        asToken($owner, 'PATCH', Str::beforeLast(environmentAssessmentsUrl($environment), '/assessments'), [$field => $value])->assertOk();

        $new = asToken($owner, 'GET', assessmentsApiUrl($organization, "/{$draft->id}"))->json('data.authorized_scope_sha256');
        $before = (array) DB::table('assessments')->where('id', $draft->id)->first();
        expect($environment->fresh()->{$field})->toBe($value)
            ->and($new)->not->toBe($old);
        expect(fn () => startAssessmentFor($organization, $draft, $owner, $old))
            ->toThrow(AssessmentLifecycleException::class, 'The authorization changed since it was confirmed');
        expect((array) DB::table('assessments')->where('id', $draft->id)->first())->toBe($before)
            ->and(AuditLog::where('action', 'assessment_started')->count())->toBe(0);

        startAssessmentFor($organization, $draft, $owner, $new);

        expect($draft->fresh()->status)->toBe(AssessmentStatus::InProgress)
            ->and($draft->fresh()->{$field})->toBe($value);
    })->with(['authorized_scope', 'authorization_reference', 'responsible_membership_id']);
});
