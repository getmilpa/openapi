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
 * Explicit DI contract supplying the application's exposed {@see Operation} and {@see Route}
 * declarations to {@see \Milpa\OpenApi\Operations\OpenApiOperations} without ever scanning or
 * auto-exposing unexposed operations.
 */
interface OpenApiSourceInterface
{
    /**
     * Metadata emitted in the OpenAPI `info` block.
     */
    public function info(): OpenApiInfo;

    /**
     * Operations explicitly exposed over HTTP by this application.
     *
     * @return list<Operation>
     */
    public function operations(): array;

    /**
     * Additional explicit HTTP routes documented alongside exposed operations.
     *
     * @return list<Route>
     */
    public function routes(): array;
}
