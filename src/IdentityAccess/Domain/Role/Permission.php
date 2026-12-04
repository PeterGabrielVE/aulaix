<?php

declare(strict_types=1);

namespace AulaX\IdentityAccess\Domain\Role;

enum Permission: string
{
    case ManageUsers = 'gestionar-usuarios';
    case ManageRoles = 'gestionar-roles';
    case ViewStudents = 'ver-estudiantes';
    case ManageGrades = 'gestionar-calificaciones';
    case ViewGrades = 'ver-calificaciones';
    case ViewAuditLog = 'ver-bitacora';

    /** SPEC-007 CAL-R06: the school year and its terms. */
    case ManageCalendar = 'gestionar-calendario';

    /** SPEC-006 INS-R05: the institution's own data, type, levels, logo and signatures. */
    case ManageInstitution = 'gestionar-plantel';

    /** SPEC-006 INS-R05.3: seeing them, without the signatures. */
    case ViewInstitution = 'ver-plantel';

    /** SPEC-009 EST-R09: registering, editing, withdrawing and transferring students, and their guardians. */
    case ManageStudents = 'gestionar-estudiantes';

    /** SPEC-008 EAC-R10: sections, curriculum and who teaches, guides and coordinates. */
    case ManageStructure = 'gestionar-estructura';

    /** SPEC-008 EAC-R08.1: seeing that structure. */
    case ViewStructure = 'ver-estructura';

    /** SPEC-010 MAT-R11: enrolling, moving and annulling enrollments; granted to other members person by person (MAT-R11.3). */
    case ManageEnrollments = 'gestionar-inscripciones';

    /** SPEC-010 MAT-R11.5: the directive who approves an age exception, a change of grade or a late annulment. */
    case ApproveEnrollmentExceptions = 'aprobar-excepciones-inscripcion';

    /** SPEC-007 CAL-R05.2: grades of a closed term. Granted person by person, never by a base role (CAL-R05.4). */
    case EditClosedTermGrades = 'editar-notas-lapso-cerrado';

    /** SPEC-012 DOC-R08.1: issuing, listing, re-downloading and voiding institution documents. */
    case IssueDocuments = 'emitir-documentos';

    /** SPEC-018 ASI-R08.1: recording and viewing attendance in open terms within scope. */
    case RecordAttendance = 'registrar-asistencia';

    /** SPEC-018 ASI-R08.1: justifying absences, correcting closed terms and reviewing alerts within scope. */
    case ManageAttendance = 'gestionar-asistencia';

    /** SPEC-019 NOT-R07.1: creating and managing formal guardian summons within scope. */
    case CreateSummons = 'crear-citaciones';

    /** SPEC-019 NOT-R07.1: sending school-wide or scoped announcements to guardians/teachers. */
    case SendAnnouncements = 'enviar-comunicados';

    /** SPEC-021 AIA-R07.1: accessing the AI assistant workspace and scoped drafting/analytics tools. */
    case UseAiAssistant = 'usar-asistente-ia';

    /** SPEC-022 PAG-R01.2: managing fee concepts, scholarships, charges, payments, reconciliation and reminders. */
    case ManageBilling = 'gestionar-pagos';

    /** SPEC-022 PAG-R01.2: read-only access to billing dashboard, student accounts and receipts. */
    case ViewBilling = 'ver-pagos';
}
