<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notifications\SendAnnouncementRequest;
use AulaX\Notifications\Application\Announcements\ListAnnouncementsQuery;
use AulaX\Notifications\Application\Announcements\SendAnnouncementCommand;
use AulaX\Notifications\Application\Announcements\SendAnnouncementHandler;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HTTP adapter for immutable institutional announcements (SPEC-019 F2-05, NOT-R06).
 */
class AnnouncementController extends Controller
{
    public function index(ListAnnouncementsQuery $listAnnouncements): Response
    {
        $view = $listAnnouncements();

        return Inertia::render('Announcements/Index', [
            'announcements' => [
                'items' => $view->items,
                'canTargetInstitutionWide' => $view->canTargetInstitutionWide,
                'allowedGrades' => $view->allowedGrades,
                'allowedSections' => $view->allowedSections,
            ],
        ]);
    }

    public function store(SendAnnouncementRequest $request, SendAnnouncementHandler $handler): RedirectResponse
    {
        $data = $request->validated();

        $handler(new SendAnnouncementCommand(
            title: (string) $data['title'],
            body: (string) $data['body'],
            audienceType: (string) $data['audience_type'],
            targetRoles: (string) $data['target_roles'],
            audienceLevel: isset($data['audience_level']) ? (string) $data['audience_level'] : null,
            audienceGrade: isset($data['audience_grade']) ? (string) $data['audience_grade'] : null,
            audienceSectionId: isset($data['audience_section_id']) ? (int) $data['audience_section_id'] : null,
        ));

        return back()->with('success', 'Comunicado enviado.');
    }
}
