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

namespace Milpa\OpenApi;

/**
 * Immutable OpenAPI 3.1.0 specification value object produced by {@see OpenApiSynthesizer}.
 */
final readonly class OpenApiDocument
{
    /**
     * @param array<string, mixed> $spec
     */
    public function __construct(
        private array $spec,
    ) {
    }

    /**
     * Returns the full OpenAPI 3.1 specification array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->spec;
    }

    /**
     * Encodes the OpenAPI 3.1 specification as deterministic JSON.
     */
    public function toJson(bool $pretty = true): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;
        if ($pretty) {
            $flags |= \JSON_PRETTY_PRINT;
        }

        return json_encode($this->spec, $flags);
    }

    /**
     * Returns the OpenAPI `paths` map keyed by path template.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function paths(): array
    {
        /** @var array<string, array<string, array<string, mixed>>> $paths */
        $paths = \is_array($this->spec['paths'] ?? null) ? $this->spec['paths'] : [];

        return $paths;
    }

    /**
     * Whether `$path` and `$method` (case-insensitive) exist in this specification.
     */
    public function hasOperation(string $path, string $method): bool
    {
        $paths = $this->paths();
        $lower = strtolower($method);

        return isset($paths[$path][$lower]);
    }

    /**
     * Returns the OpenAPI Operation Object at `$path` + `$method`, or `null` if absent.
     *
     * @return array<string, mixed>|null
     */
    public function operationAt(string $path, string $method): ?array
    {
        $paths = $this->paths();
        $lower = strtolower($method);

        return $paths[$path][$lower] ?? null;
    }
}
