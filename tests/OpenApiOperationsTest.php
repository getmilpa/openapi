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
use Milpa\Http\HttpMethod;
use Milpa\Http\Routing\Route;
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSourceInterface;
use Milpa\OpenApi\Operations\OpenApiOperations;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class OpenApiOperationsTest extends TestCase
{
    public function testProviderDeclaresReadOnlyCliTuiMcpOperationsWithoutRequiringSourceAtConstruction(): void
    {
        $provider = new OpenApiOperations();
        $ops = $provider->operations();

        self::assertCount(2, $ops);
        self::assertSame('openapi:export', $ops[0]->name);
        self::assertFalse($ops[0]->mutating);
        self::assertSame(['cli', 'tui', 'mcp'], $ops[0]->surfaces);

        self::assertSame('openapi:check', $ops[1]->name);
        self::assertFalse($ops[1]->mutating);
        self::assertSame(['cli', 'tui', 'mcp'], $ops[1]->surfaces);

        $exportWithoutContainer = $this->invoke($ops[0], []);
        self::assertFalse($exportWithoutContainer['ok']);
        self::assertStringContainsString(OpenApiSourceInterface::class, (string) $exportWithoutContainer['error']);

        $checkWithoutContainer = $this->invoke($ops[1], ['baseline' => 'docs/openapi.json']);
        self::assertFalse($checkWithoutContainer['ok']);
        self::assertStringContainsString(OpenApiSourceInterface::class, (string) $checkWithoutContainer['error']);
    }

    public function testInvalidContainerEntryFailsClosedWithActionableError(): void
    {
        $container = $this->makeContainer([
            OpenApiSourceInterface::class => new \stdClass(),
        ]);

        $ops = (new OpenApiOperations($container))->operations();
        $result = $this->invoke($ops[0], []);

        self::assertFalse($result['ok']);
        self::assertStringContainsString('must implement OpenApiSourceInterface', (string) $result['error']);
    }

    public function testExportAndCheckPassOnMatchingBaselineAndDetectDrift(): void
    {
        $source = new class () implements OpenApiSourceInterface {
            public function info(): OpenApiInfo
            {
                return new OpenApiInfo('Demo API', '1.2.3');
            }

            public function operations(): array
            {
                return [
                    new Operation(
                        name: 'orders:list',
                        description: 'List orders.',
                        handler: static fn (): array => ['orders' => []],
                        path: '/api/orders',
                        httpMethod: 'GET',
                    ),
                    new Operation(
                        name: 'orders:create',
                        description: 'Create an order.',
                        handler: static fn (): array => ['ok' => true],
                        mutating: true,
                        path: '/api/orders',
                        httpMethod: 'POST',
                    ),
                ];
            }

            public function routes(): array
            {
                return [
                    new Route('/health', HttpMethod::GET, 'health.check'),
                ];
            }
        };

        $container = $this->makeContainer([
            OpenApiSourceInterface::class => $source,
        ]);

        $ops = (new OpenApiOperations($container))->operations();
        $exportOp = $ops[0];
        $checkOp = $ops[1];

        $exported = $this->invoke($exportOp, ['pretty' => false]);
        self::assertTrue($exported['ok']);
        self::assertSame('3.1.0', $exported['openapi']);
        self::assertSame(2, $exported['pathCount']);
        self::assertSame(3, $exported['operationCount']);
        self::assertIsArray($exported['document']);
        self::assertIsString($exported['json']);
        self::assertStringNotContainsString("\n", $exported['json']);

        $prettyExport = $this->invoke($exportOp, []);
        self::assertTrue($prettyExport['ok']);
        self::assertStringContainsString("\n", (string) $prettyExport['json']);

        $tmpDir = sys_get_temp_dir() . '/milpa-openapi-ops-' . bin2hex(random_bytes(5));
        mkdir($tmpDir, 0o775, true);
        $baselineFile = $tmpDir . '/openapi.json';

        try {
            file_put_contents($baselineFile, (string) $prettyExport['json']);

            $clean = $this->invoke($checkOp, ['baseline' => $baselineFile]);
            self::assertTrue($clean['ok']);
            self::assertFalse($clean['drift']);
            self::assertSame($baselineFile, $clean['baseline']);
            self::assertSame([], $clean['findings']);

            // Introduce drift by removing POST /api/orders from the baseline file.
            /** @var array<string, mixed> $driftedSpec */
            $driftedSpec = $exported['document'];
            /** @var array<string, array<string, mixed>> $paths */
            $paths = $driftedSpec['paths'];
            unset($paths['/api/orders']['post']);
            $driftedSpec['paths'] = $paths;
            file_put_contents($baselineFile, json_encode($driftedSpec, \JSON_THROW_ON_ERROR));

            $drifted = $this->invoke($checkOp, ['baseline' => $baselineFile]);
            self::assertFalse($drifted['ok']);
            self::assertTrue($drifted['drift']);
            self::assertIsArray($drifted['findings']);
            self::assertNotEmpty($drifted['findings']);
            /** @var list<array<string, mixed>> $findings */
            $findings = $drifted['findings'];
            self::assertSame('missing_endpoint', $findings[0]['code']);

            // Guard rails: empty path, missing file, invalid JSON, and JSON array.
            self::assertFalse($this->invoke($checkOp, ['baseline' => '   '])['ok']);
            self::assertFalse($this->invoke($checkOp, ['baseline' => $tmpDir . '/missing.json'])['ok']);

            $brokenFile = $tmpDir . '/broken.json';
            file_put_contents($brokenFile, '{not-json');
            $broken = $this->invoke($checkOp, ['baseline' => $brokenFile]);
            self::assertFalse($broken['ok']);
            self::assertStringContainsString('not valid JSON', (string) $broken['error']);

            $listFile = $tmpDir . '/list.json';
            file_put_contents($listFile, '["not","an","object"]');
            $listResult = $this->invoke($checkOp, ['baseline' => $listFile]);
            self::assertFalse($listResult['ok']);
            self::assertStringContainsString('JSON object', (string) $listResult['error']);
        } finally {
            @unlink($baselineFile);
            @unlink($tmpDir . '/broken.json');
            @unlink($tmpDir . '/list.json');
            @rmdir($tmpDir);
        }
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function invoke(Operation $operation, array $input): array
    {
        $handler = $operation->handler;
        self::assertIsCallable($handler);
        $result = $handler($input);
        self::assertIsArray($result);

        /** @var array<string, mixed> $result */
        return $result;
    }

    /**
     * @param array<string, mixed> $entries
     */
    private function makeContainer(array $entries): ContainerInterface
    {
        return new class ($entries) implements ContainerInterface {
            /**
             * @param array<string, mixed> $entries
             */
            public function __construct(private readonly array $entries)
            {
            }

            public function get(string $id): mixed
            {
                return $this->entries[$id] ?? throw new \RuntimeException('Missing service ' . $id);
            }

            public function has(string $id): bool
            {
                return \array_key_exists($id, $this->entries);
            }
        };
    }
}
