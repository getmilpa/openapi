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

namespace Milpa\OpenApi\Tests;

use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Operation;
use Milpa\Http\HttpMethod;
use Milpa\Http\Routing\Route;
use Milpa\OpenApi\DriftChecker;
use Milpa\OpenApi\OpenApiInfo;
use Milpa\OpenApi\OpenApiSynthesizer;
use PHPUnit\Framework\TestCase;

/**
 * F4.3 falsifier for milpa/openapi: proves unexposed operations never leak into the spec,
 * and proves that spec drift (missing/unexpected route, security/request/response schema drift)
 * and live response payload drift all fail loud.
 */
final class DriftCheckerFalsifierTest extends TestCase
{
    public function testUnexposedOperationStaysAbsentAndCleanSpecPasses(): void
    {
        $exposed = [
            new Operation(
                name: 'catalog:ping',
                description: 'Ping exposed catalog.',
                handler: static fn (): array => ['ok' => true],
                mutating: false,
                scopes: ['catalog:read'],
                outputSchema: [
                    'type' => 'object',
                    'required' => ['ok', 'score', 'tags', 'meta', 'note'],
                    'properties' => [
                        'ok' => ['type' => 'boolean'],
                        'score' => ['type' => 'number'],
                        'tags' => ['type' => 'array'],
                        'meta' => ['type' => 'object'],
                        'note' => ['type' => 'null'],
                        'extra' => ['type' => 'custom'],
                    ],
                ],
                effects: EffectProfile::readOnly(),
            ),
        ];

        $doc = (new OpenApiSynthesizer(new OpenApiInfo('Catalog API')))->synthesize($exposed);
        $checker = new DriftChecker();

        $specReport = $checker->check($doc, $exposed);
        self::assertTrue($specReport->ok());
        self::assertSame(['ok' => true, 'findings' => []], $specReport->toArray());

        $responseReport = $checker->validateResponse($doc, '/catalog/ping', 'GET', 200, [
            'ok' => true,
            'score' => 9.5,
            'tags' => ['a', 'b'],
            'meta' => ['k' => 'v'],
            'note' => null,
            'extra' => 'anything',
        ]);
        self::assertTrue($responseReport->ok());
    }

    public function testSpecDriftFailsLoudOnMissingUnexpectedSecurityRequestAndResponseDrift(): void
    {
        $opA = new Operation(
            name: 'items:read',
            description: 'Read item.',
            handler: static fn (): array => ['ok' => true],
            inputSchema: ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
            mutating: false,
            scopes: ['items:read'],
            outputSchema: ['type' => 'object', 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]],
            effects: EffectProfile::readOnly(),
        );
        $opB = new Operation(
            name: 'items:count',
            description: 'Count items.',
            handler: static fn (): array => ['ok' => true],
            mutating: false,
            effects: EffectProfile::readOnly(),
        );

        $doc = (new OpenApiSynthesizer(new OpenApiInfo('Items API')))->synthesize([$opA]);
        $tampered = $doc->toArray();

        // Drift security, parameters, responses on /items/read + inject an unexposed endpoint.
        $tampered['paths']['/items/read']['get']['security'] = [['bearerAuth' => ['items:admin']]];
        $tampered['paths']['/items/read']['get']['parameters'] = [];
        $tampered['paths']['/items/read']['get']['responses'] = [];
        $tampered['paths']['/secret/unexposed']['get'] = ['responses' => ['200' => ['description' => 'leaked']]];

        $report = (new DriftChecker())->check($tampered, [$opA, $opB]);
        self::assertFalse($report->ok());

        $codes = array_map(static fn ($f): string => $f->code, $report->findings());
        self::assertContains('security_drift', $codes);
        self::assertContains('request_schema_drift', $codes);
        self::assertContains('response_schema_drift', $codes);
        self::assertContains('missing_endpoint', $codes);
        self::assertContains('unexpected_endpoint', $codes);
        self::assertFalse($report->toArray()['ok']);
        self::assertNotEmpty($report->toArray()['findings'][0]['message']);
    }

    public function testResponsePayloadDriftFailsLoudOnMissingFieldWrongTypeOrUndocumentedRoute(): void
    {
        $op = new Operation(
            name: 'records:show',
            description: 'Show record.',
            handler: static fn (): array => ['ok' => true],
            mutating: false,
            outputSchema: [
                'type' => 'object',
                'required' => ['ok', 'id', 'name'],
                'properties' => [
                    'ok' => ['type' => 'boolean'],
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ],
            ],
            effects: EffectProfile::readOnly(),
        );

        $routeNoSchema = new Route('/plain', HttpMethod::GET, 'plain');
        $doc = (new OpenApiSynthesizer(new OpenApiInfo('Records API')))->synthesize([$op], [$routeNoSchema]);
        $checker = new DriftChecker();

        // Missing required key + wrong JSON primitive types.
        $drift = $checker->validateResponse($doc, '/records/show', 'get', 200, [
            'ok' => 'yes',
            'id' => 'not-an-int',
        ]);
        self::assertFalse($drift->ok());
        $codes = array_map(static fn ($f): string => $f->code, $drift->findings());
        self::assertContains('missing_required_field', $codes);
        self::assertContains('field_type_mismatch', $codes);

        // Undocumented endpoint and status.
        self::assertSame('undocumented_endpoint', $checker->validateResponse($doc, '/unknown', 'get', 200, [])->findings()[0]->code);
        self::assertSame('undocumented_status', $checker->validateResponse($doc, '/records/show', 'get', 418, [])->findings()[0]->code);

        // Route without JSON schema passes cleanly without false positives.
        self::assertTrue($checker->validateResponse($doc, '/plain', 'get', 200, ['any' => 1])->ok());
    }
}
