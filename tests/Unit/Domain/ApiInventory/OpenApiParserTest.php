<?php

use App\Domain\ApiInventory\Exceptions\OpenApiParseException;
use App\Domain\ApiInventory\OpenApiParser;
use Symfony\Component\Yaml\Yaml;

function openApiJson(array $overrides = []): string
{
    return json_encode([
        'openapi' => '3.1.0',
        'info' => ['title' => 'Orders', 'version' => '1.2'],
        'paths' => ['/orders/{id}' => ['get' => ['operationId' => 'showOrder', 'summary' => 'Show order', 'responses' => ['200' => ['description' => 'OK']]]]],
        ...$overrides,
    ], JSON_THROW_ON_ERROR);
}

it('normalizes JSON operations without changing paths', function () {
    $document = (new OpenApiParser)->parse(openApiJson(), 'json');

    expect($document->format)->toBe('json')
        ->and($document->openApiVersion)->toBe('3.1.0')
        ->and($document->title)->toBe('Orders')
        ->and($document->infoVersion)->toBe('1.2')
        ->and($document->endpoints)->toBe([[
            'path' => '/orders/{id}',
            'method' => 'GET',
            'operation_id' => 'showOrder',
            'summary' => 'Show order',
        ]]);
});

it('parses YAML and resolves escaped local references', function () {
    $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Orders
  version: '1'
paths:
  /orders:
    get:
      responses:
        '200':
          $ref: '#/components/responses/ok~1response'
components:
  responses:
    ok/response:
      description: OK
YAML;

    $document = (new OpenApiParser)->parse($yaml, 'yaml');

    expect($document->endpoints)->toBe([[
        'path' => '/orders',
        'method' => 'GET',
        'operation_id' => null,
        'summary' => null,
    ]]);
});

it('normalizes operations from a local path item reference', function () {
    $body = openApiJson([
        'paths' => ['/orders' => ['$ref' => '#/components/pathItems/orders']],
        'components' => ['pathItems' => ['orders' => [
            'post' => ['responses' => ['201' => ['description' => 'Created']]],
        ]]],
    ]);

    expect((new OpenApiParser)->parse($body, 'json')->endpoints)->toBe([[
        'path' => '/orders',
        'method' => 'POST',
        'operation_id' => null,
        'summary' => null,
    ]]);
});

it('rejects malformed input without exposing its contents', function (string $body, string $format, string $reason, string $pointer) {
    try {
        (new OpenApiParser)->parse($body, $format);
        test()->fail('Expected a parser error.');
    } catch (OpenApiParseException $exception) {
        expect($exception->reason)->toBe($reason)
            ->and($exception->pointer)->toBe($pointer)
            ->and($exception->responseBody()['message'])->toBe('The OpenAPI document is invalid.')
            ->and($exception->responseBody())->not->toContain($body);
    }
})->with([
    'invalid JSON' => ['{"secret":"client secret",', 'json', 'malformed', ''],
    'invalid YAML tag' => ['!php/object:O:8:"stdClass":0:{}', 'yaml', 'malformed', ''],
    'invalid UTF-8' => ["\xFF", 'json', 'malformed', ''],
    'Swagger 2' => [openApiJson(['openapi' => null, 'swagger' => '2.0']), 'json', 'unsupported_version', '/swagger'],
    'unsupported version' => [openApiJson(['openapi' => '3.2.0']), 'json', 'unsupported_version', '/openapi'],
    'external reference' => [openApiJson(['components' => ['schemas' => ['Order' => ['$ref' => 'https://example.com/schema']]]]), 'json', 'external_ref', '/components/schemas/Order/$ref'],
    'missing reference' => [openApiJson(['components' => ['schemas' => ['Order' => ['$ref' => '#/components/schemas/Missing']]]]), 'json', 'malformed', '/components/schemas/Order/$ref'],
    'reference cycle' => [openApiJson(['components' => ['schemas' => ['Order' => ['$ref' => '#/components/schemas/Order']]]]), 'json', 'ref_cycle', '/components/schemas/Order/$ref'],
    'paths differing only in parameter names' => [openApiJson(['paths' => [
        '/orders/{id}' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]],
        '/orders/{orderId}' => ['delete' => ['responses' => ['204' => ['description' => 'Deleted']]]],
    ]]), 'json', 'malformed', '/paths/~1orders~1{orderId}'],
    'invalid path' => [openApiJson(['paths' => ['orders' => ['get' => ['responses' => []]]]]), 'json', 'malformed', '/paths/orders'],
    'unknown path item field' => [openApiJson(['paths' => ['/orders' => ['GET' => ['responses' => []]]]]), 'json', 'malformed', '/paths/~1orders/GET'],
    'missing responses' => [openApiJson(['paths' => ['/orders' => ['get' => []]]]), 'json', 'malformed', '/paths/~1orders/get/responses'],
]);

