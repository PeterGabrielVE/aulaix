<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notifications\CancelSummonsRequest;
use App\Http\Requests\Notifications\CloseSummonsRequest;
use App\Http\Requests\Notifications\CreateSummonsRequest;
use App\Http\Requests\Notifications\RequestSummonsRescheduleRequest;
use App\Http\Requests\Notifications\RescheduleSummonsRequest;
use AulaX\Notifications\Application\Summons\CancelSummonsCommand;
use AulaX\Notifications\Application\Summons\CancelSummonsHandler;
use AulaX\Notifications\Application\Summons\CloseSummonsCommand;
use AulaX\Notifications\Application\Summons\CloseSummonsHandler;
use AulaX\Notifications\Application\Summons\ConfirmSummonsHandler;
use AulaX\Notifications\Application\Summons\CreateSummonsCommand;
use AulaX\Notifications\Application\Summons\CreateSummonsHandler;
use AulaX\Notifications\Application\Summons\ListSummonsQuery;
use AulaX\Notifications\Application\Summons\RequestSummonsRescheduleCommand;
use AulaX\Notifications\Application\Summons\RequestSummonsRescheduleHandler;
use AulaX\Notifications\Application\Summons\RescheduleSummonsCommand;
use AulaX\Notifications\Application\Summons\RescheduleSummonsHandler;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HTTP adapter for guardian summons lifecycle (SPEC-019 F2-06, NOT-R04, NOT-R05).
 */
class SummonsController extends Controller
{
    public function index(Request $request, ListSummonsQuery $listSummons): Response
    {
        $status = $request->string('status')->trim()->toString();
        $board = $listSummons($status !== '' ? $status : null);

        return Inertia::render('Summons/Index', [
            'board' => [
                'items' => $board->items,
                'canCreate' => $board->canCreate,
                'isGuardian' => $board->isGuardian,
                'statusFilter' => $board->statusFilter,
                'reasonOptions' => $board->reasonOptions,
                'statusOptions' => $board->statusOptions,
            ],
        ]);
    }

    public function store(CreateSummonsRequest $request, CreateSummonsHandler $handler): RedirectResponse
    {
        $data = $request->validated();

        $handler(new CreateSummonsCommand(
            studentId: (int) $data['student_id'],
            scheduledAt: new DateTimeImmutable((string) $data['scheduled_at']),
            location: (string) $data['location'],
            reasonCategory: (string) $data['reason_category'],
            detail: (string) $data['detail'],
        ));

        return back()->with('success', 'Citación registrada y notificada al representante legal.');
    }

    public function reschedule(
        int $summons,
        RescheduleSummonsRequest $request,
        RescheduleSummonsHandler $handler,
    ): RedirectResponse {
        $data = $request->validated();

        $handler(new RescheduleSummonsCommand(
            summonsId: $summons,
            newScheduledAt: new DateTimeImmutable((string) $data['scheduled_at']),
            newLocation: isset($data['location']) ? (string) $data['location'] : null,
            reason: (string) $data['reason'],
        ));

        return back()->with('success', 'Citación reprogramada y notificada.');
    }

    public function close(
        int $summons,
        CloseSummonsRequest $request,
        CloseSummonsHandler $handler,
    ): RedirectResponse {
        $data = $request->validated();

        $handler(new CloseSummonsCommand(
            summonsId: $summons,
            outcome: (string) $data['outcome'],
            outcomeNotes: isset($data['outcome_notes']) ? (string) $data['outcome_notes'] : null,
        ));

        return back()->with('success', 'Citación cerrada.');
    }

    public function cancel(
        int $summons,
        CancelSummonsRequest $request,
        CancelSummonsHandler $handler,
    ): RedirectResponse {
        $data = $request->validated();

        $handler(new CancelSummonsCommand(
            summonsId: $summons,
            reason: (string) $data['reason'],
        ));

        return back()->with('success', 'Citación cancelada y notificada.');
    }

    public function confirm(int $summons, ConfirmSummonsHandler $handler): RedirectResponse
    {
        $handler($summons);

        return back()->with('success', 'Asistencia confirmada.');
    }

    public function requestReschedule(
        int $summons,
        RequestSummonsRescheduleRequest $request,
        RequestSummonsRescheduleHandler $handler,
    ): RedirectResponse {
        $handler(new RequestSummonsRescheduleCommand(
            summonsId: $summons,
            note: (string) $request->validated('note'),
        ));

        return back()->with('success', 'Solicitud de reprogramación enviada.');
    }
}
