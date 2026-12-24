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
use Milpa\OpenApi\DriftChecker;
use Milpa\OpenApi\Http\OpenApiController;
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSourceInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenApiControllerTest extends TestCase
{
    public function testShowServesSynthesizedOpenApi31JsonMatchingLiveSurface(): void
    {
        $source = $this->sampleSource();
        $controller = new OpenApiController($source, new Psr17Factory());

        $response = $controller->show(new ServerRequest('GET', '/openapi.json'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('3.1.0', $decoded['openapi'] ?? null);
        self::assertSame('Demo API', $decoded['info']['title'] ?? null);
        self::assertSame('1.0.0', $decoded['info']['version'] ?? null);
        self::assertArrayHasKey('/api/items', $decoded['paths'] ?? []);
        self::assertArrayHasKey('/health', $decoded['paths'] ?? []);

        $report = (new DriftChecker())->check($decoded, $source->operations(), $source->routes());
        self::assertTrue($report->ok(), json_encode($report->toArray()) ?: '');
    }

    public function testShowRefusesNonGetMethodsFailClosed(): void
    {
        $controller = new OpenApiController($this->sampleSource(), new Psr17Factory());

        $response = $controller->show(new ServerRequest('POST', '/openapi.json'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public function testRouteBuildsLiteralGetRouteAndNormalizesTrailingSlash(): void
    {
        $defaultRoute = OpenApiController::route();
        self::assertSame('/openapi.json', $defaultRoute->path);
        self::assertSame([HttpMethod::GET], $defaultRoute->methods);
        self::assertSame('openapi.spec', $defaultRoute->name);
        self::assertNotNull($defaultRoute->handler);
        self::assertSame(OpenApiController::class, $defaultRoute->handler->controller);
        self::assertSame('show', $defaultRoute->handler->method);

        $customRoute = OpenApiController::route('/docs/openapi.json/', 'custom.openapi');
        self::assertSame('/docs/openapi.json', $customRoute->path);
        self::assertSame('custom.openapi', $customRoute->name);
    }

    /** @return iterable<string, array{0: string}> */
    public static function invalidPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'missing leading slash' => ['openapi.json'];
        yield 'root path' => ['/'];
        yield 'route parameter' => ['/openapi/{version}'];
        yield 'query string' => ['/openapi.json?pretty=1'];
        yield 'fragment' => ['/openapi.json#top'];
        yield 'double slash' => ['/api//openapi.json'];
        yield 'whitespace' => ['/open api.json'];
    }

    #[DataProvider('invalidPaths')]
    public function testNormalizePathRefusesInvalidPaths(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OpenApiController::normalizePath($path);
    }

    private function sampleSource(): OpenApiSourceInterface
    {
        return new class () implements OpenApiSourceInterface {
            public function info(): OpenApiInfo
            {
                return new OpenApiInfo('Demo API', '1.0.0');
            }

            public function operations(): array
            {
                return [
                    new Operation(
                        name: 'items:create',
                        description: 'Create an item.',
                        handler: static fn (): array => ['ok' => true],
                        mutating: true,
                        path: '/api/items',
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
    }
}
