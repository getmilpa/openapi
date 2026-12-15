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
 * Immutable OpenAPI `info` and `servers` metadata supplied to {@see OpenApiSynthesizer}.
 */
final readonly class OpenApiInfo
{
    /**
     * @param list<array{url: string, description?: string}> $servers
     */
    public function __construct(
        public string $title,
        public string $version = '1.0.0',
        public ?string $description = null,
        public array $servers = [],
    ) {
        if (trim($title) === '') {
            throw new \InvalidArgumentException('OpenAPI info title cannot be blank.');
        }
        if (trim($version) === '') {
            throw new \InvalidArgumentException('OpenAPI info version cannot be blank.');
        }
    }

    /**
     * Serializes the `info` object for an OpenAPI 3.1 document.
     *
     * @return array<string, mixed>
     */
    public function toInfoArray(): array
    {
        $info = [
            'title' => $this->title,
            'version' => $this->version,
        ];
        if ($this->description !== null && trim($this->description) !== '') {
            $info['description'] = $this->description;
        }

        return $info;
    }
}
