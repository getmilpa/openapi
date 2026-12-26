<?php

/**
 * This file is part of milpa/openapi — OpenAPI 3.1 synthesis and drift detection for Milpa apps.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/openapi
 */

declare(strict_types=1);

namespace Milpa\OpenApi\Tests;

use Milpa\Command\Operation;
use Milpa\OpenApi\DriftChecker;
use Milpa\OpenApi\Http\OpenApiController;
use Milpa\OpenApi\OpenApiDocument;
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSourceInterface;
use Milpa\OpenApi\OpenApiSynthesizer;
use Milpa\OpenApi\Operations\OpenApiOperations;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * PHP has one empty array and JSON has two empty containers. OpenAPI 3.1 requires an object wherever
 * a map or a schema goes, so an empty one encoded as `[]` makes the whole document invalid.
 */
final class OpenApiDocumentJsonTest extends TestCase
{
    public function testAHouseThatExposesNothingStillPublishesAValidPathsObject(): void
    {
        $source = $this->source();
        $served = (string) (new OpenApiController($source, new Psr17Factory()))->show(new ServerRequest('GET', '/openapi.json'))->getBody();
        self::assertSame('{"openapi":"3.1.0","info":{"title":"House","version":"1.0.0"},"paths":{}}', $served);

        $exported = $this->export($source);
        self::assertSame($served, $exported['json']);
        self::assertSame($served, json_encode($exported['document'], \JSON_THROW_ON_ERROR));
        self::assertSame(0, $exported['pathCount']);
        self::assertSame(0, $exported['operationCount']);
    }

