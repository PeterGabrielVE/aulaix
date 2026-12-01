<?php

use AulaX\Notifications\Application\Port\DeliveryChannel;
use AulaX\Notifications\Infrastructure\Mail\DeliverNotificationEmailJob;
use AulaX\Notifications\Infrastructure\Mail\NotificationMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/**
 * SPEC-019 NOT-R02.1, R02.2, R02.4, R02.5, R07.5, R07.6, NF03, ADR 0017:
 * queued email delivery carries institution_id, runs afterCommit, uses
 * RunInInstitution (discarding inactive institutions), never attaches PDFs and
 * logs failures using IDs only.
 */
test('queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses', function () {
    $institution = tenant(['subdomain' => 'not-mail-test', 'name' => 'Colegio Correo']);

    Queue::fake();

    /** @var DeliveryChannel $channel */
    $channel = app(DeliveryChannel::class);
    $channel->dispatchEmail(
        recipientEmail: 'familia@example.com',
        recipientName: 'María Pérez',
        recipientAccountId: 42,
        category: 'report_card',
        title: 'Boleta disponible',
        body: 'Ya está disponible la boleta del 1.er lapso en el plantel.',
        actionPath: '/notificaciones',
    );

    Queue::assertPushed(DeliverNotificationEmailJob::class, function (DeliverNotificationEmailJob $job) use ($institution): bool {
        return $job->institutionId() === $institution->id
            && $job->afterCommit === true
            && $job->tries === 3
            && str_contains((string) $job->actionUrl, "{$institution->subdomain}.");
    });

    // Render mailable and ensure no attachments and clean text body.
    $mailable = new NotificationMail('Colegio Correo', 'María Pérez', 'Boleta disponible', 'Consulta en el plantel.', 'https://not-mail-test.localhost/notificaciones');
    expect($mailable->attachments())->toBe([])
        ->and($mailable->render())->toContain('Boleta disponible')
        ->and($mailable->render())->toContain('no incluye documentos adjuntos');

    // Executing job directly for active institution sends mail; failed() logs only IDs (never email address).
    Mail::fake();
    $job = new DeliverNotificationEmailJob(
        tenantId: $institution->id,
        recipientEmail: 'familia@example.com',
        recipientName: 'María Pérez',
        recipientAccountId: 42,
        category: 'report_card',
        title: 'Boleta disponible',
        bodyText: 'Disponible en el plantel.',
        actionUrl: 'https://not-mail-test.localhost/notificaciones',
    );
    app()->call([$job, 'handle']);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('familia@example.com'));

    Log::spy();
    $job->failed(new RuntimeException('SMTP down'));
    Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context): bool {
        return $message === 'Notification email delivery failed.'
            && ! isset($context['email'])
            && ! in_array('familia@example.com', $context, true)
            && $context['recipient_account_id'] === 42;
    });

    // Deactivating institution causes RunInInstitution middleware to discard without sending mail (RSP-R08.5).
    Mail::fake();
    DB::table('institutions')->where('id', $institution->id)->update(['status' => 'inactive']);
    $middleware = $job->middleware()[0];
    $called = false;
    $middleware->handle($job, function () use (&$called) {
        $called = true;
    });
    expect($called)->toBeFalse();
    Mail::assertNothingSent();
});
