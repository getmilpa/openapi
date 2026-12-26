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
final readonly class OpenApiDocument implements \JsonSerializable
{
    /** JSON Schema keywords whose value is one schema. */
    private const array SCHEMAS = [
        'items', 'additionalProperties', 'not', 'if', 'then', 'else', 'contains', 'propertyNames',
        'unevaluatedItems', 'unevaluatedProperties', 'contentSchema',
    ];

    /** JSON Schema keywords whose value is a list of schemas. */
    private const array SCHEMA_LISTS = ['allOf', 'anyOf', 'oneOf', 'prefixItems'];

    /** JSON Schema keywords whose value maps names to schemas. */
    private const array SCHEMA_MAPS = ['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas'];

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
     * PHP has one empty array, so this form cannot tell an empty map from an empty list. To publish
     * the specification, encode the document itself or call {@see toJson()}.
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

        return json_encode($this, $flags);
    }

    /**
     * Returns the specification ready for `json_encode()`: an empty map or schema becomes an object,
     * so it is written as `{}`, the only form that OpenAPI 3.1 accepts there. Everything else stays an array.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $spec = $this->spec;
        if (\is_array($spec['paths'] ?? null)) {
            $spec['paths'] = self::map(self::withSchemas($spec['paths']));
        }

        return $spec;
    }

    /**
     * Prepares each `schema` found below `$node`. The keys above a schema are fixed OpenAPI fields,
     * paths, status codes or media types, so none of them can be mistaken for one.
     *
     * @param array<array-key, mixed> $node
     *
     * @return array<array-key, mixed>
     */
    private static function withSchemas(array $node): array
    {
        foreach ($node as $key => $value) {
            if (\is_array($value)) {
                $node[$key] = $key === 'schema' ? self::schema($value) : self::withSchemas($value);
            }
        }

        return $node;
    }

    /**
     * Prepares one JSON Schema. Values that the application declares, such as `default` or `enum`,
     * are left alone: an empty array there may really be an empty list.
     */
    private static function schema(mixed $schema): mixed
    {
        if (!\is_array($schema)) {
            return $schema;
        }
        foreach ($schema as $keyword => $value) {
            if (!\is_array($value)) {
                continue;
            }
            $schema[$keyword] = match (true) {
                \in_array($keyword, self::SCHEMAS, true) => self::schema($value),
                \in_array($keyword, self::SCHEMA_LISTS, true) => array_map(self::schema(...), $value),
                \in_array($keyword, self::SCHEMA_MAPS, true) => self::map(array_map(self::schema(...), $value)),
                $keyword === 'dependentRequired' => self::map($value),
                default => $value,
            };
        }

        return $schema === [] ? new \stdClass() : $schema;
    }

    /**
     * Keeps a map an object in JSON, also when its keys happen to be 0, 1, 2.
     *
     * @param array<array-key, mixed> $map
     *
     * @return array<array-key, mixed>|\stdClass
     */
    private static function map(array $map): array|\stdClass
    {
        return array_is_list($map) ? (object) $map : $map;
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
