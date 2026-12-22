<?php

// AGENT-INFRA-04: mechanical checks of the execution history dataset
// (.engineering/memory). Database-free; reads the schema file, so the schema
// can use only the keywords of executionHistoryKeywords(). Append-only is not
// provable here (ENG-FIND-044): the Engineering Manager checks
// `git diff --numstat` and Engineering Assurance or Quality Engineering the
// line hashes.

/**
 * @return array{schema: array<string, mixed>, raw: string, lines: list<string>, records: list<array<string, mixed>>}
 */
function executionHistoryDataset(): array
{
    $dir = dirname(__DIR__, 2).'/.engineering/memory/';
    $raw = (string) file_get_contents($dir.'execution-history.jsonl');
    $lines = array_values(array_filter(explode("\n", $raw), fn (string $line): bool => trim($line) !== ''));

    return [
        'schema' => json_decode((string) file_get_contents($dir.'execution-history.schema.json'), true),
        'raw' => $raw,
        'lines' => $lines,
        'records' => array_map(fn (string $line) => json_decode($line, true), $lines),
    ];
}

/**
 * @return list<string>
 */
function executionHistoryKeywords(): array
{
    return ['type', 'required', 'enum', 'pattern', 'properties', 'additionalProperties', '$schema', '$id', 'title', 'description'];
}

/**
 * @param  array<string, mixed>  $node
 * @return list<string> keywords of a schema node and its properties that the check does not read
 */
function executionHistoryUnsupportedKeywords(array $node): array
{
    $found = array_values(array_diff(array_keys($node), executionHistoryKeywords()));

    foreach ($node['properties'] ?? [] as $property) {
        $found = [...$found, ...executionHistoryUnsupportedKeywords($property)];
    }

    return $found;
}

function executionHistoryTypeMatches(mixed $value, string $type): bool
{
    return match ($type) {
        'string' => is_string($value),
        'integer' => is_int($value),
        'number' => is_int($value) || is_float($value),
        'object' => is_array($value) && ! array_is_list($value),
        'array' => is_array($value) && array_is_list($value),
        default => false,
    };
}

/**
 * @param  array<string, mixed>  $rule
 */
function executionHistoryViolation(string $field, mixed $value, array $rule): ?string
{
    if (! array_filter((array) $rule['type'], fn (string $type): bool => executionHistoryTypeMatches($value, $type))) {
        return "$field: type";
    }

    if (isset($rule['enum']) && ! in_array($value, $rule['enum'], true)) {
        return "$field: enum";
    }

    if (isset($rule['pattern']) && is_string($value) && preg_match('~'.$rule['pattern'].'~u', $value) !== 1) {
        return "$field: pattern";
    }

    if ((is_int($value) || is_float($value)) && $value < 0) {
        return "$field: negative";
    }

    if ($field === 'timestamp' && is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})(T|$)/', $value, $m) === 1
        && ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return "$field: not a calendar date";
    }

    return null;
}

/**
 * @return array<string, string> detector name => pattern
 */
function executionHistorySecretPatterns(): array
{
    return [
        'provider key prefix' => '/\b'.'s'.'k-(?:ant-|proj-)?[A-Za-z0-9_-]{16,}/',
        'vendor token prefix' => '/\b(?:gh[pousr]_|AK'.'IA|xo'.'x[abp]-)[A-Za-z0-9-]{12,}/',
        'private key block' => '/-{5}BEGIN/',
        // Only these labels; a person still reads every line (README §5).
        'inline credential' => '/[A-Za-z_]*(?:se'.'cret|tok'.'en|pass'.'word|pass'.'wd|pw'.'d|sen'.'ha|cha'.'ve|creden'.'cial|api[_-]?key|access[_-]?key|bea'.'rer|authori'.'zation)[A-Za-z0-9_-]*\s*[=:]\s*\S{4,}/i',
        'bearer header' => '/\bBea'.'rer\s+[A-Za-z0-9._~+\/=-]{8,}/i',
        'e-mail address' => '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/',
        'CPF' => '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/',
        // A run of 40+ token characters with a digit, an uppercase and a
        // lowercase letter (filtered in executionHistorySecretKinds()). Hex
        // SHAs and most ids and paths fail that mix; a long path or a SHA-256
        // can still be flagged, which fails safe.
        'long unbroken token' => '/[A-Za-z0-9+\/_=-]{40,}/',
        'long lowercase hex run' => '/(?<![A-Za-z0-9])[0-9a-f]{41,}(?![A-Za-z0-9])/',
    ];
}

