<?php

namespace App\Domain\ApiInventory;

use App\Domain\ApiInventory\Exceptions\OpenApiParseException;
use JsonException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class OpenApiParser
{
    // Also the import route's body limit (ADR-0014, decision 13).
    public const MAX_BYTES = 2 * 1024 * 1024;

    // symfony/yaml takes seconds per MB; 512 KB keeps the worst case measured
    // well inside the 5 s budget (ADR-0014). JSON decodes 2 MB in a fraction.
    private const MAX_YAML_BYTES = 512 * 1024;

    private const MAX_DEPTH = 64;

    // The path is part of api_endpoints_identity_unique, and PostgreSQL
    // refuses an index entry above 2,704 bytes (FIND-042).
    private const MAX_PATH_BYTES = 2000;

    private const MAX_OPERATIONS = 2000;

    private const MAX_REFERENCES = 10000;

    // YAML aliases copy subtrees by value: a few hundred bytes can decode
    // into millions of nodes (ADR-0014, "billion laughs").
    private const MAX_NODES = 500000;

    private const METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

    private int $references = 0;

    private int $nodes = 0;

    /** @var array<string, mixed> the definition each reference ends at */
    private array $definitions = [];

    /** @var array<string, mixed> */
    private array $document = [];

    public function parse(string $rawDocument, string $format): OpenApiDocument
    {
        $this->references = 0;
        $this->nodes = 0;
        $this->definitions = [];
        if (strlen($rawDocument) > self::MAX_BYTES) {
            throw $this->error('limit_exceeded', '', 'The document exceeds the 2 MB limit.');
        }
        if ($format === 'yaml' && strlen($rawDocument) > self::MAX_YAML_BYTES) {
            throw $this->error('limit_exceeded', '', 'A YAML document exceeds the 512 KB limit; send it as JSON, up to 2 MB.');
        }
        if (preg_match('//u', $rawDocument) !== 1) {
            throw $this->error('malformed', '', 'The document must be valid UTF-8.');
        }
        // A YAML comment may carry one, and raw_document would be cut there.
        $this->rejectNullCharacter($rawDocument, '');

        $decoded = $this->decode($rawDocument, $format);
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw $this->error('malformed', '', 'The document root must be an object.');
        }

        $this->document = $decoded;
        $version = $decoded['openapi'] ?? null;
        if (isset($decoded['swagger']) && ! isset($decoded['openapi'])) {
            throw $this->error('unsupported_version', '/swagger', 'Convert Swagger 2.0 to OpenAPI 3 before importing.');
        }
        // The patch number is bounded so the value fits the version's
        // openapi_version column (FIND-039).
        if (! is_string($version) || preg_match('/^3\.(?:0|1)\.\d{1,9}$/D', $version) !== 1) {
            throw $this->error('unsupported_version', '/openapi', 'Only OpenAPI 3.0.x and 3.1.x are supported.');
        }

        $info = $decoded['info'] ?? null;
        if (! is_array($info) || array_is_list($info)) {
            throw $this->error('malformed', '/info', 'The info field must be an object.');
        }
        // The lengths of the version's columns: a longer value is the
        // client's error (422), not a database one (FIND-039).
        foreach (['title' => 255, 'version' => 100] as $field => $maxLength) {
            if (! is_string($info[$field] ?? null) || trim($info[$field]) === '') {
                throw $this->error('malformed', '/info/'.$field, 'This field must be a non-empty string.');
            }
            if (mb_strlen($info[$field]) > $maxLength) {
                throw $this->error('limit_exceeded', '/info/'.$field, "This field exceeds {$maxLength} characters.");
            }
            $this->rejectNullCharacter($info[$field], '/info/'.$field);
        }

        $paths = $decoded['paths'] ?? null;
        if (! is_array($paths) || (array_is_list($paths) && $paths !== [])) {
            throw $this->error('malformed', '/paths', 'The paths field must be an object.');
        }

        $this->validateTree($decoded, []);

        $endpoints = [];
        $templates = [];
        foreach ($paths as $path => $pathItem) {
            $pathPointer = '/paths/'.$this->escape((string) $path);
            if (! is_string($path) || ! str_starts_with($path, '/') || str_contains($path, '?') || str_contains($path, '#')) {
                throw $this->error('malformed', $pathPointer, 'A path must start with / and contain no query or fragment.');
            }
            if (strlen($path) > self::MAX_PATH_BYTES) {
                throw $this->error('limit_exceeded', $pathPointer, 'A path exceeds 2,000 bytes.');
            }
            $this->rejectNullCharacter($path, $pathPointer);
            $template = self::pathTemplate($path);
            if (isset($templates[$template])) {
                throw $this->error('malformed', $pathPointer, 'Paths that differ only in parameter names are identical.');
            }
            $templates[$template] = true;
            if (! is_array($pathItem) || ($pathItem !== [] && array_is_list($pathItem))) {
                throw $this->error('malformed', $pathPointer, 'A path item must be an object.');
            }
            if (isset($pathItem['$ref'])) {
                $pathItem = $this->definitionOf($pathItem['$ref'], $pathPointer.'/$ref');
                if (! is_array($pathItem) || ($pathItem !== [] && array_is_list($pathItem))) {
                    throw $this->error('malformed', $pathPointer.'/$ref', 'A path reference must point to an object.');
                }
            }
            foreach ($pathItem as $method => $operation) {
                if (! in_array($method, self::METHODS, true)) {
                    if (! in_array($method, ['summary', 'description', 'servers', 'parameters', '$ref'], true) && ! str_starts_with((string) $method, 'x-')) {
                        throw $this->error('malformed', $pathPointer.'/'.$this->escape((string) $method), 'This path item field is not supported.');
                    }

                    continue;
                }
                $pointer = $pathPointer.'/'.$method;
                if (! is_array($operation) || ($operation !== [] && array_is_list($operation))) {
                    throw $this->error('malformed', $pointer, 'An operation must be an object.');
                }
                if (! is_array($operation['responses'] ?? null) || $operation['responses'] === []) {
                    throw $this->error('malformed', $pointer.'/responses', 'An operation must define responses.');
                }
                foreach (['operationId', 'summary'] as $field) {
                    if (isset($operation[$field]) && ! is_string($operation[$field])) {
                        throw $this->error('malformed', $pointer.'/'.$field, 'This field must be a string.');
                    }
                    $this->rejectNullCharacter($operation[$field] ?? '', $pointer.'/'.$field);
                }
                $endpoints[] = [
                    'path' => $path,
                    'method' => strtoupper($method),
                    'operation_id' => $operation['operationId'] ?? null,
                    'summary' => $operation['summary'] ?? null,
                ];
                if (count($endpoints) > self::MAX_OPERATIONS) {
                    throw $this->error('limit_exceeded', $pointer, 'The document exceeds 2,000 operations.');
                }
            }
        }

        return new OpenApiDocument($format, $version, $info['title'], $info['version'], $endpoints);
    }

    /**
     * OpenAPI treats /pets/{id} and /pets/{petId} as the same path; the
     * api_endpoints_identity_unique index applies the same rule.
     */
    public static function pathTemplate(string $path): string
    {
        return (string) preg_replace('/\{[^}]*\}/', '{}', $path);
    }

    private function decode(string $rawDocument, string $format): mixed
    {
        try {
            return match ($format) {
                'json' => json_decode($rawDocument, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR),
                // Without objects, constants or custom tags, and refusing them
                // instead of reading them as null (FIND-040).
                'yaml' => Yaml::parse($rawDocument, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE),
                default => throw $this->error('malformed', '', 'The document format must be JSON or YAML.'),
            };
        } catch (JsonException|ParseException $exception) {
            // Parser diagnostics can include source text; the API receives only our stable message.
            throw $this->error('malformed', '', 'The document could not be parsed.');
        }
    }

    /**
     * The path travels as segments: joining them at every node would copy a
     * huge key once per child (FIND-041).
     *
     * @param  list<int|string>  $segments
     */
    private function validateTree(mixed $node, array $segments): void
    {
        $this->countNode($segments);
        if (count($segments) > self::MAX_DEPTH) {
            throw $this->error('limit_exceeded', $segments, 'The document exceeds the nesting limit.');
        }
        if (! is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === '$ref') {
                $childSegments = [...$segments, '$ref'];
                if (! is_string($value) || ! str_starts_with($value, '#/')) {
                    throw $this->error('external_ref', $childSegments, 'Only local references are supported.');
                }
                if (++$this->references > self::MAX_REFERENCES) {
                    throw $this->error('limit_exceeded', $childSegments, 'The document exceeds 10,000 references.');
                }
                // The target is inside this document, so this walk reaches it
                // anyway. Following it here would reject recursive schemas and
                // count every hop as nesting (ADR-0014, P3-T07 amendment).
                $this->definitionOf($value, $childSegments);

                continue;
            }
            if (! is_array($value)) {
                $this->countNode($segments);

                continue;
            }
            $this->validateTree($value, [...$segments, $key]);
        }
    }

    /** @param  list<int|string>  $segments */
    private function countNode(array $segments): void
    {
        if (++$this->nodes > self::MAX_NODES) {
            throw $this->error('limit_exceeded', $segments, 'The document exceeds the node limit.');
        }
    }

    /**
     * Follows a chain of references to its definition. A schema may contain
     * itself, but a chain that only leads to references defines nothing.
     *
     * @param  string|list<int|string>  $pointer
     */
    private function definitionOf(string $reference, string|array $pointer): mixed
    {
        $chain = [];
        while (! array_key_exists($reference, $this->definitions)) {
            if (isset($chain[$reference])) {
                throw $this->error('ref_cycle', $pointer, 'A reference must lead to a definition, not back to itself.');
            }
            $chain[$reference] = true;
            $target = $this->resolveReference($reference, $pointer);
            $next = is_array($target) ? ($target['$ref'] ?? null) : null;
            // An invalid $ref is reported by the walk, at its own pointer.
            if (! is_string($next) || ! str_starts_with($next, '#/')) {
                $this->definitions[$reference] = $target;

                break;
            }
            $pointer = substr($reference, 1).'/$ref';
            $reference = $next;
        }

        // Every link is remembered, so a long chain is followed only once.
        foreach (array_keys($chain) as $link) {
            $this->definitions[$link] = $this->definitions[$reference];
        }

        return $this->definitions[$reference];
    }

    /** @param  string|list<int|string>  $pointer */
    private function resolveReference(string $reference, string|array $pointer): mixed
    {
        $target = $this->document;
        foreach (explode('/', substr($reference, 2)) as $encodedPart) {
            if (preg_match('/~(?![01])/', $encodedPart) === 1) {
                throw $this->error('malformed', $pointer, 'The local reference is invalid.');
            }
            $part = str_replace(['~1', '~0'], ['/', '~'], $encodedPart);
            if (! is_array($target) || ! array_key_exists($part, $target)) {
                throw $this->error('malformed', $pointer, 'The local reference does not exist.');
            }
            $target = $target[$part];
        }

        return $target;
    }

    // Only for text the import stores: PostgreSQL has no null character, and
    // the driver would cut the value there (FIND-043). A schema may use one.
    private function rejectNullCharacter(string $text, string $pointer): void
    {
        if (str_contains($text, "\0")) {
            throw $this->error('malformed', $pointer, 'This text must not contain a null character.');
        }
    }

    private function escape(string $part): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $part);
    }

    /** @param  string|list<int|string>  $pointer a ready pointer, or the segments to build it from */
    private function error(string $reason, string|array $pointer, string $message): OpenApiParseException
    {
        if (is_array($pointer)) {
            $pointer = implode('', array_map(fn (int|string $segment) => '/'.$this->escape((string) $segment), $pointer));
        }

        // Any key may be in the pointer, and the audit entry is jsonb, which
        // refuses a null character (FIND-043).
        return new OpenApiParseException($reason, str_replace("\0", '\u0000', $pointer), $message);
    }
}
