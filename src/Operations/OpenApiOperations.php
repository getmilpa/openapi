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

namespace Milpa\OpenApi\Operations;

use Milpa\Command\CommandProvider;
use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Operation;
use Milpa\OpenApi\DriftChecker;
use Milpa\OpenApi\OpenApiSourceInterface;
use Milpa\OpenApi\OpenApiSynthesizer;
use Psr\Container\ContainerInterface;

/**
 * Native opt-in CLI/TUI/MCP operations (`openapi:export` and `openapi:check`) backed by
 * an explicitly registered {@see OpenApiSourceInterface} in the application's DI container.
 *
 * Resolves the source lazily inside each handler so enabling `milpa/openapi` never breaks boot
 * on a fresh house before the application registers its {@see OpenApiSourceInterface}.
 */
final readonly class OpenApiOperations implements CommandProvider
{
    public function __construct(
        private ?ContainerInterface $container = null,
    ) {
    }

    /**
     * Returns the read-only `openapi:export` and `openapi:check` operations.
     *
     * @return list<Operation>
     */
    public function operations(): array
    {
        return [
            new Operation(
                name: 'openapi:export',
                description: 'Synthesize and export an OpenAPI 3.1 specification from the application\'s explicitly exposed operations and routes.',
                handler: fn (array $input): array => $this->export($input),
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'pretty' => [
                            'type' => 'boolean',
                            'description' => 'Format the returned JSON with indentation (default: true).',
                        ],
                    ],
                ],
                effects: EffectProfile::readOnly(),
                surfaces: ['cli', 'tui', 'mcp'],
            ),
            new Operation(
                name: 'openapi:check',
                description: 'Verify that a committed OpenAPI JSON baseline file matches the application\'s live explicitly exposed operations and routes.',
                handler: fn (array $input): array => $this->check($input),
                inputSchema: [
                    'type' => 'object',
                    'required' => ['baseline'],
                    'properties' => [
                        'baseline' => [
                            'type' => 'string',
                            'description' => 'Path to the baseline OpenAPI JSON file to check for contract drift.',
                        ],
                    ],
                ],
                effects: EffectProfile::readOnly(),
                surfaces: ['cli', 'tui', 'mcp'],
            ),
        ];
    }

    /**
     * Synthesizes the OpenAPI 3.1 specification from the registered {@see OpenApiSourceInterface}.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function export(array $input): array
    {
        $source = $this->resolveSource();
        if (!$source instanceof OpenApiSourceInterface) {
            return ['ok' => false, 'error' => $source];
        }

        $pretty = \is_bool($input['pretty'] ?? null) ? $input['pretty'] : true;
        $document = (new OpenApiSynthesizer($source->info()))->synthesize($source->operations(), $source->routes());
        $spec = $document->toArray();
        $paths = $document->paths();

        $operationCount = 0;
        foreach ($paths as $methods) {
            $operationCount += \count($methods);
        }

        return [
            'ok' => true,
            'openapi' => \is_string($spec['openapi'] ?? null) ? $spec['openapi'] : '3.1.0',
            'pathCount' => \count($paths),
            'operationCount' => $operationCount,
            'document' => $document->jsonSerialize(),
            'json' => $document->toJson($pretty),
        ];
    }

    /**
     * Compares a baseline OpenAPI JSON file against live exposed operations and routes.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function check(array $input): array
    {
        $source = $this->resolveSource();
        if (!$source instanceof OpenApiSourceInterface) {
            return ['ok' => false, 'error' => $source];
        }

        $baseline = \is_string($input['baseline'] ?? null) ? trim($input['baseline']) : '';
        if ($baseline === '') {
            return ['ok' => false, 'error' => 'Provide a non-empty baseline OpenAPI JSON file path.'];
        }
        if (!is_file($baseline) || !is_readable($baseline)) {
            return ['ok' => false, 'error' => \sprintf('Baseline OpenAPI file "%s" does not exist or is not readable.', $baseline)];
        }

        try {
            $decoded = json_decode((string) file_get_contents($baseline), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            return ['ok' => false, 'error' => \sprintf('Baseline OpenAPI file "%s" is not valid JSON: %s', $baseline, $error->getMessage())];
        }

        if (!\is_array($decoded) || array_is_list($decoded)) {
            return ['ok' => false, 'error' => \sprintf('Baseline OpenAPI file "%s" must decode to a JSON object.', $baseline)];
        }

        /** @var array<string, mixed> $candidate */
        $candidate = $decoded;
        $report = (new DriftChecker())->check($candidate, $source->operations(), $source->routes());

        return [
            'ok' => $report->ok(),
            'drift' => !$report->ok(),
            'baseline' => $baseline,
            'findings' => $report->toArray()['findings'],
        ];
    }

    /**
     * Resolves {@see OpenApiSourceInterface} lazily from the DI container or returns an actionable error.
     */
    private function resolveSource(): OpenApiSourceInterface|string
    {
        if ($this->container === null || !$this->container->has(OpenApiSourceInterface::class)) {
            return 'Register Milpa\\OpenApi\\OpenApiSourceInterface in the DI container before running openapi operations.';
        }

        $service = $this->container->get(OpenApiSourceInterface::class);
        if (!$service instanceof OpenApiSourceInterface) {
            return 'Container entry for Milpa\\OpenApi\\OpenApiSourceInterface must implement OpenApiSourceInterface.';
        }

        return $service;
    }
}