/**
 * @return list<string> detector names that match the raw line or any decoded string value
 */
function executionHistoryLineSecretKinds(string $line): array
{
    $texts = [$line];
    $decoded = (array) json_decode($line, true);
    array_walk_recursive($decoded, function (mixed $value) use (&$texts): void {
        if (is_string($value)) {
            $texts[] = $value;
        }
    });

    return array_values(array_unique(array_merge(...array_map('executionHistorySecretKinds', $texts))));
}

// Last execution number of the Appendix B backfill; later lines are `handoff:` lines.
const EXECUTION_HISTORY_BACKFILL_LAST = 29;

/**
 * @param  array<string, mixed>  $record
 * @return list<string> cross-field rules that the record breaks
 */
function executionHistoryCrossFieldProblems(array $record): array
{
    $problems = [];
    $notAvailable = 'NOT AVAILABLE';

    $backfill = str_starts_with((string) $record['source_ref'], 'Appendix B');

    if ($backfill && (int) substr((string) $record['execution_id'], 5) > EXECUTION_HISTORY_BACKFILL_LAST) {
        $problems[] = 'source_ref: Appendix B is only for the backfill range';
        $backfill = false;
    }

    if (! $backfill
        && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/', (string) $record['timestamp']) !== 1) {
        $problems[] = 'timestamp: a new line needs a full ISO 8601 datetime with a timezone';
    }

    $mustBeNotAvailable = match ($record['token_source']) {
        $notAvailable => ['input_tokens', 'output_tokens', 'total_tokens'],
        'harness-reported' => ['input_tokens', 'output_tokens'],
        'tool-reported' => ['total_tokens'],
        default => [],
    };

    foreach ($mustBeNotAvailable as $field) {
        if ($record[$field] !== $notAvailable) {
            $problems[] = "$field: token_source is {$record['token_source']}";
        }
    }

    if (is_int($record['reported_cost']) || is_float($record['reported_cost'])) {
        if ($record['cost_source'] === $notAvailable) {
            $problems[] = 'cost_source: reported_cost is a number';
        }
    }

    return $problems;
}

/**
 * @return list<string> detector names that match the text
 */
function executionHistorySecretKinds(string $text): array
{
    $mixedClass = fn (string $run): bool => preg_match('/\d/', $run) === 1
        && preg_match('/[A-Z]/', $run) === 1
        && preg_match('/[a-z]/', $run) === 1;

    return array_keys(array_filter(
        executionHistorySecretPatterns(),
        function (string $pattern, string $name) use ($text, $mixedClass): bool {
            if ($name === 'long unbroken token') {
                preg_match_all($pattern, $text, $runs);

                return array_filter($runs[0], $mixedClass) !== [];
            }

            return preg_match($pattern, $text) === 1;
        },
        ARRAY_FILTER_USE_BOTH,
    ));
}

it('keeps the file well formed: one JSON object per line, no blank line, no CR, one final newline', function () {
    $dataset = executionHistoryDataset();
    $raw = $dataset['raw'];

    expect($dataset['lines'])->not->toBeEmpty()
        ->and(str_contains($raw, "\r"))->toBeFalse()
        ->and(str_contains($raw, "\n\n") || str_starts_with($raw, "\n"))->toBeFalse()
        ->and(str_ends_with($raw, "\n") && ! str_ends_with($raw, "\n\n"))->toBeTrue()
        ->and(count(explode("\n", rtrim($raw, "\n"))))->toBe(count($dataset['lines']));

    foreach ($dataset['records'] as $index => $record) {
        expect(is_array($record) && ! array_is_list($record))->toBeTrue('line '.($index + 1).' is not a JSON object');
    }
});

it('uses only schema keywords that this check reads', function () {
    expect(executionHistoryUnsupportedKeywords(executionHistoryDataset()['schema']))->toBe([]);
});