it('limits document bytes before decoding', function () {
    $body = str_repeat(' ', 2 * 1024 * 1024 + 1);

    expect(fn () => (new OpenApiParser)->parse($body, 'json'))
        ->toThrow(OpenApiParseException::class, 'The document exceeds the 2 MB limit.');
});

it('limits YAML documents to 512 KB before decoding', function () {
    $body = str_repeat(' ', 512 * 1024 + 1);

    expect(fn () => (new OpenApiParser)->parse($body, 'yaml'))
        ->toThrow(OpenApiParseException::class, 'A YAML document exceeds the 512 KB limit; send it as JSON, up to 2 MB.');
});

it('rejects YAML aliases that expand into millions of nodes', function () {
    // A few hundred bytes that decode into 10^6 strings: each alias copies the list above it.
    $yaml = "openapi: 3.1.0
info: {title: Orders, version: '1'}
paths: {}
x-a0: &a0 [lol, lol, lol, lol, lol, lol, lol, lol, lol, lol]
";
    for ($level = 1; $level <= 5; $level++) {
        $yaml .= "x-a{$level}: &a{$level} [".implode(', ', array_fill(0, 10, '*a'.($level - 1))).']
';
    }

    expect(fn () => (new OpenApiParser)->parse($yaml, 'yaml'))
        ->toThrow(OpenApiParseException::class, 'The document exceeds the node limit.');
});

it('does not multiply the nodes of a target by the references to it', function () {
    // 9,000 references to a 100-node schema: walking it per reference would
    // visit 900,000 nodes and break the node limit.
    $properties = [];
    for ($index = 0; $index < 49; $index++) {
        $properties['field'.$index] = ['type' => 'string'];
    }

    $document = (new OpenApiParser)->parse(openApiJson([
        'components' => ['schemas' => ['Order' => ['type' => 'object', 'properties' => $properties]]],
        'x-references' => array_fill(0, 9000, ['$ref' => '#/components/schemas/Order']),
    ]), 'json');

    expect($document->endpoints)->toHaveCount(1);
});

it('accepts recursive schemas', function (array $schemas) {
    $document = (new OpenApiParser)->parse(openApiJson(['components' => ['schemas' => $schemas]]), 'json');

    expect($document->endpoints)->toHaveCount(1);
})->with([
    'schema that contains itself' => [['Category' => ['type' => 'object', 'properties' => [
        'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Category']],
    ]]]],
    'two schemas that contain each other' => [[
        'Customer' => ['properties' => ['orders' => ['items' => ['$ref' => '#/components/schemas/Order']]]],
        'Order' => ['properties' => ['customer' => ['$ref' => '#/components/schemas/Customer']]],
    ]],
    'recursion through an alias' => [[
        'Node' => ['properties' => ['parent' => ['$ref' => '#/components/schemas/NodeAlias']]],
        'NodeAlias' => ['$ref' => '#/components/schemas/Node'],
    ]],
]);

it('accepts a recursive YAML schema', function () {
    $yaml = <<<'YAML'
openapi: 3.0.3
info: {title: Catalog, version: '1'}
paths:
  /categories:
    get:
      responses:
        '200': {description: OK}
components:
  schemas:
    Category:
      properties:
        parent:
          $ref: '#/components/schemas/Category'
YAML;

    expect((new OpenApiParser)->parse($yaml, 'yaml')->endpoints)->toHaveCount(1);
});

it('does not count hops between references as nesting', function () {
    // 100 schemas, each containing the next and the last containing the
    // first: shallow as a document, deep only if references are followed.
    $schemas = [];
    for ($index = 0; $index < 100; $index++) {
        $schemas['Schema'.$index] = ['properties' => [
            'next' => ['$ref' => '#/components/schemas/Schema'.(($index + 1) % 100)],
        ]];
    }

    $document = (new OpenApiParser)->parse(openApiJson(['components' => ['schemas' => $schemas]]), 'json');

    expect($document->endpoints)->toHaveCount(1);
});

