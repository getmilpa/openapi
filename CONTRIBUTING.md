# Contributing to Milpa OpenAPI

Thanks for your interest in contributing! Milpa OpenAPI synthesizes OpenAPI 3.1 and JSON Schema
specifications directly from explicitly exposed Milpa `Operation` and `Route` declarations with
zero second registry and zero auto-publishing.

## Getting started

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
php tools/validate-docblocks.php
```

## Guidelines

- **PHP >= 8.3**, with `declare(strict_types=1);` in every file.
- **Document every public symbol.** Every public type and method requires a DocBlock summary.
- **Never auto-expose.** Only operations explicitly handed in AND supporting the `http` surface may
  appear in synthesized OpenAPI `paths`.
- **[Conventional Commits](https://www.conventionalcommits.org/)** — releases and CHANGELOGs are
  generated automatically.

## License

By contributing, you agree that your contributions are licensed under the
[Apache License 2.0](LICENSE).

---

Milpa is developed and maintained by [TeamX Agency](https://teamx.agency).
