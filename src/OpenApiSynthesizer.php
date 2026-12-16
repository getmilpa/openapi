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
 * Synthesizes an OpenAPI 3.1.0 {@see OpenApiDocument} directly from explicitly exposed Milpa
 * {@see Operation} instances and {@see Route} declarations — zero annotation duplication and zero
 * auto-publishing.
 *
 * Operations whose `$surfaces` exclude `'http'` are skipped unconditionally, and only operations
 * explicitly passed in `$exposedOperations` appear in the resulting `paths`.
 */
final readonly class OpenApiSynthesizer
{
    public const string OPENAPI_VERSION = '3.1.0';

    public function __construct(
        private OpenApiInfo $info,
    ) {
    }

    /**
     * Synthesizes a deterministic OpenAPI 3.1.0 document from explicitly exposed operations and routes.
     *
     * @param list<Operation> $exposedOperations operations explicitly opted into HTTP exposure
     * @param list<Route>     $routes            optional explicit HTTP routes from RouteProviderInterface plugins
     */
    public function synthesize(array $exposedOperations, array $routes = []): OpenApiDocument
    {
        /** @var array<string, array<string, array<string, mixed>>> $paths */
        $paths = [];
        $usesBearerAuth = false;

        foreach ($exposedOperations as $operation) {
            if (!$operation->supportsSurface('http')) {
                continue;
            }

            // milpa/command 0.31 has no httpMethod. Keep the same defaults as HttpProjector.
            $method = strtolower($operation->httpMethod ?? ($operation->mutating ? 'POST' : 'GET'));
            $path = self::derivePath($operation);
            $opSpec = $this->buildOperationSpec($operation, $path, $method);

            if (isset($opSpec['security'])) {
                $usesBearerAuth = true;
            }

            $paths[$path][$method] = $opSpec;
        }

        foreach ($routes as $route) {
            foreach ($route->methods as $httpMethod) {
                $method = strtolower($httpMethod->value);
                if (isset($paths[$route->path][$method])) {
                    continue;
                }
                $paths[$route->path][$method] = $this->buildRouteSpec($route, $method);
            }
        }

        ksort($paths);
        foreach ($paths as &$methods) {
            ksort($methods);
        }
        unset($methods);

        $spec = [
            'openapi' => self::OPENAPI_VERSION,
            'info' => $this->info->toInfoArray(),
            'paths' => $paths,
        ];

        if ($this->info->servers !== []) {
            $spec['servers'] = $this->info->servers;
        }

        if ($usesBearerAuth) {
            $spec['components'] = [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                    ],
                ],
            ];
        }

        return new OpenApiDocument($spec);
    }

    /**
     * Derives the HTTP path for `$operation` using the exact rule of `HttpProjector::pathFor()`.
     */
    public static function derivePath(Operation $operation): string
    {
        if ($operation->path !== null) {
            return $operation->path;
        }

        $segments = array_map(
            static fn (string $s): string => str_replace('_', '-', $s),
            explode(':', $operation->name),
        );

        foreach ($segments as $segment) {
            if ($segment === '' || str_contains($segment, '{') || str_contains($segment, '}')) {
                throw new \InvalidArgumentException(\sprintf(
                    'Operation "%s" derives an invalid HTTP path segment; declare an explicit path on the Operation.',
                    $operation->name,
                ));
            }
        }

        return '/' . implode('/', $segments);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOperationSpec(Operation $operation, string $path, string $method): array
    {
        $pathParams = self::extractPathParams($path);
        $inputSchema = $operation->inputSchema;
        /** @var array<string, array<string, mixed>> $properties */
        $properties = \is_array($inputSchema['properties'] ?? null) ? $inputSchema['properties'] : [];
        /** @var list<string> $required */
        $required = \is_array($inputSchema['required'] ?? null) ? array_values(array_filter($inputSchema['required'], '\is_string')) : [];

        $parameters = [];
        foreach ($pathParams as $param) {
            $schema = $properties[$param] ?? ['type' => 'string'];
            $parameters[] = [
                'name' => $param,
                'in' => 'path',
                'required' => true,
                'schema' => $schema,
            ];
        }

        $bodyProperties = [];
        $bodyRequired = [];
        foreach ($properties as $propName => $propSchema) {
            if (\in_array($propName, $pathParams, true)) {
                continue;
            }
            if ($method === 'get') {
                $parameters[] = [
                    'name' => $propName,
                    'in' => 'query',
                    'required' => \in_array($propName, $required, true),
                    'schema' => $propSchema,
                ];
            } else {
                $bodyProperties[$propName] = $propSchema;
                if (\in_array($propName, $required, true)) {
                    $bodyRequired[] = $propName;
                }
            }
        }

        $successStatus = $operation->mutating && $method === 'post' ? '201' : '200';
        $successSchema = $operation->outputSchema ?? [
            'type' => 'object',
            'properties' => [
                'ok' => ['type' => 'boolean'],
            ],
        ];

        $responses = [
            $successStatus => [
                'description' => $operation->mutating ? 'Operation succeeded.' : 'Operation response.',
                'content' => [
                    'application/json' => [
                        'schema' => $successSchema,
                    ],
                ],
            ],
            '409' => [
                'description' => 'Operation ran and refused the request (ok=false).',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['ok'],
                            'properties' => [
                                'ok' => ['type' => 'boolean', 'const' => false],
                                'error' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        if ($properties !== []) {
            $responses['422'] = [
                'description' => 'Input failed JSON Schema coercion or validation.',
            ];
        }

        $securityRequirements = self::securityRequirements($operation);
        if ($securityRequirements !== []) {
            $responses['401'] = ['description' => 'Authentication required.'];
            $responses['403'] = ['description' => 'Insufficient scope or permission.'];
        }

        $effects = $operation->effectCeiling();
        $entry = [
            'operationId' => $operation->name,
            'summary' => $operation->description,
            'x-milpa-operation' => $operation->name,
            'x-milpa-mutating' => $operation->mutating,
            'x-milpa-effects' => [
                'mutation' => $effects->mutation->value,
                'externality' => $effects->externality->value,
                'reversibility' => $effects->reversibility->value,
                'authority' => $effects->authority->value,
                'subject' => $effects->subject->value,
            ],
        ];

        if ($parameters !== []) {
            $entry['parameters'] = $parameters;
        }

        if ($method !== 'get' && $bodyProperties !== []) {
            $bodySchema = [
                'type' => 'object',
                'properties' => $bodyProperties,
            ];
            if ($bodyRequired !== []) {
                $bodySchema['required'] = $bodyRequired;
            }
            $entry['requestBody'] = [
                'required' => $bodyRequired !== [],
                'content' => [
                    'application/json' => [
                        'schema' => $bodySchema,
                    ],
                ],
            ];
        }

        if ($securityRequirements !== []) {
            $entry['security'] = [
                ['bearerAuth' => $securityRequirements],
            ];
        }

        $entry['responses'] = $responses;

        return $entry;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRouteSpec(Route $route, string $method): array
    {
        $parameters = [];
        foreach (self::extractPathParams($route->path) as $param) {
            $parameters[] = [
                'name' => $param,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ];
        }

        $entry = [
            'operationId' => $route->name ?? ($method . ':' . $route->path),
            'responses' => [
                '200' => [
                    'description' => 'Route response.',
                ],
            ],
        ];

        if ($parameters !== []) {
            $entry['parameters'] = $parameters;
        }

        return $entry;
    }

    /**
     * @return list<string>
     */
    private static function extractPathParams(string $path): array
    {
        if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $path, $matches) > 0) {
            return array_values(array_unique($matches[1]));
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private static function securityRequirements(Operation $operation): array
    {
        if ($operation->scopes !== []) {
            return $operation->scopes;
        }
        if ($operation->permission !== null && trim($operation->permission) !== '') {
            return [$operation->permission];
        }

        return [];
    }
}
