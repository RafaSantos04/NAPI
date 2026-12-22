<?php

namespace App\Domain\Assessments;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Confirmation hash algorithm v2 (ADR-0015, item 11; Engineering Owner
 * decisions D2 and D3 of 2026-12-21 and the decision of 2026-12-22 that adds
 * the execution window, GOVERNANCE §13). The show returns it, the start
 * compares it and the assessment_started audit entry records it, so all three
 * take it from here. Changing anything below changes every historical
 * confirmation and needs an explicit Engineering Owner decision (a v3), never
 * a silent edit.
 *
 * v2 supersedes v1, which confirmed only [scope, reference, responsible] and
 * was replaced before P4-T06 was merged: no released state of main used it
 * and nothing was stored under it (D3 recomputes). The response and the
 * audit entry carry no algorithm marker: an entry without one is v2, so any
 * future v3 must add a marker and needs an Owner decision.
 *
 * Algorithm v2:
 *
 * 1. Input: the positional list [authorized_scope, authorization_reference,
 *    responsible_membership_id, authorized_from, authorized_until], in that
 *    order. The first three are a string or null, as stored: no trim, no
 *    coalescing of '' and null, no cast, no Unicode or case normalization,
 *    nothing that depends on locale. The last two are an instant or null:
 *    an instant becomes the string of that instant in UTC formatted
 *    Y-m-d\TH:i:s.u\Z (for example "2026-12-06T10:00:00.000000Z"), converted
 *    with utc() here whatever the zone the caller holds, with microseconds
 *    kept; a missing instant stays null. Nothing else enters (not the title).
 * 2. Canonical form: recursively, an array that is a list (array_is_list)
 *    keeps its order; any other array is a map, sorted by key with ksort()
 *    and SORT_STRING and encoded as a JSON object. Keys are compared byte by
 *    byte as UTF-8 (strcmp order, which is what SORT_STRING does), not by
 *    UTF-16 code unit. The outer list is a list,
 *    so its positions are never sorted. v2 inputs hold no map; the rule is
 *    part of the contract for any future nested value. Values other than
 *    arrays, strings, integers, booleans and null (floats, objects) are
 *    refused: their encoding is not defined by v2.
 * 3. Serialization: PHP json_encode() of the canonical form with exactly
 *    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES |
 *    JSON_UNESCAPED_LINE_TERMINATORS, no other flag.
 * 4. Hash: SHA-256 of those UTF-8 bytes, as 64 lowercase hexadecimal digits.
 *
 * PHP behaviours this relies on, stated for anyone reproducing it elsewhere:
 * the output has no whitespace between tokens; non-ASCII characters,
 * U+2028, U+2029 and "/" are written raw; '"' and '\' are escaped as \" and
 * \\; the control characters U+0008, U+0009, U+000A, U+000C and U+000D are
 * written \b, \t, \n, \f and \r, the other ones below U+0020 as \u00XX with
 * lowercase hex digits; DEL (U+007F) is written raw; an empty array encodes
 * as [] (an empty map cannot be told from an empty list); a numeric string
 * key such as "10" becomes the integer key 10 and sorts as the string "10".
 * Text that is not valid UTF-8 throws JsonException instead of being
 * replaced or dropped, so two different values never share a hash.
 */
class ScopeConfirmationHash
{
    public const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS;

    /**
     * The confirmation of one authorization: 64 lowercase hex digits.
     */
    public static function hash(?string $scope, ?string $reference, ?string $responsibleMembershipId, ?CarbonInterface $authorizedFrom, ?CarbonInterface $authorizedUntil): string
    {
        return hash('sha256', self::serialize($scope, $reference, $responsibleMembershipId, $authorizedFrom, $authorizedUntil));
    }

    /**
     * The exact bytes that are hashed.
     */
    public static function serialize(?string $scope, ?string $reference, ?string $responsibleMembershipId, ?CarbonInterface $authorizedFrom, ?CarbonInterface $authorizedUntil): string
    {
        return self::encode([
            $scope,
            $reference,
            $responsibleMembershipId,
            self::instant($authorizedFrom),
            self::instant($authorizedUntil),
        ]);
    }

    /**
     * An instant as step 1 writes it: UTC, microseconds kept, or null.
     */
    private static function instant(?CarbonInterface $instant): ?string
    {
        return $instant?->toImmutable()->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    /**
     * The canonical JSON of any value v2 defines (steps 2 and 3).
     */
    public static function encode(mixed $value): string
    {
        return json_encode(self::canonical($value), self::JSON_FLAGS);
    }

    private static function canonical(mixed $value): mixed
    {
        if (is_float($value) || is_object($value) || is_resource($value)) {
            throw new InvalidArgumentException('The confirmation hash algorithm v2 does not define a value of type '.get_debug_type($value).'.');
        }

        if (! is_array($value)) {
            return $value;
        }

        $items = array_map(self::canonical(...), $value);

        if (array_is_list($items)) {
            return $items;
        }

        ksort($items, SORT_STRING);

        // An object, so a map whose sorted keys happen to read 0, 1, 2 is not
        // encoded as a list.
        return (object) $items;
    }
}
