<?php

use App\Domain\Assessments\ScopeConfirmationHash;

// P4-T06 (ADR-0015, item 11; Engineering Owner decision D2 of 2026-12-21):
// confirmation hash algorithm v1, written out by hand. Each expected string
// and hash was produced outside the class (the hashes with sha256sum), so a
// change of flags, order, normalization or hash function fails here.

const SCOPE_CONFIRMATION_MEMBERSHIP = '01JABCDEFGHJKMNPQRSTVWXYZ0';

dataset('algorithm v1 serializations', [
    'a missing reference is null' => [
        ['api.staging.example.test, read-only accounts', null, SCOPE_CONFIRMATION_MEMBERSHIP],
        '["api.staging.example.test, read-only accounts",null,"01JABCDEFGHJKMNPQRSTVWXYZ0"]',
    ],
    'an empty reference stays empty' => [
        ['x', '', null],
        '["x","",null]',
    ],
    'nothing at all' => [
        [null, null, null],
        '[null,null,null]',
    ],
    'a numeric text stays a string' => [
        ['12345', '67890', SCOPE_CONFIRMATION_MEMBERSHIP],
        '["12345","67890","01JABCDEFGHJKMNPQRSTVWXYZ0"]',
    ],
    'slashes are not escaped' => [
        ['https://api.example.com/v1/*', 'SOW/2026', SCOPE_CONFIRMATION_MEMBERSHIP],
        '["https://api.example.com/v1/*","SOW/2026","01JABCDEFGHJKMNPQRSTVWXYZ0"]',
    ],
    'non-ASCII text is written raw' => [
        ['Ação: teste 🚀 de homologação', 'Ref-é', SCOPE_CONFIRMATION_MEMBERSHIP],
        '["Ação: teste 🚀 de homologação","Ref-é","01JABCDEFGHJKMNPQRSTVWXYZ0"]',
    ],
    'quotes, backslash, newline and tab are escaped' => [
        ["linha1\nlinha2 \"aspas\" \\ \t", 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP],
        '["linha1\nlinha2 \"aspas\" \\\\ \t","SOW-7","01JABCDEFGHJKMNPQRSTVWXYZ0"]',
    ],
    'leading and trailing spaces are kept' => [
        ['  staging.example.test  ', ' SOW-7 ', SCOPE_CONFIRMATION_MEMBERSHIP],
        '["  staging.example.test  "," SOW-7 ","01JABCDEFGHJKMNPQRSTVWXYZ0"]',
    ],
    'control characters in lowercase hex, DEL and line separators raw' => [
        ["a\x08\x0c\x0d\x1f\x7f\u{2028}\u{2029}b", null, null],
        "[\"a\\b\\f\\r\\u001f\x7f\u{2028}\u{2029}b\",null,null]",
    ],
]);

it('serializes the authorization as algorithm v1', function (array $input, string $expected) {
    expect(ScopeConfirmationHash::serialize(...$input))->toBe($expected);
})->with('algorithm v1 serializations');

it('hashes the canonical form with SHA-256 in lowercase hex', function (array $input, string $expected) {
    expect(ScopeConfirmationHash::hash(...$input))->toBe($expected);
})->with([
    'a missing reference' => [
        ['api.staging.example.test, read-only accounts', null, SCOPE_CONFIRMATION_MEMBERSHIP],
        '4c386362c24c6bbc10a3fde3d9b9a995a5b5847df8250d4ab910c612173a3f9a',
    ],
    'non-ASCII text' => [
        ['Ação: teste 🚀 de homologação', 'Ref-é', SCOPE_CONFIRMATION_MEMBERSHIP],
        'a47fe5b22253bc0232b292605b94cc3fefa46d07ea364e4b8d2232f09e81519b',
    ],
    'nothing at all' => [
        [null, null, null],
        'fe44a8cccd89edae70b54c5e58399979bd7d8b12643a8396ad62d089a781b692',
    ],
]);

it('changes when only one field changes', function (int $position) {
    $original = ['api.staging.example.test', 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP];
    $changed = $original;
    $changed[$position] .= 'x';

    expect(ScopeConfirmationHash::hash(...$changed))->not->toBe(ScopeConfirmationHash::hash(...$original));
})->with(['scope' => 0, 'reference' => 1, 'responsible' => 2]);

it('keeps each value in its own position', function () {
    expect(ScopeConfirmationHash::hash('SOW-7', 'api.staging.example.test', SCOPE_CONFIRMATION_MEMBERSHIP))
        ->not->toBe(ScopeConfirmationHash::hash('api.staging.example.test', 'SOW-7', SCOPE_CONFIRMATION_MEMBERSHIP));
});

it('tells a missing reference from an empty one', function () {
    expect(ScopeConfirmationHash::hash('x', null, SCOPE_CONFIRMATION_MEMBERSHIP))
        ->not->toBe(ScopeConfirmationHash::hash('x', '', SCOPE_CONFIRMATION_MEMBERSHIP));
});

it('does not normalize Unicode, whitespace or case', function (string $one, string $other) {
    expect(ScopeConfirmationHash::hash($one, null, null))->not->toBe(ScopeConfirmationHash::hash($other, null, null));
})->with([
    // The same "ação" composed (NFC) and decomposed (NFD).
    'Unicode' => ["a\u{00E7}\u{00E3}o", "ac\u{0327}a\u{0303}o"],
    'whitespace' => ['staging.example.test', 'staging.example.test '],
    'case' => ['staging.example.test', 'Staging.example.test'],
]);

it('refuses text that is not valid UTF-8 instead of hashing a replacement', function () {
    expect(fn () => ScopeConfirmationHash::hash("staging\xB1\x31", null, null))->toThrow(JsonException::class);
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
