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

/**
 * Generates the static API reference site for milpa/openapi.
 *
 * Usage: php tools/gen-docs.php --out <dir> [--css-base <url>] [--version <v>]
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$opts = getopt('', ['out:', 'css-base:', 'version:']);
$out = is_string($opts['out'] ?? null) ? $opts['out'] : 'build/docs';
$cssBase = is_string($opts['css-base'] ?? null) ? $opts['css-base'] : 'https://cdn.jsdelivr.net/npm/@milpa/design@0.8.0';

$version = is_string($opts['version'] ?? null) ? $opts['version'] : null;
if ($version === null) {
    $manifest = dirname(__DIR__) . '/.github/.release-please-manifest.json';
    $data = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
    $version = is_array($data) && is_string($data['.'] ?? null) ? $data['.'] : 'dev';
}

$config = new Milpa\Docs\SiteConfig(
    brand: 'Milpa OpenAPI',
    nsPrefix: 'Milpa\\OpenApi\\',
    installCommand: 'composer require milpa/openapi',
    repoUrl: 'https://github.com/getmilpa/openapi',
    pagesUrl: 'https://getmilpa.github.io/openapi/',
    heroParagraph: 'Synthesize <strong>OpenAPI 3.1</strong> and JSON Schema directly from explicitly '
        . 'exposed Milpa <code>Operation</code> and <code>Route</code> declarations with built-in '
        . 'schema and response drift verification — zero second registry, zero auto-publishing.',
    utmContent: 'openapi',
);

$count = (new Milpa\Docs\SiteGenerator(dirname(__DIR__) . '/src', $out, $cssBase, $version, $config))->generate();

echo "generated {$count} page(s) to {$out} (v{$version}, css-base: {$cssBase})\n";
exit(0);
