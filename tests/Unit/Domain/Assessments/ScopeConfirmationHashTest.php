<?php

use App\Domain\Assessments\ScopeConfirmationHash;
use Carbon\CarbonImmutable;

// P4-T06 (ADR-0015, item 11; Engineering Owner decisions D2 of 2026-12-21 and
// the v2 decision of 2026-12-22): confirmation hash algorithm v2, which adds
// the execution window, written out by hand. Each expected string
// and hash was produced outside the class (the hashes with sha256sum), so a
// change of flags, order, normalization or hash function fails here.

const SCOPE_CONFIRMATION_MEMBERSHIP = '01JABCDEFGHJKMNPQRSTVWXYZ0';

/**
 * The positional inputs of one authorization: the three text values and the
 * window as UTC instants (null when missing). Every window input is written
 * with an explicit UTC marker, so the expected values never depend on the
 * zone of php.ini.
 *
 * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?CarbonImmutable, 4: ?CarbonImmutable}
 */
function confirmationInput(?string $scope, ?string $reference, ?string $responsible, ?string $from = null, ?string $until = null): array
{
    return [
        $scope,
        $reference,
        $responsible,
        $from === null ? null : CarbonImmutable::parse($from, 'UTC'),
        $until === null ? null : CarbonImmutable::parse($until, 'UTC'),
    ];
}

dataset('algorithm v2 serializations', [
    'a missing reference is null' => [
        confirmationInput('api.staging.example.test, read-only accounts', null, SCOPE_CONFIRMATION_MEMBERSHIP),
        '["api.staging.example.test, read-only accounts",null,"01JABCDEFGHJKMNPQRSTVWXYZ0",null,null]',
    ],
    'a whole window' => [
        confirmationInput('api.staging.example.test, read-only accounts', null, SCOPE_CONFIRMATION_MEMBERSHIP, '2026-12-06T10:00:00Z', '2026-12-06T18:00:00Z'),
        '["api.staging.example.test, read-only accounts",null,"01JABCDEFGHJKMNPQRSTVWXYZ0","2026-12-06T10:00:00.000000Z","2026-12-06T18:00:00.000000Z"]',
    ],
    'half a window keeps its position' => [
        confirmationInput('x', null, null, null, '2026-12-06T18:00:00Z'),
        '["x",null,null,null,"2026-12-06T18:00:00.000000Z"]',
    ],
    'an empty reference stays empty' => [
        confirmationInput('x', '', null),
        '["x","",null,null,null]',
    ],
    'nothing at all' => [
        confirmationInput(null, null, null),
        '[null,null,null,null,null]',
    ],
    'a numeric text stays a string' => [
        confirmationInput('12345', '67890', SCOPE_CONFIRMATION_MEMBERSHIP),
        '["12345","67890","01JABCDEFGHJKMNPQRSTVWXYZ0",null,null]',
    ],
    'slashes are not escaped' => [
        confirmationInput('https://api.example.com/v1/*', 'SOW/2026', SCOPE_CONFIRMATION_MEMBERSHIP),
        '["https://api.example.com/v1/*","SOW/2026","01JABCDEFGHJKMNPQRSTVWXYZ0",null,null]',
    ],
    'non-ASCII text is written raw' => [
        confirmationInput('Ação: teste 🚀 de homologação', 'Ref-é', SCOPE_CONFIRMATION_MEMBERSHIP),
        '["Ação: teste 🚀 de homologação","Ref-é","01JABCDEFGHJKMNPQRSTVWXYZ0",null,null]',
    ],
    'quotes, backslash, newline and tab are escaped' => [
        confirmationInput("linha1\nlinha2 \"aspas\" \\ \t", 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP),
        '["linha1\nlinha2 \"aspas\" \\\\ \t","SOW-7","01JABCDEFGHJKMNPQRSTVWXYZ0",null,null]',
    ],
    'leading and trailing spaces are kept' => [
        confirmationInput('  staging.example.test  ', ' SOW-7 ', SCOPE_CONFIRMATION_MEMBERSHIP),
        '["  staging.example.test  "," SOW-7 ","01JABCDEFGHJKMNPQRSTVWXYZ0",null,null]',
    ],
    'control characters in lowercase hex, DEL and line separators raw' => [
        confirmationInput("a\x08\x0c\x0d\x1f\x7f\u{2028}\u{2029}b", null, null),
        "[\"a\\b\\f\\r\\u001f\x7f\u{2028}\u{2029}b\",null,null,null,null]",
    ],
]);

