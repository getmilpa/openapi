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

use Milpa\Command\Effect\Authority;
use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Effect\Externality;
use Milpa\Command\Effect\Mutation;
use Milpa\Command\Effect\Reversibility;
use Milpa\Command\Effect\Subject;
use Milpa\Command\Operation;
use Milpa\Http\HttpMethod;
use Milpa\Http\Routing\Route;
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSynthesizer;
use PHPUnit\Framework\TestCase;

final class OpenApiSynthesizerTest extends TestCase
{
    public function testSynthesizesOpenApi31FromExposedOperationsAndRoutes(): void
    {
        $readOp = new Operation(
            name: 'records:list_all',
            description: 'List records by status.',
            handler: static fn (): array => ['ok' => true],
            inputSchema: [
                'type' => 'object',
                'required' => ['status'],
                'properties' => [
                    'status' => ['type' => 'string'],
                    'limit' => ['type' => 'integer'],
                ],
            ],
            mutating: false,
            scopes: ['records:read'],
            outputSchema: [
                'type' => 'object',
                'required' => ['ok', 'count'],
                'properties' => [
                    'ok' => ['type' => 'boolean'],
                    'count' => ['type' => 'integer'],
                ],
            ],
            effects: EffectProfile::readOnly(),
        );

        $writeOp = new Operation(
            name: 'records:update',
            description: 'Update a single record.',
            handler: static fn (): array => ['ok' => true],
            inputSchema: [
                'type' => 'object',
                'required' => ['id', 'label'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'label' => ['type' => 'string'],
                    'active' => ['type' => 'boolean'],
                ],
            ],
            mutating: true,
            outputSchema: [
                'type' => 'object',
                'required' => ['ok', 'id'],
                'properties' => [
                    'ok' => ['type' => 'boolean'],
                    'id' => ['type' => 'integer'],
                ],
            ],
            path: '/api/records/{id}',
            permission: 'records.item:write',
            effects: new EffectProfile(
                mutation: Mutation::Persistent,
                externality: Externality::None,
                reversibility: Reversibility::Compensatable,
                authority: Authority::WriteAsUser,
                subject: Subject::Data,
            ),
        );

        // CLI-only operation must NEVER appear even if handed to synthesize().
        $cliOnlyOp = new Operation(
            name: 'internal:maintenance',
            description: 'CLI-only maintenance task.',
            handler: static fn (): array => ['ok' => true],
            mutating: false,
            surfaces: ['cli'],
        );

        $customRoutes = [
            new Route('/health/{probe}', HttpMethod::GET, 'health.probe'),
            // Duplicate path/method colliding with an exposed Operation is skipped cleanly.
            new Route('/records/list-all', HttpMethod::GET, 'duplicate.ignored'),
        ];

        $info = new OpenApiInfo(
            title: 'Sample API',
            version: '1.2.0',
            description: 'Governed API contract.',
            servers: [['url' => 'https://api.example.test', 'description' => 'Primary']],
        );

        $doc = (new OpenApiSynthesizer($info))->synthesize([$readOp, $writeOp, $cliOnlyOp], $customRoutes);
        $array = $doc->toArray();

        self::assertSame('3.1.0', $array['openapi']);
        self::assertSame('Sample API', $array['info']['title']);
        self::assertSame('1.2.0', $array['info']['version']);
        self::assertSame('Governed API contract.', $array['info']['description']);
        self::assertCount(1, $array['servers']);
        self::assertArrayHasKey('bearerAuth', $array['components']['securitySchemes']);

        // CLI-only operation MUST be absent (0278).
        self::assertFalse($doc->hasOperation('/internal/maintenance', 'get'));

        // Read operation: GET + derived path + query params + scopes + 200/401/403/409/422.
        self::assertTrue($doc->hasOperation('/records/list-all', 'get'));
        $listSpec = $doc->operationAt('/records/list-all', 'get');
        self::assertNotNull($listSpec);
        self::assertSame('records:list_all', $listSpec['operationId']);
        self::assertFalse($listSpec['x-milpa-mutating']);
        self::assertSame('none', $listSpec['x-milpa-effects']['mutation']);
        self::assertSame([['bearerAuth' => ['records:read']]], $listSpec['security']);
        self::assertCount(2, $listSpec['parameters']);
        self::assertSame('query', $listSpec['parameters'][0]['in']);
        self::assertArrayHasKey('200', $listSpec['responses']);
        self::assertArrayHasKey('401', $listSpec['responses']);
        self::assertArrayHasKey('409', $listSpec['responses']);
        self::assertArrayHasKey('422', $listSpec['responses']);

        // Mutating operation: POST + explicit path + path param + JSON requestBody + permission + 201.
        $updateSpec = $doc->operationAt('/api/records/{id}', 'post');
        self::assertNotNull($updateSpec);
        self::assertSame([['bearerAuth' => ['records.item:write']]], $updateSpec['security']);
        self::assertCount(1, $updateSpec['parameters']);
        self::assertSame('id', $updateSpec['parameters'][0]['name']);
        self::assertSame('path', $updateSpec['parameters'][0]['in']);
        self::assertSame(['label'], $updateSpec['requestBody']['content']['application/json']['schema']['required']);
        self::assertArrayHasKey('201', $updateSpec['responses']);

        // Explicit custom route with path parameter.
        $healthSpec = $doc->operationAt('/health/{probe}', 'get');
        self::assertNotNull($healthSpec);
        self::assertSame('health.probe', $healthSpec['operationId']);
        self::assertSame('probe', $healthSpec['parameters'][0]['name']);

        // Deterministic JSON serialization (pretty and compact).
        self::assertStringContainsString('"/api/records/{id}"', $doc->toJson(true));
        self::assertStringNotContainsString("\n", $doc->toJson(false));
    }

