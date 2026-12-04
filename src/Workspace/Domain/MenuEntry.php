<?php

declare(strict_types=1);

namespace AulaX\Workspace\Domain;

/**
 * The one definition of the menu (NAV-R03): its entries in order, the group
 * of each and who sees it. An entry is shown exactly when its screen lets
 * the person in, so each condition mirrors that screen's route.
 */
enum MenuEntry: string
{
    case Home = 'home';
    case Calendar = 'calendar';
    case Structure = 'structure';
    case MyAssignments = 'my_assignments';
    case Grades = 'grades';
    case Attendance = 'attendance';
    case AiAssistant = 'ai_assistant';
    case Students = 'students';
    case Enrollments = 'enrollments';
    case Documents = 'documents';
    case Summons = 'summons';
    case Transfers = 'transfers';
    case Corrections = 'corrections';
    case MyStudents = 'my_students';
    case Institution = 'institution';
    case Announcements = 'announcements';
    case Billing = 'billing';
    case Users = 'users';
    case Audit = 'audit';

    private const string TEACHER = 'Docente';

    public function group(): ?MenuGroup
    {
        return match ($this) {
            self::Home => null,
            self::Calendar, self::Structure, self::MyAssignments, self::Grades, self::Attendance, self::AiAssistant => MenuGroup::Academic,
            self::Students, self::Enrollments, self::Documents, self::Summons, self::Transfers, self::Corrections, self::MyStudents => MenuGroup::Students,
            self::Institution, self::Announcements, self::Billing, self::Users, self::Audit => MenuGroup::Institution,
        };
    }

    public function isVisibleTo(Capabilities $capabilities): bool
    {
        return match ($this) {
            self::Home => true,
            self::Calendar => $capabilities->has('gestionar-calendario'),
            self::Structure => $capabilities->has('ver-estructura'),
            self::MyAssignments => $capabilities->hasRole(self::TEACHER),
            // SPEC-011: whoever grades or manages students; a Representante sees grades in its portal.
            self::Grades => $capabilities->has('gestionar-calificaciones') || $capabilities->has('gestionar-estudiantes'),
            self::Attendance => $capabilities->has('registrar-asistencia') || $capabilities->has('gestionar-asistencia'),
            self::AiAssistant => $capabilities->has('usar-asistente-ia'),
            self::Students, self::Enrollments => $capabilities->has('ver-estudiantes'),
            self::Documents => $capabilities->has('emitir-documentos'),
            self::Summons => $capabilities->has('crear-citaciones') || $capabilities->isGuardian,
            self::Transfers, self::Corrections => $capabilities->has('gestionar-estudiantes'),
            self::MyStudents => $capabilities->isGuardian,
            self::Institution => $capabilities->has('ver-plantel'),
            self::Announcements => $capabilities->has('enviar-comunicados'),
            self::Billing => $capabilities->billingEnabled && ($capabilities->has('ver-pagos') || $capabilities->has('gestionar-pagos')),
            self::Users => $capabilities->has('gestionar-usuarios'),
            self::Audit => $capabilities->has('ver-bitacora'),
        };
    }
}
