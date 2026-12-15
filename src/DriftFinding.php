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
 * Single contract or response drift finding reported by {@see DriftChecker}.
 */
final readonly class DriftFinding
{
    public function __construct(
        public string $code,
        public string $path,
        public string $method,
        public string $message,
    ) {
    }

    /**
     * Serializes the finding as a plain associative array.
     *
     * @return array{code: string, path: string, method: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'path' => $this->path,
            'method' => $this->method,
            'message' => $this->message,
        ];
    }
}
