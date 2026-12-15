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

use Milpa\Command\Operation;
use Milpa\Http\Routing\Route;

/**
 * Verifies that an OpenAPI 3.1 specification and live JSON responses stay faithful to the
 * application's explicitly exposed {@see Operation} and {@see Route} declarations.
 */
final readonly class DriftChecker
{
    /**
     * Compares `$candidate` against the freshly synthesized spec for `$exposedOperations` and `$routes`.
     *
     * Reports missing endpoints, unexpected/unexposed endpoints, security drift, request schema drift,
     * and response schema drift.
     *
     * @param OpenApiDocument|array<string, mixed> $candidate
     * @param list<Operation>                      $exposedOperations
     * @param list<Route>                          $routes
     */
    public function check(
        OpenApiDocument|array $candidate,
        array $exposedOperations,
        array $routes = [],
    ): DriftReport {
        $candidateDoc = $candidate instanceof OpenApiDocument ? $candidate : new OpenApiDocument($candidate);
        $expectedDoc = (new OpenApiSynthesizer(new OpenApiInfo('expected', '0.0.0')))
            ->synthesize($exposedOperations, $routes);

        $expectedPaths = $expectedDoc->paths();
        $candidatePaths = $candidateDoc->paths();
        $findings = [];

        foreach ($expectedPaths as $path => $methods) {
            foreach ($methods as $method => $expectedOp) {
                $actualOp = $candidatePaths[$path][$method] ?? null;
                if ($actualOp === null) {
                    $findings[] = new DriftFinding(
                        'missing_endpoint',
                        $path,
                        $method,
                        \sprintf('Exposed endpoint %s %s is missing from the OpenAPI specification.', strtoupper($method), $path),
                    );

                    continue;
                }

                if (($actualOp['security'] ?? null) !== ($expectedOp['security'] ?? null)) {
                    $findings[] = new DriftFinding(
                        'security_drift',
                        $path,
                        $method,
                        \sprintf('Security requirements for %s %s drifted from declared operation authority.', strtoupper($method), $path),
                    );
                }

                if (
                    ($actualOp['parameters'] ?? null) !== ($expectedOp['parameters'] ?? null)
                    || ($actualOp['requestBody'] ?? null) !== ($expectedOp['requestBody'] ?? null)
                ) {
                    $findings[] = new DriftFinding(
                        'request_schema_drift',
                        $path,
                        $method,
                        \sprintf('Request parameters or body schema for %s %s drifted from inputSchema.', strtoupper($method), $path),
                    );
                }

                if (($actualOp['responses'] ?? null) !== ($expectedOp['responses'] ?? null)) {
                    $findings[] = new DriftFinding(
                        'response_schema_drift',
                        $path,
                        $method,
                        \sprintf('Declared responses for %s %s drifted from outputSchema or status contract.', strtoupper($method), $path),
                    );
                }
            }
        }

        foreach ($candidatePaths as $path => $methods) {
            foreach ($methods as $method => $_) {
                if (!isset($expectedPaths[$path][$method])) {
                    $findings[] = new DriftFinding(
                        'unexpected_endpoint',
                        $path,
                        $method,
                        \sprintf('OpenAPI specification advertises unexposed endpoint %s %s.', strtoupper($method), $path),
                    );
                }
            }
        }

        return new DriftReport($findings);
    }

    /**
     * Validates a concrete JSON response `$payload` returned for `$method $path` (`$statusCode`)
     * against the response JSON Schema documented inside `$document`.
     *
     * @param array<string, mixed> $payload
     */
    public function validateResponse(
        OpenApiDocument $document,
        string $path,
        string $method,
        int $statusCode,
        array $payload,
    ): DriftReport {
        $lowerMethod = strtolower($method);
        $op = $document->operationAt($path, $lowerMethod);
        if ($op === null) {
            return new DriftReport([
                new DriftFinding(
                    'undocumented_endpoint',
                    $path,
                    $lowerMethod,
                    \sprintf('Endpoint %s %s is not documented in the OpenAPI specification.', strtoupper($lowerMethod), $path),
                ),
            ]);
        }

        $statusKey = (string) $statusCode;
        /** @var array<int|string, array<string, mixed>> $responses */
        $responses = \is_array($op['responses'] ?? null) ? $op['responses'] : [];
        $statusEntry = $responses[$statusKey] ?? $responses[$statusCode] ?? null;
        if (!\is_array($statusEntry)) {
            return new DriftReport([
                new DriftFinding(
                    'undocumented_status',
                    $path,
                    $lowerMethod,
                    \sprintf('Status %d is not documented for %s %s.', $statusCode, strtoupper($lowerMethod), $path),
                ),
            ]);
        }

        /** @var array<string, mixed>|null $schema */
        $schema = $statusEntry['content']['application/json']['schema'] ?? null;
        if (!\is_array($schema)) {
            return new DriftReport([]);
        }

        $findings = [];
        /** @var list<string> $required */
        $required = \is_array($schema['required'] ?? null) ? array_values(array_filter($schema['required'], '\is_string')) : [];
        foreach ($required as $key) {
            if (!\array_key_exists($key, $payload)) {
                $findings[] = new DriftFinding(
                    'missing_required_field',
                    $path,
                    $lowerMethod,
                    \sprintf('Response for %s %s (%d) is missing required field "%s".', strtoupper($lowerMethod), $path, $statusCode, $key),
                );
            }
        }

        /** @var array<string, array<string, mixed>> $properties */
        $properties = \is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($properties as $propName => $propSchema) {
            if (!\array_key_exists($propName, $payload)) {
                continue;
            }
            $expectedType = \is_string($propSchema['type'] ?? null) ? $propSchema['type'] : null;
            if ($expectedType !== null && !self::matchesJsonType($payload[$propName], $expectedType)) {
                $findings[] = new DriftFinding(
                    'field_type_mismatch',
                    $path,
                    $lowerMethod,
                    \sprintf(
                        'Response field "%s" on %s %s (%d) expected JSON type "%s", got %s.',
                        $propName,
                        strtoupper($lowerMethod),
                        $path,
                        $statusCode,
                        $expectedType,
                        get_debug_type($payload[$propName]),
                    ),
                );
            }
        }

        return new DriftReport($findings);
    }

    private static function matchesJsonType(mixed $value, string $jsonType): bool
    {
        return match ($jsonType) {
            'string' => \is_string($value),
            'integer' => \is_int($value),
            'number' => \is_int($value) || \is_float($value),
            'boolean' => \is_bool($value),
            'array' => \is_array($value) && array_is_list($value),
            'object' => \is_array($value) && ($value === [] || !array_is_list($value)),
            'null' => $value === null,
            default => true,
        };
    }
}
