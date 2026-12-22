<?php

namespace App\Domain\Assessments\Actions;

use App\Domain\Assessments\AssessmentLock;
use App\Domain\Assessments\Enums\AssessmentStatus;
use App\Domain\Assessments\Exceptions\AssessmentLifecycleException;
use App\Domain\Assessments\ScopeConfirmationHash;
use App\Domain\IAM\AuditContext;
use App\Domain\Tenancy\Enums\OrganizationMembershipStatus;
use App\Events\AssessmentStarted;
use App\Models\Assessment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * draft → in_progress (ADR-0015, items 5, 8, 9, 10, 11 and 12). Copies the
 * environment's current scope, reference and responsible under its lock,
 * only when the caller confirms them with the SHA-256 the show returned
 * (ScopeConfirmationHash, algorithm v2: scope, reference, responsible and the
 * execution window; Engineering Owner decisions D1 to D3 of 2026-12-21 and of
 * 2026-12-22).
 *
 * The refusals, in the order they are checked; each one writes nothing and
 * dispatches no event:
 *
 * 1. and 2., top-down while each lock is taken (AssessmentLock): an
 *    assessment or ancestor of another organization is not found (404); an
 *    archived Project, Application, specification or Environment throws its
 *    own lifecycle exception (409);
 * 3. status that cannot start: 409;
 * 4. no whole window, or now outside it: 409;
 * 5. environment responsible without an active membership: 409;
 * 6. environment scope empty after trim(): 422;
 * 7. actor without a membership in the organization: not found;
 * 8. confirmation that is not the hash of the locked environment row and of
 *    the locked assessment's window,
 *    compared byte for byte with hash_equals() (an uppercase or padded hash
 *    is a mismatch): 409, without the hash or the scope in the message.
 *
 * The confirmation is compared last, against the environment row read under
 * FOR SHARE and the window read from the assessment row locked FOR UPDATE
 * ($locked), not the model the caller holds: an edit that committed before
 * the lock is a mismatch. An edit takes those rows FOR UPDATE, so by
 * PostgreSQL's lock rules it cannot commit between the comparison and the
 * copy; the tests show the statement order, not a concurrent run (RK4). Its
 * shape (64 lowercase hex digits) belongs to the request of the public
 * start (P4-T07); here any other string is a mismatch, including one that
 * is not valid UTF-8 (409). JsonException (a 500) concerns only Environment
 * text that is not valid UTF-8, which is unreachable: PostgreSQL rejects
 * such bytes.
 *
 * Internal until P4-T07 is integrated: the checklist is still a
 * precondition of the public start, so nothing outside the tests may call
 * this (GOVERNANCE §6.5; guarded by AssessmentEntrypointTest). Engineering
 * Owner decisions of 2026-12-13 (option A) and 2026-12-21 (D1).
 */
class StartAssessment
{
    public static function execute(Organization $organization, Assessment $assessment, User $actor, string $confirmedScopeSha256, AuditContext $context): void
    {
        DB::transaction(function () use ($organization, $assessment, $actor, $confirmedScopeSha256, $context) {
            $locked = AssessmentLock::forTransition($organization, $assessment);

            if (! $locked->status->canTransitionTo(AssessmentStatus::InProgress)) {
                throw AssessmentLifecycleException::invalidTransition($locked, AssessmentStatus::InProgress);
            }

            if ($locked->authorized_from === null || $locked->authorized_until === null) {
                throw AssessmentLifecycleException::windowMissing($locked);
            }

            // Both ends included (Engineering Owner decision of 2026-12-13, U1).
            $now = now()->toImmutable();
            if ($now->lt($locked->authorized_from) || $now->gt($locked->authorized_until)) {
                throw AssessmentLifecycleException::outsideWindow($locked);
            }

            $environment = $locked->environment;

            // Active means the membership status, as when the environment
            // responsible is assigned (decision of 2026-12-13, U2).
            $responsible = OrganizationMembership::query()
                ->whereKey($environment->responsible_membership_id)
                ->whereBelongsTo($organization)
                ->where('status', OrganizationMembershipStatus::Active)
                ->sharedLock()
                ->first();

            if ($responsible === null) {
                throw AssessmentLifecycleException::responsibleInactive($locked);
            }

            // An empty scope authorizes nothing, so there is nothing to copy
            // (Engineering Owner decision of 2026-12-13, U5/S2). Read from
            // the locked row: the request validated it only when it was saved.
            if (trim($environment->authorized_scope) === '') {
                throw ValidationException::withMessages([
                    'authorized_scope' => 'The environment has no authorized scope to start from.',
                ]);
            }

            $startedBy = $actor->organizationMemberships()->whereBelongsTo($organization)->sole();

            $current = ScopeConfirmationHash::hash(
                $environment->authorized_scope,
                $environment->authorization_reference,
                $environment->responsible_membership_id,
                $locked->authorized_from,
                $locked->authorized_until,
            );

            if (! hash_equals($current, $confirmedScopeSha256)) {
                throw AssessmentLifecycleException::scopeConfirmationMismatch($locked);
            }

            $locked->authorized_scope = $environment->authorized_scope;
            $locked->authorization_reference = $environment->authorization_reference;
            $locked->responsible_membership_id = $responsible->id;
            $locked->started_by_membership_id = $startedBy->id;
            $locked->started_at = $now;
            $locked->status = AssessmentStatus::InProgress;
            $locked->save();

            event(new AssessmentStarted($locked, $context->forOrganization($organization->id)));
        });
    }
}