it('rejects references that never reach a definition', function (array $overrides, string $pointer) {
    try {
        (new OpenApiParser)->parse(openApiJson($overrides), 'json');
        test()->fail('Expected a parser error.');
    } catch (OpenApiParseException $exception) {
        expect($exception->reason)->toBe('ref_cycle')
            ->and($exception->pointer)->toBe($pointer);
    }
})->with([
    'two schemas' => [['components' => ['schemas' => [
        'Order' => ['$ref' => '#/components/schemas/Purchase'],
        'Purchase' => ['$ref' => '#/components/schemas/Order'],
    ]]], '/components/schemas/Order/$ref'],
    'a schema with siblings' => [['components' => ['schemas' => [
        'Order' => ['$ref' => '#/components/schemas/Order', 'type' => 'object'],
    ]]], '/components/schemas/Order/$ref'],
    'two path items' => [['paths' => [
        '/orders' => ['$ref' => '#/paths/~1purchases'],
        '/purchases' => ['$ref' => '#/paths/~1orders'],
    ]], '/paths/~1orders/$ref'],
]);

it('reports the reference that is missing or external, not the one that leads to it', function (string $reference, string $reason) {
    try {
        (new OpenApiParser)->parse(openApiJson(['components' => ['schemas' => [
            'Alias' => ['$ref' => '#/components/schemas/Order'],
            'Order' => ['$ref' => $reference],
        ]]]), 'json');
        test()->fail('Expected a parser error.');
    } catch (OpenApiParseException $exception) {
        expect($exception->reason)->toBe($reason)
            ->and($exception->pointer)->toBe('/components/schemas/Order/$ref');
    }
})->with([
    'missing' => ['#/components/schemas/Missing', 'malformed'],
    'external' => ['https://example.com/order.json', 'external_ref'],
]);

it('normalizes operations from a path item behind several references', function () {
    $document = (new OpenApiParser)->parse(openApiJson([
        'paths' => ['/orders' => ['$ref' => '#/components/pathItems/alias']],
        'components' => ['pathItems' => [
            'alias' => ['$ref' => '#/components/pathItems/orders'],
            // The callback leads back to the path: recursive, but defined.
            'orders' => ['post' => [
                'responses' => ['201' => ['description' => 'Created']],
                'callbacks' => ['created' => ['{$request.body#/url}' => ['$ref' => '#/paths/~1orders']]],
            ]],
        ]],
    ]), 'json');

    expect($document->endpoints)->toBe([[
        'path' => '/orders',
        'method' => 'POST',
        'operation_id' => null,
        'summary' => null,
    ]]);
});

it('follows a long chain of references once, within the 5 second budget', function () {
    // 1,000 paths at the head of a 3,000-link chain: 3 million hops if each
    // path followed it again (tens of seconds), 4,000 otherwise.
    $pathItems = ['link3000' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]]];
    for ($index = 0; $index < 3000; $index++) {
        $pathItems['link'.$index] = ['$ref' => '#/components/pathItems/link'.($index + 1)];
    }
    $paths = [];
    for ($index = 0; $index < 1000; $index++) {
        $paths['/orders/'.$index] = ['$ref' => '#/components/pathItems/link0'];
    }
    $body = openApiJson(['paths' => $paths, 'components' => ['pathItems' => $pathItems]]);

    $startedAt = microtime(true);
    $document = (new OpenApiParser)->parse($body, 'json');

    expect($document->endpoints)->toHaveCount(1000)
        ->and(microtime(true) - $startedAt)->toBeLessThan(5.0);
});

it('walks a document with a huge key within the 5 second budget', function () {
    // 333,000 lists under a 1 MB key: copying the key into a pointer per list
    // takes tens of seconds (FIND-041).
    $body = openApiJson(['x-'.str_repeat('a', 1_000_000) => array_fill(0, 333_000, [])]);

    $startedAt = microtime(true);
    $document = (new OpenApiParser)->parse($body, 'json');

    expect($document->endpoints)->toHaveCount(1)
        ->and(microtime(true) - $startedAt)->toBeLessThan(5.0);
});

it('reports the escaped pointer of a nested error', function (mixed $node, string $reason, string $pointer) {
    try {
        (new OpenApiParser)->parse(openApiJson(['x-a/b~c' => ['ok', ['d' => $node]]]), 'json');
        $this->fail('The document should be rejected.');
    } catch (OpenApiParseException $exception) {
        expect($exception->reason)->toBe($reason)
            ->and($exception->pointer)->toBe($pointer);
    }
})->with([
    'external reference' => [['$ref' => 'https://example.com/a.json'], 'external_ref', '/x-a~1b~0c/1/d/$ref'],
    'missing reference' => [['$ref' => '#/missing'], 'malformed', '/x-a~1b~0c/1/d/$ref'],
    'invalid escape in a reference' => [['$ref' => '#/x-a~2'], 'malformed', '/x-a~1b~0c/1/d/$ref'],
    'reference to itself' => [['$ref' => '#/x-a~1b~0c/1/d'], 'ref_cycle', '/x-a~1b~0c/1/d/$ref'],
]);

