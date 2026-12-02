<?php

use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\Pseudonymizer;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Ai\Infrastructure\HttpAIServiceClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * SPEC-021 AIA-R08.1, AIA-NF02: HttpAIServiceClient sends sealed
 * PseudonymizedPrompt payloads to /v1/generate with optional X-Internal-Secret
 * and translates HTTP, network and malformed errors into AiServiceUnavailable.
 */
test('sends pseudonymized prompts over HTTP with internal secret and degrades gracefully on failures', function () {
    $prompt = (new Pseudonymizer)->seal(
        feature: AiFeature::SummonsDraft,
        systemInstruction: 'Sistema escolar',
        userPrompt: 'Citación para seguimiento académico.',
        map: new PseudonymMap,
        maxOutputChars: 500,
    );

    $client = new HttpAIServiceClient(
        baseUrl: 'http://ai-service:8000',
        timeout: 5,
        generateTimeout: 15,
        sharedSecret: 'top-secret-internal',
    );

    $attempt = 0;
    Http::fake(function () use (&$attempt) {
        $attempt++;

        return match ($attempt) {
            1 => Http::response([
                'text' => 'Solicitamos su presencia en el plantel para revisar el avance académico.',
                'provider' => 'gemini',
                'model' => 'gemini-2.5-flash',
                'input_tokens' => 95,
                'output_tokens' => 44,
            ], 200),
            2 => Http::response(['detail' => 'Provider down'], 503),
            3 => Http::response(['text' => '   '], 200),
            default => throw new ConnectionException('Connection timed out'),
        };
    });

    // 1. Happy path forwards X-Internal-Secret and parses structured response.
    $result = $client->generate($prompt);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ai-service:8000/v1/generate'
        && $request->header('X-Internal-Secret')[0] === 'top-secret-internal'
        && $request['feature'] === 'summons_draft'
        && $request['max_output_chars'] === 500);

    expect($result->text)->toContain('Solicitamos su presencia')
        ->and($result->provider)->toBe('gemini')
        ->and($result->model)->toBe('gemini-2.5-flash')
        ->and($result->inputTokens)->toBe(95)
        ->and($result->outputTokens)->toBe(44);

    // 2. Non-2xx response -> AiServiceUnavailable.
    expect(fn () => $client->generate($prompt))->toThrow(AiServiceUnavailable::class);

    // 3. Invalid/empty payload -> AiServiceUnavailable.
    expect(fn () => $client->generate($prompt))->toThrow(AiServiceUnavailable::class);

    // 4. Connection timeout/exception -> AiServiceUnavailable.
    expect(fn () => $client->generate($prompt))->toThrow(AiServiceUnavailable::class);
});
