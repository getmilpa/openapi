<p align="center">
  <a href="https://github.com/getmilpa">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-dark.svg">
      <img src="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-light.svg" alt="Milpa" width="300">
    </picture>
  </a>
</p>

# Milpa OpenAPI

> Pure **OpenAPI 3.1 + JSON Schema** synthesizer and **drift verifier** over explicitly exposed Milpa `Operation` and `Route` declarations — single source of truth, zero annotation duplication, zero auto-publishing, PHPStan Level 8 clean.

[![CI](https://github.com/getmilpa/openapi/actions/workflows/ci.yml/badge.svg)](https://github.com/getmilpa/openapi/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/milpa/openapi.svg)](https://packagist.org/packages/milpa/openapi)
[![PHP](https://img.shields.io/badge/php-%E2%89%A5%208.3-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![Docs](https://img.shields.io/badge/docs-API%20reference-blue.svg)](https://getmilpa.github.io/openapi/)

`milpa/openapi` generates an OpenAPI 3.1.0 document from the `Operation` and `Route` objects Milpa executes at runtime. It uses the same path derivation as `HttpProjector` (`:` → `/`, `_` → `-`), `inputSchema`/`outputSchema`, `scopes`/`permission`, and `EffectProfile`. Only explicitly exposed operations that support the `http` surface appear in the spec.

Operations can share a path by declaring different `httpMethod` values (`GET`, `POST`, `PUT`, `PATCH` or `DELETE`). If the method is omitted or the installed `milpa/command` predates 0.32, reads default to `GET` and mutations to `POST`. A successful mutating `POST` returns `201`. All other successful operations return `200`.

## Install

```bash
composer require milpa/openapi
```

Or via Milpa's governed capability path:

```bash
php bin/coa capabilities:enable openapi
```

## Quick example

```php
use Milpa\OpenApi\DriftChecker;
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSynthesizer;

$synthesizer = new OpenApiSynthesizer(
    new OpenApiInfo(title: '<App API>', version: '1.0.0'),
);

$doc = $synthesizer->synthesize($exposedOperations, $routes);
$json = $doc->toJson();

// Verify spec and live response payloads against declared contracts:
$checker = new DriftChecker();
$specDrift = $checker->check($doc, $exposedOperations, $routes);
$responseDrift = $checker->validateResponse($doc, '/<path>', 'get', 200, $payload);
```

## Requirements

- PHP **≥ 8.3**
- `milpa/command >=0.31 <1.0`, `milpa/http >=0.5 <1.0`

## Documentation

**Full API reference: [getmilpa.github.io/openapi](https://getmilpa.github.io/openapi/)** —
generated straight from the source DocBlocks and dressed with the Milpa design system.

Bundled agent skill: [`skills/openapi/SKILL.md`](skills/openapi/SKILL.md).

## License

[Apache-2.0](LICENSE) © Rodrigo Vicente - TeamX Agency.

---

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=openapi)**.