// PostgreSQL stores no null character: the driver would cut the value there,
// and jsonb would refuse it in the audit entry (FIND-043).
it('rejects a null character in the text it stores', function (string $body, string $format, string $pointer) {
    try {
        (new OpenApiParser)->parse($body, $format);
        $this->fail('The document should be rejected.');
    } catch (OpenApiParseException $exception) {
        expect($exception->reason)->toBe('malformed')
            ->and($exception->pointer)->toBe($pointer)
            ->and($exception->getMessage())->toContain('null character');
    }
})->with([
    'path' => [openApiJson(['paths' => ["/a\0b" => ['get' => ['responses' => ['200' => []]]]]]), 'json', '/paths/~1a\u0000b'],
    'title' => [openApiJson(['info' => ['title' => "\0Orders", 'version' => '1']]), 'json', '/info/title'],
    'info version' => [openApiJson(['info' => ['title' => 'Orders', 'version' => "1\0"]]), 'json', '/info/version'],
    'operationId' => [openApiJson(['paths' => ['/a' => ['get' => ['operationId' => "a\0b", 'responses' => ['200' => []]]]]]), 'json', '/paths/~1a/get/operationId'],
    'summary' => [openApiJson(['paths' => ['/a' => ['get' => ['summary' => "a\0b", 'responses' => ['200' => []]]]]]), 'json', '/paths/~1a/get/summary'],
    'escaped in YAML' => ["openapi: 3.1.0\ninfo: {title: \"a\\0b\", version: '1'}\npaths: {}\n", 'yaml', '/info/title'],
    'raw byte in YAML' => ["openapi: 3.1.0\ninfo: {title: Orders, version: '1'}\npaths: {}\n# \0\n", 'yaml', ''],
    'raw byte in JSON' => [openApiJson()."\0", 'json', ''],
]);

it('accepts a null character in text it does not store', function () {
    $document = (new OpenApiParser)->parse(openApiJson(['components' => ['schemas' => ['Char' => ['default' => "\0"]]]]), 'json');

    expect($document->endpoints)->toHaveCount(1);
});

it('limits a path to 2,000 bytes', function (string $path, bool $isAccepted) {
    $parse = fn () => (new OpenApiParser)->parse(openApiJson(['paths' => [$path => ['get' => ['responses' => ['200' => []]]]]]), 'json');

    $isAccepted
        ? expect($parse()->endpoints[0]['path'])->toBe($path)
        : expect($parse)->toThrow(OpenApiParseException::class, 'A path exceeds 2,000 bytes.');
})->with([
    'at the limit' => ['/'.str_repeat('a', 1999), true],
    'above the limit' => ['/'.str_repeat('a', 2000), false],
    'above the limit in bytes, not characters' => ['/'.str_repeat('é', 1000), false],
]);

it('does not reuse the references of a previous document', function () {
    $parser = new OpenApiParser;
    $reference = ['Alias' => ['$ref' => '#/components/schemas/Order']];
    $parser->parse(openApiJson(['components' => ['schemas' => [...$reference, 'Order' => ['type' => 'object']]]]), 'json');

    expect(fn () => $parser->parse(openApiJson(['components' => ['schemas' => $reference]]), 'json'))
        ->toThrow(OpenApiParseException::class, 'The local reference does not exist.');
});

it('limits the number of operations', function () {
    $paths = [];
    for ($index = 0; $index < 2001; $index++) {
        $paths['/orders/'.$index] = ['get' => ['responses' => ['200' => ['description' => 'OK']]]];
    }

    expect(fn () => (new OpenApiParser)->parse(openApiJson(['paths' => $paths]), 'json'))
        ->toThrow(OpenApiParseException::class, 'The document exceeds 2,000 operations.');
});

it('limits YAML nesting and the number of references', function () {
    $nested = ['value' => 'end'];
    for ($depth = 0; $depth < 65; $depth++) {
        $nested = ['child' => $nested];
    }
    $parser = new OpenApiParser;

    expect(fn () => $parser->parse(Yaml::dump([
        'openapi' => '3.1.0',
        'info' => ['title' => 'Orders', 'version' => '1'],
        'paths' => [],
        'x-nested' => $nested,
    ], 80), 'yaml'))->toThrow(OpenApiParseException::class, 'The document exceeds the nesting limit.');

    $references = [];
    for ($index = 0; $index < 10001; $index++) {
        $references[] = ['$ref' => '#/components/schemas/Order'];
    }

    expect(fn () => $parser->parse(openApiJson([
        'components' => ['schemas' => ['Order' => ['type' => 'object']]],
        'x-references' => $references,
    ]), 'json'))->toThrow(OpenApiParseException::class, 'The document exceeds 10,000 references.');
});