    public function testServedAndExportedDocumentsAgreeOnEveryEmptySchema(): void
    {
        $source = $this->source(
            new Operation(
                'things:find',
                'Find things',
                static fn (): array => [],
                inputSchema: ['type' => 'object', 'properties' => ['anything' => [], 'filter' => ['type' => 'object', 'properties' => []]]],
                outputSchema: ['type' => 'object', 'properties' => []],
            ),
            new Operation(
                'things:make',
                'Make a thing',
                static fn (): array => [],
                inputSchema: ['type' => 'object', 'properties' => ['body' => []]],
                mutating: true,
                outputSchema: [],
            ),
        );
        $served = (string) (new OpenApiController($source, new Psr17Factory()))->show(new ServerRequest('GET', '/openapi.json'))->getBody();
        $exported = $this->export($source);
        self::assertSame($served, $exported['json']);
        self::assertSame($served, json_encode($exported['document'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));

        $paths = json_decode($served, false, 512, \JSON_THROW_ON_ERROR)->paths;
        $find = $paths->{'/things/find'}->get;
        self::assertEquals(new \stdClass(), $find->parameters[0]->schema);
        self::assertEquals(new \stdClass(), $find->parameters[1]->schema->properties);
        self::assertEquals(new \stdClass(), $find->responses->{'200'}->content->{'application/json'}->schema->properties);
        $make = $paths->{'/things/make'}->post;
        self::assertEquals(new \stdClass(), $make->requestBody->content->{'application/json'}->schema->properties->body);
        self::assertEquals(new \stdClass(), $make->responses->{'201'}->content->{'application/json'}->schema);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function schemas(): iterable
    {
        foreach (['items', 'additionalProperties', 'not', 'if', 'then', 'else', 'contains', 'propertyNames', 'unevaluatedItems', 'unevaluatedProperties', 'contentSchema'] as $keyword) {
            yield $keyword => [[$keyword => []], '{"' . $keyword . '":{}}'];
        }
        foreach (['allOf', 'anyOf', 'oneOf', 'prefixItems'] as $keyword) {
            yield $keyword => [[$keyword => [[], ['type' => 'string']]], '{"' . $keyword . '":[{},{"type":"string"}]}'];
        }
        foreach (['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas'] as $keyword) {
            yield $keyword => [[$keyword => ['name' => []]], '{"' . $keyword . '":{"name":{}}}'];
            yield 'empty ' . $keyword => [[$keyword => []], '{"' . $keyword . '":{}}'];
        }
        yield 'dependentRequired' => [['dependentRequired' => []], '{"dependentRequired":{}}'];
        yield 'nested' => [['items' => ['properties' => ['a' => ['items' => []]]]], '{"items":{"properties":{"a":{"items":{}}}}}'];
        yield 'numeric property names' => [['properties' => [['type' => 'string'], []]], '{"properties":{"0":{"type":"string"},"1":{}}}'];
        yield 'a property named like a keyword' => [['properties' => ['required' => [], 'enum' => ['items' => []]]], '{"properties":{"required":{},"enum":{"items":{}}}}'];

        // Controls: these are lists or free values, so an empty array is already right.
        yield 'lists stay lists' => [['type' => 'object', 'required' => [], 'enum' => [[]], 'examples' => []], '{"type":"object","required":[],"enum":[[]],"examples":[]}'];
        yield 'values stay as declared' => [['default' => [], 'const' => []], '{"default":[],"const":[]}'];
        yield 'booleans and objects stay as declared' => [['items' => true, 'properties' => new \stdClass()], '{"items":true,"properties":{}}'];
        yield 'a list is not a schema and stays visible' => [['items' => [['type' => 'string']]], '{"items":[{"type":"string"}]}'];
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('schemas')]
    public function testEveryPositionThatHoldsASchemaOrAMapEncodesAsAnObject(array $schema, string $expected): void
    {
        $document = $this->documentWith($schema);
        self::assertStringContainsString('"schema":' . $expected . '}', $document->toJson(false));
        self::assertSame($document->toJson(false), json_encode($document, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    public function testTheArrayFormKeepsPlainArraysAndNoDriftAppearsAfterARoundTrip(): void
    {
        $operations = [new Operation(
            'things:find',
            'Find things',
            static fn (): array => [],
            inputSchema: ['type' => 'object', 'properties' => ['anything' => []]],
            outputSchema: ['type' => 'object', 'properties' => []],
        )];
        $document = (new OpenApiSynthesizer(new OpenApiInfo('House')))->synthesize($operations);
        self::assertSame([], $document->toArray()['paths']['/things/find']['get']['parameters'][0]['schema']);

        $baseline = json_decode($document->toJson(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($document->toArray(), $baseline);
        self::assertTrue((new DriftChecker())->check($baseline, $operations)->ok());
        self::assertTrue((new DriftChecker())->check($document, $operations)->ok());
    }

    public function testADocumentWithoutPathsIsEncodedAsGiven(): void
    {
        self::assertSame('{"openapi":"3.1.0"}', (new OpenApiDocument(['openapi' => '3.1.0']))->toJson(false));
    }

    /** @param array<string, mixed> $schema */
    private function documentWith(array $schema): OpenApiDocument
    {
        return new OpenApiDocument(['openapi' => '3.1.0', 'paths' => ['/x' => ['get' => ['parameters' => [['name' => 'x', 'schema' => $schema]]]]]]);
    }

    /** @return array<string, mixed> */
    private function export(OpenApiSourceInterface $source): array
    {
        $container = new class ($source) implements ContainerInterface {
            public function __construct(private readonly OpenApiSourceInterface $source)
            {
            }

            public function get(string $id): OpenApiSourceInterface
            {
                return $this->source;
            }

            public function has(string $id): bool
            {
                return $id === OpenApiSourceInterface::class;
            }
        };

        $handler = (new OpenApiOperations($container))->operations()[0]->handler;
        self::assertIsCallable($handler);
        /** @var array<string, mixed> $result */
        $result = $handler(['pretty' => false]);

        return $result;
    }

    private function source(Operation ...$operations): OpenApiSourceInterface
    {
        return new class (array_values($operations)) implements OpenApiSourceInterface {
            /** @param list<Operation> $operations */
            public function __construct(private readonly array $operations)
            {
            }

            public function info(): OpenApiInfo
            {
                return new OpenApiInfo('House');
            }

            public function operations(): array
            {
                return $this->operations;
            }

            public function routes(): array
            {
                return [];
            }
        };
    }
}
