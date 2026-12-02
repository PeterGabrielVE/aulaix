<?php

declare(strict_types=1);

namespace AulaX\Ai\Infrastructure;

use AulaX\Ai\Application\AIServiceClient;
use AulaX\Ai\Application\DTO\AiGenerationResult;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * HTTP adapter to the decoupled docker/ai-service FastAPI container (SPEC-000,
 * SPEC-021, ADR 0018). Accepts ONLY PseudonymizedPrompt and never logs prompts
 * or generated text (AIA-NF03, S-07).
 */
final class HttpAIServiceClient implements AiPromptGateway, AIServiceClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly int $generateTimeout = 20,
        #[\SensitiveParameter]
        private readonly ?string $sharedSecret = null,
    ) {}

    public function health(): ?array
    {
        try {
            $response = Http::baseUrl($this->baseUrl)->timeout($this->timeout)->get('/health');

            return $response->successful() ? $response->json() : null;
        } catch (Throwable $e) {
            Log::warning('AI service health check failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function generate(PseudonymizedPrompt $prompt): AiGenerationResult
    {
        $startedAt = hrtime(true);

        try {
            $request = Http::baseUrl($this->baseUrl)
                ->timeout($this->generateTimeout)
                ->acceptJson();

            if ($this->sharedSecret !== null && $this->sharedSecret !== '') {
                $request = $request->withHeader('X-Internal-Secret', $this->sharedSecret);
            }

            $response = $request->post('/v1/generate', [
                'feature' => $prompt->feature->value,
                'system_instruction' => $prompt->systemInstruction,
                'prompt' => $prompt->userPrompt,
                'max_output_chars' => $prompt->maxOutputChars,
                'response_format' => $prompt->responseFormat,
            ]);
        } catch (Throwable $e) {
            Log::warning('AI service generation request failed', [
                'feature' => $prompt->feature->value,
                'error_class' => $e::class,
            ]);

            throw AiServiceUnavailable::create();
        }

        $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        if (! $response->successful()) {
            Log::warning('AI service returned non-success status', [
                'feature' => $prompt->feature->value,
                'status' => $response->status(),
            ]);

            throw AiServiceUnavailable::create();
        }

        $payload = $response->json();

        if (! is_array($payload) || ! isset($payload['text']) || ! is_string($payload['text']) || trim($payload['text']) === '') {
            Log::warning('AI service returned invalid payload', [
                'feature' => $prompt->feature->value,
            ]);

            throw AiServiceUnavailable::create();
        }

        return new AiGenerationResult(
            text: $payload['text'],
            provider: is_string($payload['provider'] ?? null) ? $payload['provider'] : 'ai-service',
            model: is_string($payload['model'] ?? null) ? $payload['model'] : null,
            inputTokens: is_numeric($payload['input_tokens'] ?? null) ? (int) $payload['input_tokens'] : 0,
            outputTokens: is_numeric($payload['output_tokens'] ?? null) ? (int) $payload['output_tokens'] : 0,
            latencyMs: max(0, $latencyMs),
        );
    }
}