it('keeps every record inside the schema fields, types, enums, patterns and ranges', function () {
    $dataset = executionHistoryDataset();
    $schema = $dataset['schema'];
    $problems = [];

    foreach ($dataset['records'] as $index => $record) {
        $line = $index + 1;

        foreach ($schema['required'] as $field) {
            if (! array_key_exists($field, $record)) {
                $problems[] = "line $line: missing $field";
            }
        }

        foreach ($record as $field => $value) {
            $rule = $schema['properties'][$field] ?? null;
            $problem = $rule !== null
                ? executionHistoryViolation($field, $value, $rule)
                : (($schema['additionalProperties'] ?? true) === false ? "$field: not in schema" : null);

            if ($problem !== null) {
                $problems[] = "line $line, $problem";
            }
        }
    }

    expect($problems)->toBe([]);
});

it('uses schema version 1 and unique execution ids that strictly increase in file order', function () {
    $records = executionHistoryDataset()['records'];
    $ids = array_column($records, 'execution_id');
    $numbers = array_map(fn (string $id): int => (int) substr($id, 5), $ids);

    expect(array_unique(array_column($records, 'schema_version')))->toBe([1])
        ->and(array_unique($ids))->toHaveCount(count($ids));

    foreach ($numbers as $index => $number) {
        if ($index > 0) {
            expect($number)->toBeGreaterThan($numbers[$index - 1], "{$ids[$index]} does not follow {$ids[$index - 1]}");
        }
    }
});

it('keeps the cross-field rules: new-line datetime, token source and cost source', function () {
    $problems = [];

    foreach (executionHistoryDataset()['records'] as $record) {
        foreach (executionHistoryCrossFieldProblems($record) as $problem) {
            $problems[] = $record['execution_id'].', '.$problem;
        }
    }

    expect($problems)->toBe([]);
});

it('flags a record that breaks a cross-field rule, so the rules are not vacuous', function () {
    $valid = [
        'execution_id' => 'EXEC-030',
        'source_ref' => 'handoff: sample',
        'timestamp' => '2026-12-21T10:00:00-03:00',
        'token_source' => 'NOT AVAILABLE',
        'input_tokens' => 'NOT AVAILABLE',
        'output_tokens' => 'NOT AVAILABLE',
        'total_tokens' => 'NOT AVAILABLE',
        'reported_cost' => 0.5,
        'cost_source' => 'tool-reported',
    ];

    expect(executionHistoryCrossFieldProblems($valid))->toBe([])
        ->and(executionHistoryCrossFieldProblems([...$valid, 'timestamp' => '2026-12-21']))->toHaveCount(1)
        ->and(executionHistoryCrossFieldProblems([...$valid, 'timestamp' => '2026-12-21T10:00:00']))->toHaveCount(1)
        ->and(executionHistoryCrossFieldProblems([...$valid, 'execution_id' => 'EXEC-001', 'source_ref' => 'Appendix B.1, row 1', 'timestamp' => '2026-12-21']))->toBe([])
        ->and(executionHistoryCrossFieldProblems([...$valid, 'total_tokens' => 10]))->toHaveCount(1)
        ->and(executionHistoryCrossFieldProblems([...$valid, 'execution_id' => 'EXEC-030', 'source_ref' => 'Appendix B.1, row 1', 'timestamp' => '2026-12-21']))->not->toBe([])
        ->and(executionHistoryCrossFieldProblems([...$valid, 'execution_id' => 'EXEC-029', 'source_ref' => 'Appendix B.1, row 1', 'timestamp' => '2026-12-21']))->toBe([])
        ->and(executionHistoryCrossFieldProblems([...$valid, 'token_source' => 'harness-reported', 'input_tokens' => 5, 'output_tokens' => 'NOT AVAILABLE', 'total_tokens' => 10]))->toHaveCount(1)
        ->and(executionHistoryCrossFieldProblems([...$valid, 'token_source' => 'harness-reported', 'input_tokens' => 'NOT AVAILABLE', 'output_tokens' => 'NOT AVAILABLE', 'total_tokens' => 10]))->toBe([])
        ->and(executionHistoryCrossFieldProblems([...$valid, 'token_source' => 'tool-reported', 'input_tokens' => 5, 'output_tokens' => 6, 'total_tokens' => 11]))->toHaveCount(1)
        ->and(executionHistoryCrossFieldProblems([...$valid, 'token_source' => 'tool-reported', 'input_tokens' => 5, 'output_tokens' => 6, 'total_tokens' => 'NOT AVAILABLE']))->toBe([])
        ->and(executionHistoryCrossFieldProblems([...$valid, 'cost_source' => 'NOT AVAILABLE']))->toHaveCount(1);
});