    public function testExplicitMethodsShareAPathWithoutOverwritingOperations(): void
    {
        if (!property_exists(Operation::class, 'httpMethod')) {
            self::markTestSkipped('Explicit HTTP methods require milpa/command 0.32 or later.');
        }

        $record = static fn (string $name, mixed ...$options): Operation => new Operation(
            $name,
            'Access records.',
            static fn (): array => ['ok' => true],
            ...$options,
        );
        $path = '/records/{id}';
        $operations = [];
        $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
        foreach ($methods as $method) {
            $operations[] = $record(
                name: 'records:' . strtolower($method),
                inputSchema: [
                    'type' => 'object',
                    'required' => ['id', 'label'],
                    'properties' => ['id' => ['type' => 'integer'], 'label' => ['type' => 'string']],
                ],
                mutating: $method !== 'GET',
                path: $path,
                httpMethod: $method,
            );
        }
        $operations[] = $record(
            name: 'records:search',
            mutating: false,
            httpMethod: 'POST',
        );

        $doc = (new OpenApiSynthesizer(new OpenApiInfo('Records')))->synthesize(
            $operations,
            [new Route($path, HttpMethod::PATCH, 'duplicate.ignored')],
        );
        foreach ($methods as $method) {
            $spec = $doc->operationAt($path, strtolower($method));
            self::assertNotNull($spec, $method);
            self::assertSame('records:' . strtolower($method), $spec['operationId']);
            self::assertArrayHasKey($method === 'POST' ? '201' : '200', $spec['responses']);
            self::assertArrayNotHasKey($method === 'POST' ? '200' : '201', $spec['responses']);
            self::assertSame('id', $spec['parameters'][0]['name']);
            if ($method === 'GET') {
                self::assertSame('query', $spec['parameters'][1]['in']);
                self::assertArrayNotHasKey('requestBody', $spec);
            } else {
                self::assertCount(1, $spec['parameters']);
                self::assertSame(['label'], $spec['requestBody']['content']['application/json']['schema']['required']);
            }
        }

        $search = $doc->operationAt('/records/search', 'post');
        self::assertNotNull($search);
        self::assertArrayHasKey('200', $search['responses']);
        self::assertFalse($doc->hasOperation('/records/search', 'get'));
    }

    public function testOmitsSecuritySchemesWhenNoExposedOperationRequiresAuth(): void
    {
        $publicOp = new Operation(
            name: 'status:ping',
            description: 'Public liveness check.',
            handler: static fn (): array => ['ok' => true],
            mutating: false,
            effects: EffectProfile::readOnly(),
        );

        $doc = (new OpenApiSynthesizer(new OpenApiInfo('Public API')))->synthesize([$publicOp]);
        self::assertArrayNotHasKey('components', $doc->toArray());
        self::assertArrayNotHasKey('servers', $doc->toArray());
    }

    public function testOpenApiInfoAndPathDerivationFailClosedOnInvalidInputs(): void
    {
        try {
            new OpenApiInfo('   ');
            self::fail('Blank title must throw.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('title', $e->getMessage());
        }

        try {
            new OpenApiInfo('Valid', '  ');
            self::fail('Blank version must throw.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('version', $e->getMessage());
        }

        $badOp = new Operation(
            name: 'bad::segment',
            description: 'Produces empty derived path segment.',
            handler: static fn (): array => ['ok' => true],
        );

        $this->expectException(\InvalidArgumentException::class);
        OpenApiSynthesizer::derivePath($badOp);
    }
}