it('serializes the authorization as algorithm v2', function (array $input, string $expected) {
    expect(ScopeConfirmationHash::serialize(...$input))->toBe($expected);
})->with('algorithm v2 serializations');

it('hashes the canonical form with SHA-256 in lowercase hex', function (array $input, string $expected) {
    expect(ScopeConfirmationHash::hash(...$input))->toBe($expected);
})->with([
    'a missing reference and no window' => [
        confirmationInput('api.staging.example.test, read-only accounts', null, SCOPE_CONFIRMATION_MEMBERSHIP),
        'd84752d45bf3865e36b32e0dc6d393e267d5b7c6443e4696fc863c3f65534d1b',
    ],
    'a whole window' => [
        confirmationInput('api.staging.example.test, read-only accounts', null, SCOPE_CONFIRMATION_MEMBERSHIP, '2026-12-06T10:00:00Z', '2026-12-06T18:00:00Z'),
        'f16b81134890b1f1abc3798cc64351eb61f208b3f45ecde835a75e0b5cf2616a',
    ],
    'non-ASCII text and half a window' => [
        confirmationInput('Ação: teste 🚀 de homologação', 'Ref-é', SCOPE_CONFIRMATION_MEMBERSHIP, '2026-12-06T10:00:00Z'),
        '33e37233d3ad561a601dba044632071f52b2ffffd531a946e29782949aef3e20',
    ],
    'nothing at all' => [
        confirmationInput(null, null, null),
        '9318536c7a8f9758f3329da9580904b7e529bae5172d5307049f3bb2fb782486',
    ],
]);

it('writes the same instant the same way whatever its offset', function () {
    $utc = CarbonImmutable::parse('2026-12-06T10:00:00Z');
    $offset = CarbonImmutable::parse('2026-12-06T13:00:00+03:00');
    $mutable = new DateTime('2026-12-06T07:00:00-03:00');

    expect(ScopeConfirmationHash::serialize('x', null, null, $offset, $utc))->toBe('["x",null,null,"2026-12-06T10:00:00.000000Z","2026-12-06T10:00:00.000000Z"]')
        ->and(ScopeConfirmationHash::hash('x', null, null, $offset, $utc))->toBe(ScopeConfirmationHash::hash('x', null, null, $utc, $utc))
        ->and(ScopeConfirmationHash::hash('x', null, null, Carbon\Carbon::instance($mutable), $utc))->toBe(ScopeConfirmationHash::hash('x', null, null, $utc, $utc));
});

it('does not change the instant it is given', function () {
    $offset = Carbon\Carbon::parse('2026-12-06T13:00:00+03:00');

    ScopeConfirmationHash::hash('x', null, null, $offset, null);

    expect($offset->format('P'))->toBe('+03:00');
});

it('writes the calendar year and not the ISO week-year, and keeps the extreme years', function (string $from, string $until, string $expected, string $hash) {
    $input = confirmationInput('x', null, null, $from, $until);

    expect(ScopeConfirmationHash::serialize(...$input))->toBe($expected)
        ->and(ScopeConfirmationHash::hash(...$input))->toBe($hash);
})->with([
    // 2027-01-01 belongs to ISO week-year 2026 and 2024-12-30 to 2025.
    'ISO week-year differs from the calendar year' => [
        '2027-01-01T00:00:00Z', '2024-12-30T23:59:59Z',
        '["x",null,null,"2027-01-01T00:00:00.000000Z","2024-12-30T23:59:59.000000Z"]',
        '0dac653855b7c79b70ea8a5b0386feba0c8c7a00d8b2d45c455bd9d619849b07',
    ],
    'the first and the last instant of the four-digit years' => [
        '0001-01-01T00:00:00Z', '9999-12-31T23:59:59Z',
        '["x",null,null,"0001-01-01T00:00:00.000000Z","9999-12-31T23:59:59.000000Z"]',
        '3cb84f63e946355fb5bef889b5b58e772313b5b001f0fb6a46122a39f7751b2f',
    ],
]);

it('keeps microseconds distinct', function () {
    $whole = CarbonImmutable::parse('2026-12-06T10:00:00Z');
    $micro = CarbonImmutable::parse('2026-12-06T10:00:00.000001Z');

    expect(ScopeConfirmationHash::serialize('x', null, null, $micro, null))->toBe('["x",null,null,"2026-12-06T10:00:00.000001Z",null]')
        ->and(ScopeConfirmationHash::hash('x', null, null, $micro, null))->not->toBe(ScopeConfirmationHash::hash('x', null, null, $whole, null));
});

