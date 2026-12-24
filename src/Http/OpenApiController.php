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

namespace Milpa\OpenApi\Http;

use Milpa\Http\HttpMethod;
use Milpa\Http\JsonResponse;
use Milpa\Http\Routing\HandlerReference;
use Milpa\Http\Routing\Route;
use Milpa\OpenApi\OpenApiSourceInterface;
use Milpa\OpenApi\OpenApiSynthesizer;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Opt-in HTTP controller that serves the live OpenAPI 3.1 specification synthesized from
 * the house's {@see OpenApiSourceInterface}.
 *
 * Never auto-publishes unexposed operations: the document contains strictly what
 * {@see OpenApiSourceInterface::operations()} and {@see OpenApiSourceInterface::routes()} expose.
 */
final readonly class OpenApiController
{
    /** Default literal GET path when mounted via `config/http.php` or `http:openapi`. */
    public const DEFAULT_PATH = '/openapi.json';

    /** Canonical route name when mounted by `OperationsHttpPlugin` or {@see self::route()}. */
    public const ROUTE_NAME = 'openapi.spec';

    public function __construct(
        private OpenApiSourceInterface $source,
        private ResponseFactoryInterface $responses,
    ) {
    }

    /**
     * Serve the synthesized OpenAPI 3.1 specification as `application/json` on `GET`, refusing
     * all other HTTP methods fail-closed with `405 Method Not Allowed`.
     */
    public function show(ServerRequestInterface $request): ResponseInterface
    {
        if (strtoupper($request->getMethod()) !== 'GET') {
            return $this->responses->createResponse(405)->withHeader('Allow', 'GET');
        }

        $document = (new OpenApiSynthesizer($this->source->info()))->synthesize(
            $this->source->operations(),
            $this->source->routes(),
        );

        return JsonResponse::of(
            $this->responses,
            $document->toArray(),
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    /**
     * Validate and normalize a literal GET path for mounting the OpenAPI endpoint.
     *
     * @throws \InvalidArgumentException when the path is not a literal GET route starting with `/`
     */
    public static function normalizePath(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '' || !str_starts_with($trimmed, '/')) {
            throw new \InvalidArgumentException('OpenAPI HTTP path must start with "/": e.g. /openapi.json.');
        }
        if (str_contains($trimmed, '?') || str_contains($trimmed, '#')) {
            throw new \InvalidArgumentException('OpenAPI HTTP path must not contain query strings or fragments.');
        }
        if (str_contains($trimmed, '{') || str_contains($trimmed, '}')) {
            throw new \InvalidArgumentException('OpenAPI HTTP path must be a literal path without route parameters.');
        }
        if (str_contains($trimmed, '//')) {
            throw new \InvalidArgumentException('OpenAPI HTTP path must not contain empty segments ("//").');
        }
        if (preg_match('~^/[A-Za-z0-9._/-]*$~', $trimmed) !== 1) {
            throw new \InvalidArgumentException('OpenAPI HTTP path may contain only letters, digits, ".", "_", "-", and "/".');
        }

        $normalized = rtrim($trimmed, '/');
        if ($normalized === '') {
            throw new \InvalidArgumentException('OpenAPI HTTP path must not be the root path "/"; use a dedicated path such as /openapi.json.');
        }

        return $normalized;
    }

    /**
     * Build a literal `GET` {@see Route} targeting {@see self::show()} for opt-in mounting.
     *
     * @throws \InvalidArgumentException when `$path` is not a valid literal OpenAPI path
     */
    public static function route(string $path = self::DEFAULT_PATH, string $name = self::ROUTE_NAME): Route
    {
        return new Route(
            path: self::normalizePath($path),
            methods: HttpMethod::GET,
            name: $name,
            middleware: [],
            handler: new HandlerReference(self::class, 'show'),
        );
    }
}
