---
name: milpa-openapi
description: Use milpa/openapi to synthesize OpenAPI 3.1 specifications and verify schema or response drift directly from explicitly exposed Milpa Operations and Routes.
---

# Using `milpa/openapi`

Synthesize OpenAPI 3.1 specifications directly from the application's explicitly exposed `Operation` and `Route` catalog without duplicating schemas or auto-publishing unexposed operations.

## 1. Synthesize from explicitly exposed operations and routes

```php
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSynthesizer;

$doc = (new OpenApiSynthesizer(new OpenApiInfo('<title>', '<version>')))
    ->synthesize($exposedOperations, $routes);

$json = $doc->toJson();
```

## 2. Check for spec or response drift in tests and CI

```php
use Milpa\OpenApi\DriftChecker;

$checker = new DriftChecker();
$specReport = $checker->check($doc, $exposedOperations, $routes);
$responseReport = $checker->validateResponse($doc, '/<path>', 'get', 200, $payload);
```