it('contains no secret-looking value', function () {
    $found = [];

    foreach (executionHistoryDataset()['lines'] as $index => $line) {
        foreach (executionHistoryLineSecretKinds($line) as $kind) {
            $found[] = 'line '.($index + 1).": $kind";
        }
    }

    expect($found)->toBe([]);
});

it('flags a runtime-assembled sample for every secret detector, so the check is not vacuous', function () {
    $samples = [
        'provider key prefix' => 'key '.'s'.'k-'.'ant-'.str_repeat('a', 24),
        'vendor token prefix' => 'gh'.'p_'.str_repeat('A', 20),
        'private key block' => str_repeat('-', 5).'BEGIN PRIVATE KEY',
        'inline credential' => 'pass'.'word'.'='.'abcd1234',
        'bearer header' => 'Bea'.'rer '.str_repeat('Xy7', 4),
        'e-mail address' => 'someone'.'@'.'example.org',
        'CPF' => '123.456.789-09',
        'long unbroken token' => str_repeat('Ab1/', 10),
        'long lowercase hex run' => bin2hex(random_bytes(21)),
    ];

    expect(array_keys($samples))->toBe(array_keys(executionHistorySecretPatterns()));

    foreach ($samples as $kind => $sample) {
        expect(executionHistorySecretKinds($sample))->toContain($kind);
    }

    expect(executionHistorySecretKinds('Appendix B.1, row 1 (t04-doc-requirements)'))->toBe([])
        ->and(executionHistorySecretKinds('access'.'_key = '.str_repeat('Ab1/', 10)))->toContain('inline credential')
        ->and(executionHistorySecretKinds(str_repeat('Ab1-', 10)))->toContain('long unbroken token')
        ->and(executionHistorySecretKinds('my_api'.'_key2: wxyz'))->toContain('inline credential')
        ->and(executionHistorySecretKinds('sen'.'ha: '.'abcd1234'))->toContain('inline credential')
        ->and(executionHistorySecretKinds('pw'.'d=abcd1234'))->toContain('inline credential')
        ->and(executionHistorySecretKinds('Authori'.'zation: Bea'.'rer '.str_repeat('Xy7', 4)))->toContain('bearer header', 'inline credential')
        ->and(executionHistorySecretKinds('tok'.'en-value: abcd1234'))->toContain('inline credential');

    $escaped = (string) json_encode(['result' => 'x '.str_repeat('Ab1/', 10)]);

    expect($escaped)->toContain('\\/')
        ->and(executionHistorySecretKinds($escaped))->not->toContain('long unbroken token')
        ->and(executionHistoryLineSecretKinds($escaped))->toContain('long unbroken token');
});

it('pins the detector boundaries: unformatted CPF, 40 against 39 characters, the lowercase requirement', function () {
    $mixed = fn (int $length): string => 'Ab1'.str_repeat('x', $length - 3);

    expect(executionHistorySecretKinds('12345'.'678909'))->toContain('CPF')
        ->and(executionHistorySecretKinds($mixed(40)))->toContain('long unbroken token')
        ->and(executionHistorySecretKinds($mixed(39)))->not->toContain('long unbroken token')
        ->and(executionHistorySecretKinds('AB1'.str_repeat('C', 40)))->not->toContain('long unbroken token');
});

it('does not flag an orchestration path, a commit SHA, a test path or a source_ref as a secret', function () {
    $controls = [
        implode('-', ['20261221', '145642', 'p4', 't06', 'and', 'agent', 'infra', '04', 'execution', 'advi']),
        bin2hex(random_bytes(20)),
        implode('/', ['tests', 'Feature', 'Security', 'RouteCoverageTest.php']),
        'handoff: .engineering/reports/2026-12-21-agent-infra-04-engineering-memory-v1.md §3, unit U2',
    ];

    expect(strlen($controls[1]))->toBe(40);

    foreach ($controls as $control) {
        expect(executionHistorySecretKinds($control))->toBe([]);
    }
});

it('flags a negative number and an impossible calendar date', function () {
    $schema = executionHistoryDataset()['schema']['properties'];

    expect(executionHistoryViolation('patch_lines', -1, $schema['patch_lines']))->toBe('patch_lines: negative')
        ->and(executionHistoryViolation('timestamp', '2026-02-30', $schema['timestamp']))->toBe('timestamp: not a calendar date')
        ->and(executionHistoryViolation('timestamp', '2026-12-21T10:00:00Z', $schema['timestamp']))->toBeNull();
});