it('changes when only one end of the window changes', function (int $position) {
    $original = confirmationInput('x', 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP, '2026-12-06T10:00:00Z', '2026-12-06T18:00:00Z');
    $changed = $original;
    $changed[$position] = $changed[$position]->addSecond();

    expect(ScopeConfirmationHash::hash(...$changed))->not->toBe(ScopeConfirmationHash::hash(...$original));
})->with(['authorized_from' => 3, 'authorized_until' => 4]);

it('tells a missing end of the window from a present one, and one end from the other', function () {
    $instant = CarbonImmutable::parse('2026-12-06T10:00:00Z');

    expect(ScopeConfirmationHash::hash('x', null, null, $instant, null))
        ->not->toBe(ScopeConfirmationHash::hash('x', null, null, null, $instant))
        ->and(ScopeConfirmationHash::hash('x', null, null, $instant, null))->not->toBe(ScopeConfirmationHash::hash('x', null, null, null, null));
});

it('changes when only one text field changes', function (int $position) {
    $original = confirmationInput('api.staging.example.test', 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP);
    $changed = $original;
    $changed[$position] .= 'x';

    expect(ScopeConfirmationHash::hash(...$changed))->not->toBe(ScopeConfirmationHash::hash(...$original));
})->with(['scope' => 0, 'reference' => 1, 'responsible' => 2]);

it('keeps each value in its own position', function () {
    expect(ScopeConfirmationHash::hash(...confirmationInput('SOW-7', 'api.staging.example.test', SCOPE_CONFIRMATION_MEMBERSHIP)))
        ->not->toBe(ScopeConfirmationHash::hash(...confirmationInput('api.staging.example.test', 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP)));
});

it('tells a missing reference from an empty one', function () {
    expect(ScopeConfirmationHash::hash(...confirmationInput('x', null, SCOPE_CONFIRMATION_MEMBERSHIP)))
        ->not->toBe(ScopeConfirmationHash::hash(...confirmationInput('x', '', SCOPE_CONFIRMATION_MEMBERSHIP)));
});

it('does not normalize Unicode, whitespace or case', function (string $one, string $other) {
    expect(ScopeConfirmationHash::hash(...confirmationInput($one, null, null)))->not->toBe(ScopeConfirmationHash::hash(...confirmationInput($other, null, null)));
})->with([
    // The same "ação" composed (NFC) and decomposed (NFD).
    'Unicode' => ["a\u{00E7}\u{00E3}o", "ac\u{0327}a\u{0303}o"],
    'whitespace' => ['staging.example.test', 'staging.example.test '],
    'case' => ['staging.example.test', 'Staging.example.test'],
]);

it('refuses text that is not valid UTF-8 instead of hashing a replacement', function () {
    expect(fn () => ScopeConfirmationHash::hash(...confirmationInput("staging\xB1\x31", null, null)))->toThrow(JsonException::class);
});

it('encodes maps with their keys sorted, recursively, and lists in their order', function () {
    $encoded = '{"a":[3,1,2],"b":{"x":true,"y":{"m":null,"n":"é"}}}';

    expect(ScopeConfirmationHash::encode(['b' => ['y' => ['n' => 'é', 'm' => null], 'x' => true], 'a' => [3, 1, 2]]))->toBe($encoded)
        ->and(ScopeConfirmationHash::encode(['a' => [3, 1, 2], 'b' => ['x' => true, 'y' => ['m' => null, 'n' => 'é']]]))->toBe($encoded)
        ->and(ScopeConfirmationHash::encode([['z' => 1, 'a' => 2], ['b']]))->toBe('[{"a":2,"z":1},["b"]]')
        // Keys compare as strings, and a map stays an object even when its
        // sorted keys read 0, 1.
        ->and(ScopeConfirmationHash::encode([10 => 'ten', 9 => 'nine']))->toBe('{"10":"ten","9":"nine"}')
        ->and(ScopeConfirmationHash::encode([1 => 'a', 0 => 'b']))->toBe('{"0":"b","1":"a"}');
});

it('refuses values the algorithm does not define', function (mixed $value) {
    expect(fn () => ScopeConfirmationHash::encode([$value]))->toThrow(InvalidArgumentException::class);
})->with([
    'a float' => [1.5],
    'an object' => [new stdClass],
]);
