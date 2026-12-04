<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Dispatch;

use AulaX\Notifications\Application\Port\DeliveryChannel;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationMessage;
use AulaX\Notifications\Domain\NotificationPreferences;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;
use AulaX\Notifications\Domain\NotificationRepository;
use AulaX\Shared\Domain\Clock;

/**
 * Deduplicates recipients by accountId and normalized email, persists internal
 * inbox notifications in a single bulk insert (NOT-NF02), and dispatches queued
 * emails honoring each account's NotificationPreferences (NOT-R02.1, R02.3, R06.5).
 */
final readonly class DispatchNotificationService
{
    public function __construct(
        private NotificationRepository $notifications,
        private NotificationPreferencesRepository $preferences,
        private DeliveryChannel $channel,
        private Clock $clock,
    ) {}

    /**
     * @param  list<Recipient|array{accountId: ?int, email: ?string, name: string}>  $recipients
     */
    public function dispatch(
        NotificationCategory $category,
        string $title,
        string $body,
        ?string $actionUrl,
        array $recipients,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $dedupKey = null,
    ): DispatchResult {
        [$byAccount, $emailOnly] = $this->deduplicate($recipients);

        $accountRecipients = count($byAccount);
        $uniqueRecipients = $accountRecipients + count($emailOnly);

        if ($uniqueRecipients === 0) {
            return new DispatchResult(0, 0, 0);
        }

        $now = $this->clock->now();

        if ($accountRecipients > 0) {
            $messages = [];

            foreach ($byAccount as $accountId => $_recipient) {
                $messages[] = NotificationMessage::create(
                    recipientAccountId: $accountId,
                    category: $category,
                    title: $title,
                    body: $body,
                    actionUrl: $actionUrl,
                    createdAt: $now,
                    sourceType: $sourceType,
                    sourceId: $sourceId,
                    dedupKey: $dedupKey,
                );
            }

            $this->notifications->saveMany($messages);
        }

        $prefsByAccount = $accountRecipients > 0
            ? $this->preferences->forAccounts(array_keys($byAccount))
            : [];

        $emailedAddresses = [];

        foreach ($byAccount as $accountId => $recipient) {
            $normalizedEmail = $recipient->normalizedEmail();

            if ($normalizedEmail === null || isset($emailedAddresses[$normalizedEmail])) {
                continue;
            }

            $prefs = $prefsByAccount[$accountId] ?? NotificationPreferences::defaultsFor($accountId);

            if (! $prefs->allowsEmailFor($category)) {
                continue;
            }

            $this->channel->dispatchEmail(
                recipientEmail: $recipient->email,
                recipientName: $recipient->name,
                recipientAccountId: $accountId,
                category: $category->value,
                title: trim($title),
                body: trim($body),
                actionPath: $actionUrl,
            );

            $emailedAddresses[$normalizedEmail] = true;
        }

        foreach ($emailOnly as $normalizedEmail => $recipient) {
            if (isset($emailedAddresses[$normalizedEmail]) || $recipient->email === null) {
                continue;
            }

            $this->channel->dispatchEmail(
                recipientEmail: $recipient->email,
                recipientName: $recipient->name,
                recipientAccountId: null,
                category: $category->value,
                title: trim($title),
                body: trim($body),
                actionPath: $actionUrl,
            );

            $emailedAddresses[$normalizedEmail] = true;
        }

        return new DispatchResult(
            uniqueRecipients: $uniqueRecipients,
            accountRecipients: $accountRecipients,
            emailsQueued: count($emailedAddresses),
        );
    }

    /**
     * Public cross-module entrypoint accepting a category value string so other
     * modules never import Notifications\Domain (A-06).
     *
     * @param  list<Recipient|array{accountId: ?int, email: ?string, name: string}>  $recipients
     */
    public function dispatchForCategory(
        string $categoryValue,
        string $title,
        string $body,
        ?string $actionUrl,
        array $recipients,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $dedupKey = null,
    ): DispatchResult {
        return $this->dispatch(
            category: NotificationCategory::fromInput($categoryValue),
            title: $title,
            body: $body,
            actionUrl: $actionUrl,
            recipients: $recipients,
            sourceType: $sourceType,
            sourceId: $sourceId,
            dedupKey: $dedupKey,
        );
    }

    /**
     * Checks whether a notification with $dedupKey was already created at or after $since (A-06).
     */
    public function hasRecentDedupKey(string $dedupKey, \DateTimeImmutable $since): bool
    {
        return $this->notifications->existsRecentWithDedupKey($dedupKey, $since);
    }

    /**
     * Counts deduplicated recipients without persisting (used by SendAnnouncementHandler
     * to compute exact recipient_count and account_recipient_count before saving
     * the immutable Announcement aggregate).
     *
     * @param  list<Recipient|array{accountId: ?int, email: ?string, name: string}>  $recipients
     * @return array{uniqueRecipients: int, accountRecipients: int, normalized: list<Recipient>}
     */
    public function normalizeRecipients(array $recipients): array
    {
        [$byAccount, $emailOnly] = $this->deduplicate($recipients);

        return [
            'uniqueRecipients' => count($byAccount) + count($emailOnly),
            'accountRecipients' => count($byAccount),
            'normalized' => [...array_values($byAccount), ...array_values($emailOnly)],
        ];
    }

    /**
     * @param  list<Recipient|array{accountId: ?int, email: ?string, name: string}>  $rawRecipients
     * @return array{0: array<int, Recipient>, 1: array<string, Recipient>}
     */
    private function deduplicate(array $rawRecipients): array
    {
        /** @var array<int, Recipient> $byAccount */
        $byAccount = [];
        /** @var array<string, bool> $claimedEmails */
        $claimedEmails = [];
        /** @var list<Recipient> $noAccountCandidates */
        $noAccountCandidates = [];

        foreach ($rawRecipients as $item) {
            $recipient = $item instanceof Recipient ? $item : Recipient::fromArray($item);

            if ($recipient->accountId !== null) {
                $existing = $byAccount[$recipient->accountId] ?? null;

                if ($existing === null) {
                    $byAccount[$recipient->accountId] = $recipient;
                } elseif ($existing->email === null && $recipient->email !== null) {
                    $byAccount[$recipient->accountId] = new Recipient(
                        accountId: $existing->accountId,
                        email: $recipient->email,
                        name: $existing->name !== 'Usuario' ? $existing->name : $recipient->name,
                    );
                }

                $normEmail = $byAccount[$recipient->accountId]->normalizedEmail();

                if ($normEmail !== null) {
                    $claimedEmails[$normEmail] = true;
                }
            } elseif ($recipient->normalizedEmail() !== null) {
                $noAccountCandidates[] = $recipient;
            }
        }

        /** @var array<string, Recipient> $emailOnly */
        $emailOnly = [];

        foreach ($noAccountCandidates as $recipient) {
            $normEmail = $recipient->normalizedEmail();

            if ($normEmail === null || isset($claimedEmails[$normEmail]) || isset($emailOnly[$normEmail])) {
                continue;
            }

            $emailOnly[$normEmail] = $recipient;
        }

        return [$byAccount, $emailOnly];
    }
}
