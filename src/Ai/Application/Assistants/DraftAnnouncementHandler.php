<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

use AulaX\Ai\Application\DTO\AnnouncementDraftView;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Drafts an editable plain-text institutional announcement (title <= 150 chars,
 * body <= 2 000 chars, coherent with SPEC-019 NOT-R06) without sending it
 * (F2-13, AIA-R05.1).
 */
final readonly class DraftAnnouncementHandler
{
    public const int MAX_TITLE = 150;

    public const int MAX_BODY = 2000;

    private const array TONES = [
        'informative' => 'informativo y cordial',
        'reminder' => 'recordatorio claro y amable',
        'urgent' => 'urgente, respetuoso y preciso',
    ];

    public function __construct(
        private AiAccess $access,
        private AiExecutionGuard $guard,
    ) {}

    public function __invoke(DraftAnnouncementCommand $command): AnnouncementDraftView
    {
        $scope = $this->access->policyFor($command->accountId);
        $scope->assertCanDraftAnnouncement();

        $topic = trim($command->topic);
        $audience = trim($command->audienceLabel);

        if ($topic === '' || mb_strlen($topic) > 600) {
            throw BusinessRuleViolation::onField('topic', 'Describe el tema o propósito del comunicado (máximo 600 caracteres).');
        }

        if ($audience === '' || mb_strlen($audience) > 120) {
            throw BusinessRuleViolation::onField('audience', 'Indica a quién va dirigido el comunicado.');
        }

        if (! isset(self::TONES[$command->tone])) {
            throw BusinessRuleViolation::onField('tone', 'Elige un tono válido (informativo, recordatorio o urgente).');
        }

        $system = 'Eres redactor de comunicaciones escolares en Venezuela (usa el término «plantel»). '
            .'Devuelve EXCLUSIVAMENTE un objeto JSON válido con las claves "title" (texto plano <= 150 caracteres) '
            .'y "body" (texto plano sin markdown <= 2000 caracteres). Nunca incluyas datos personales ni médicos.';

        $userPrompt = implode("\n", [
            "Audiencia objetivo: {$audience}.",
            'Tono solicitado: '.self::TONES[$command->tone].'.',
            "Propósito del comunicado: {$topic}",
        ]);

        $outcome = $this->guard->execute(
            accountId: $command->accountId,
            feature: AiFeature::AnnouncementDraft,
            systemInstruction: $system,
            userPrompt: $userPrompt,
            map: new PseudonymMap,
            maxOutputChars: self::MAX_TITLE + self::MAX_BODY + 100,
            responseFormat: PseudonymizedPrompt::FORMAT_JSON,
        );

        [$title, $body] = self::parseTitleAndBody($outcome['text'], $topic);

        return new AnnouncementDraftView(
            title: mb_substr($title, 0, self::MAX_TITLE),
            body: mb_substr($body, 0, self::MAX_BODY),
            notice: AiExecutionGuard::HUMAN_REVIEW_NOTICE,
            remainingQuota: $outcome['remainingQuota'],
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function parseTitleAndBody(string $raw, string $fallbackTopic): array
    {
        $clean = trim($raw);

        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $clean, $matches) === 1) {
            $clean = trim($matches[1]);
        }

        $decoded = json_decode($clean, true);

        if (is_array($decoded) && isset($decoded['title'], $decoded['body']) && is_string($decoded['title']) && is_string($decoded['body'])) {
            $title = trim($decoded['title']);
            $body = trim($decoded['body']);

            if ($title !== '' && $body !== '') {
                return [$title, $body];
            }
        }

        // Graceful fallback if the provider returned plain text instead of JSON.
        $lines = array_values(array_filter(array_map('trim', explode("\n", $clean)), fn (string $line) => $line !== ''));
        $title = $lines[0] ?? mb_substr($fallbackTopic, 0, self::MAX_TITLE);
        $body = count($lines) > 1 ? implode("\n\n", array_slice($lines, 1)) : $clean;

        return [$title, $body];
    }
}
