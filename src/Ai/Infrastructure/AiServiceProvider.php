<?php

declare(strict_types=1);

namespace AulaX\Ai\Infrastructure;

use AulaX\Ai\Application\AIServiceClient;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Ai\Infrastructure\Persistence\EloquentAiUsageRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the AI module's ports to their adapters (constitution A-07, ADR 0018).
 */
final class AiServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AiUsageRepository::class => EloquentAiUsageRepository::class,
        AiPolicyPort::class => TenancyAiPolicyAdapter::class,
        AiAccess::class => GateAiAccess::class,
        AiAcademicContextPort::class => SchoolAiAcademicContextAdapter::class,
    ];

    public function register(): void
    {
        $this->app->singleton(HttpAIServiceClient::class, fn ($app) => new HttpAIServiceClient(
            baseUrl: (string) $app['config']->get('services.ai.base_url'),
            timeout: (int) $app['config']->get('services.ai.timeout', 5),
            generateTimeout: (int) $app['config']->get('services.ai.generate_timeout', 20),
            sharedSecret: $app['config']->get('services.ai.shared_secret'),
        ));

        $this->app->singleton(AIServiceClient::class, fn ($app) => $app->make(HttpAIServiceClient::class));
        $this->app->singleton(AiPromptGateway::class, fn ($app) => $app->make(HttpAIServiceClient::class));
    }
}
