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
 * Immutable drift-check verdict produced by {@see DriftChecker}.
 */
final readonly class DriftReport
{
    /**
     * @param list<DriftFinding> $findings
     */
    public function __construct(
        private array $findings,
    ) {
    }

    /**
     * Whether zero drift findings were reported.
     */
    public function ok(): bool
    {
        return $this->findings === [];
    }

    /**
     * All reported drift findings in deterministic order.
     *
     * @return list<DriftFinding>
     */
    public function findings(): array
    {
        return $this->findings;
    }

    /**
     * Serializes the report into a JSON-friendly verdict envelope.
     *
     * @return array{ok: bool, findings: list<array{code: string, path: string, method: string, message: string}>}
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok(),
            'findings' => array_map(
                static fn (DriftFinding $f): array => $f->toArray(),
                $this->findings,
            ),
        ];
    }
}
