---
spec: 019-notificaciones
estado: implementada
fecha: 2026-11-30
aprobada: 2026-12-01
requisitos: requirements.md
adr: ../adr/0017-notificaciones-por-extension-y-correo-en-cola.md
---

# Diseño — Notificaciones internas, correo y citaciones

## Resumen

Se crea el módulo hexagonal `Notifications` en `src/Notifications/` para
gestionar la bandeja interna en la barra superior, las preferencias y el
despacho asíncrono de correo electrónico multi-tenant (`InstitutionJob` +
`RunInInstitution` + `afterCommit()`), los disparadores automáticos
desacoplados (ADR 0012 / ADR 0017) desde `AcademicCalendar`, `Attendance` y
`Documents`, el ciclo completo de citaciones a representantes (`F2-06`) y los
comunicados inmutables por audiencia (`F2-05`). Se añaden los permisos
`crear-citaciones` y `enviar-comunicados` en `IdentityAccess`, las entradas
«Citaciones» y «Comunicados» en `Workspace` y el contador de no leídas en
`HandleInertiaRequests` + `AuthenticatedLayout.vue`.

## Módulo y capas

```
src/Notifications/
├── Domain/
│   ├── NotificationId.php               # VO bigint (C-04)
│   ├── SummonsId.php                    # VO bigint (C-04)
│   ├── AnnouncementId.php               # VO bigint (C-04)
│   ├── NotificationCategory.php         # Enum: calendar | attendance | report_card | summons | announcement
│   ├── NotificationMessage.php          # Entidad de notificación interna (título <=150, cuerpo <=2000, link opcional)
│   ├── NotificationPreferences.php      # Entidad preferencias de correo por cuenta y plantel
│   ├── SummonsReason.php                # Enum: academic | attendance | conduct | administrative | other
│   ├── SummonsStatus.php                # Enum: pending | confirmed | attended | no_show | cancelled
│   ├── Summons.php                      # Agregado raíz (crear, confirmar, pedir reprogramación, reprogramar, cerrar, cancelar)
│   ├── AnnouncementAudience.php         # VO audiencia (institution | level | grade | section + target_roles)
│   ├── Announcement.php                 # Agregado inmutable de comunicado enviado
│   ├── NotificationScopePolicy.php      # Servicio de dominio: alcance de citaciones y comunicados por rol (S-04)
│   ├── NotificationRepository.php       # Puerto persistencia de notificaciones + inserción en bloque + cooldown
│   ├── NotificationPreferencesRepository.php
│   ├── SummonsRepository.php
│   ├── AnnouncementRepository.php
│   └── NotificationNotFound.php         # ResourceNotFound
├── Application/
│   ├── NotificationAccess.php           # Resuelve actor y aplica NotificationScopePolicy
│   ├── NotificationAudit.php            # Traduce citaciones y comunicados a AuditEvent (SPEC-005)
│   ├── Dispatch/
│   │   ├── Recipient.php                # DTO destinatario deduplicado (?accountId, ?email, name)
│   │   ├── DispatchNotificationService.php # Persiste notificaciones internas en bloque + encola correos respetando preferencias
│   ├── Port/
│   │   ├── NotificationPermissions.php  # Permisos y rol del actor HTTP
│   │   ├── DeliveryChannel.php          # Puerto extensible de canales externos (email hoy; WhatsApp en F6-06)
│   │   ├── InboxDirectory.php           # CQRS ligero: bandeja paginada, contador no leídas y lectura de comunicados
│   │   ├── AudienceDirectory.php        # Resuelve destinatarios (personal por rol, representantes de estudiante/audiencia)
│   │   ├── AcademicScopeFacts.php       # Secciones, niveles, grados coordinados, asignaciones docentes, año activo
│   │   └── AttendanceRiskFacts.php      # Consulta StudentAttendanceSummaryQuery para el disparador de riesgo < 75 %
│   ├── Inbox/
│   │   ├── UnreadNotificationCountQuery.php
│   │   ├── ListInboxNotificationsQuery.php
│   │   ├── MarkNotificationReadHandler.php
│   │   ├── MarkAllNotificationsReadHandler.php
│   │   ├── GetNotificationPreferencesQuery.php
│   │   └── UpdateNotificationPreferencesHandler.php
│   ├── Summons/
│   │   ├── CreateSummonsCommand.php / CreateSummonsHandler.php
│   │   ├── RescheduleSummonsCommand.php / RescheduleSummonsHandler.php
│   │   ├── ConfirmSummonsHandler.php
│   │   ├── RequestSummonsRescheduleCommand.php / RequestSummonsRescheduleHandler.php
│   │   ├── CloseSummonsCommand.php / CloseSummonsHandler.php
│   │   ├── CancelSummonsCommand.php / CancelSummonsHandler.php
│   │   └── ListSummonsQuery.php
│   ├── Announcements/
│   │   ├── SendAnnouncementCommand.php / SendAnnouncementHandler.php
│   │   └── ListAnnouncementsQuery.php
│   └── Hooks/
│       ├── NotifyOnTermTransition.php   # Implementa AcademicCalendar\Application\Port\TermTransitionHook
│       ├── NotifyOnAttendanceRisk.php   # Implementa Attendance\Application\Port\AttendanceRecordedHook
│       └── NotifyOnReportCardIssued.php # Implementa Documents\Application\Port\ReportCardIssuedHook
└── Infrastructure/
    ├── NotificationsServiceProvider.php # Registra enlaces y etiqueta los 3 hooks (ADR 0012)
    ├── Persistence/
    │   ├── NotificationModel.php
    │   ├── NotificationPreferenceModel.php
    │   ├── SummonsModel.php
    │   ├── AnnouncementModel.php
    │   ├── EloquentNotificationRepository.php
    │   ├── EloquentNotificationPreferencesRepository.php
    │   ├── EloquentSummonsRepository.php
    │   ├── EloquentAnnouncementRepository.php
    │   └── EloquentInboxDirectory.php
    ├── Mail/
    │   ├── NotificationMail.php         # Mailable texto limpio + enlace al plantel (sin PDF ni datos médicos)
    │   ├── DeliverNotificationEmailJob.php # InstitutionJob + RunInInstitution + afterCommit() + $tries = 3
    │   └── QueuedEmailDeliveryChannel.php  # Implementa DeliveryChannel
    ├── GateNotificationPermissions.php
    ├── SchoolAudienceDirectory.php      # Usa IdentityAccess, Students, Enrollment, AcademicStructure\Application (A-06)
    ├── SchoolAcademicScopeFacts.php     # Usa AcademicCalendar & AcademicStructure\Application
    └── SchoolAttendanceRiskFacts.php    # Usa Attendance\Application\Summary\StudentAttendanceSummaryQuery
```

### Puntos de extensión en módulos emisores (ADR 0012, dirección estricta `A-06`)

1. **`AcademicCalendar`:** `TermTransitionHook` (`TAG = 'calendar.term_transition_hook'`) + `TermTransitionHooks`, invocado en `CloseTermHandler` y `ReopenTermHandler`.
2. **`Attendance`:** `AttendanceRecordedHook` (`TAG = 'attendance.recorded_hook'`) + `AttendanceRecordedHooks`, invocado en `RecordAttendanceSessionHandler`.
3. **`Documents`:** `ReportCardIssuedHook` (`TAG = 'documents.report_card_issued_hook'`) + `ReportCardIssuedHooks`, invocado en `IssueTermReportHandler`, `IssueFinalReportHandler` e `IssueSectionBatchHandler`.
4. **Consultas públicas mínimas en módulos existentes (`A-06`):**
   - `IdentityAccess`: `ActiveMembersByRoleQuery` en `src/IdentityAccess/Application/Members/` devolviendo `(accountId, name, email)` de miembros activos filtrados por roles base (p. ej. `['Docente', 'Coordinador']` o `['Director', 'Administrador']`).
   - `Students`: `StudentGuardianContactsQuery` en `src/Students/Application/` devolviendo los contactos de representantes (y opcionalmente solo representantes legales para citaciones) de uno o varios `student_id` (`guardianId`, `accountId`, `name`, `email`, `isLegal`), sin exponer datos médicos.

## Modelo de dominio

| Elemento | Tipo | Invariantes / responsabilidad |
|----------|------|-------------------------------|
| `Summons` | Agregado raíz | Constructor privado + `Summons::create(...)` y `reconstitute(...)`. Valida: fecha futura (`scheduledAt > now`), `location` 1–150 chars, `detail` 1–500 chars. Transiciones estrictas: `confirm()` solo desde `pending`; `requestReschedule(note 1–300)` solo desde `pending`; `reschedule(newDate > now, location?, reason 1–300)` solo desde `pending|confirmed` (vuelve a `pending` y limpia solicitud de reprogramación); `close(attended|no_show, outcomeNotes 0–1000)` solo desde `pending|confirmed`; `cancel(reason 1–300)` solo desde `pending|confirmed`. Estados finales (`attended`, `no_show`, `cancelled`) son inmutables (`NOT-R05.5`). |
| `Announcement` | Agregado raíz | Inmutable tras creación (`Announcement::create(...)`). Valida: `title` 1–150 chars, `body` 1–2000 chars, coherencia de `AnnouncementAudience` (`level` requiere código de nivel, `grade` código de grado, `section` ID de sección). |
| `NotificationMessage` | Entidad | Valida `title` 1–150 chars, `body` 1–2000 chars, `category` válida, `markRead(now)` idempotente. |
| `NotificationPreferences` | Entidad | `emailAnnouncements` y `emailAcademic` (ambos `true` por defecto). Método `allowsEmailFor(NotificationCategory)`: `Summons` siempre permite correo (citación formal); `Announcement` consulta `emailAnnouncements`; `Calendar`/`Attendance`/`ReportCard` consultan `emailAcademic`. |
| `NotificationScopePolicy` | Servicio de dominio | Reglas de autorización fina (`S-04`): (a) crear/reprogramar/cerrar/cancelar citaciones (Admin/Director todo; Coordinador sus grados; Docente secciones donde guía o dicta; emisor sobre sus propias citaciones); (b) responder citaciones (solo Representante vinculado al estudiante); (c) enviar comunicados (Admin/Director cualquier audiencia; Coordinador únicamente `grade` o `section` dentro de sus grados coordinados). |

## Casos de uso (Application)

| Caso de uso | Entrada | Salida | Criterios |
|-------------|---------|--------|-----------|
| `UnreadNotificationCountQuery` | `(accountId)` | `int` | NOT-R01.1, NOT-NF02 |
| `ListInboxNotificationsQuery` | `(accountId, onlyUnread, page)` | `InboxPageView` | NOT-R01.2, R01.5, NOT-NF02, NF03 |
| `MarkNotificationReadHandler` | `(notificationId, accountId)` | `void` | NOT-R01.3, R01.4 |
| `MarkAllNotificationsReadHandler` | `(accountId)` | `int` | NOT-R01.3 |
| `GetNotificationPreferencesQuery` / `UpdateNotificationPreferencesHandler` | `(accountId, emailAnnouncements, emailAcademic)` | `PreferencesView` | NOT-R02.3 |
| `DispatchNotificationService` | `(category, title, body, actionUrl, recipients, source?, dedupKey?)` | `DispatchResult` | NOT-R02.1, R02.2, R02.4, R02.5, R06.5, NOT-NF02, NF03 |
| `NotifyOnTermTransition` (Hook) | `(schoolYearId, yearName, term, action)` | `void` | NOT-R03.1, R03.5 |
| `NotifyOnAttendanceRisk` (Hook) | `(schoolYearId, term, sectionId, gradeCode, studentIds)` | `void` | NOT-R03.2, R03.3, R03.5 |
| `NotifyOnReportCardIssued` (Hook) | `(studentId, schoolYearId, term?, periodLabel)` | `void` | NOT-R02.4, R03.4, R03.5 |
| `CreateSummonsHandler` | `CreateSummonsCommand` | `SummonsId` | NOT-R04.1, R04.2, R04.3, R04.4, R07.3, R07.4, R07.6 |
| `RescheduleSummonsHandler` | `RescheduleSummonsCommand` | `void` | NOT-R04.5, R05.5, R07.3 |
| `ConfirmSummonsHandler` / `RequestSummonsRescheduleHandler` | `(summonsId, note?)` | `void` | NOT-R05.1, R05.2, R05.5 |
| `CloseSummonsHandler` / `CancelSummonsHandler` | `(summonsId, outcome/reason)` | `void` | NOT-R05.3, R05.4, R05.5, R07.3 |
| `ListSummonsQuery` | `(status?, page?)` | `SummonsBoardView` | NOT-R04.3, R05.1, R05.2, NOT-NF03 |
| `SendAnnouncementHandler` | `SendAnnouncementCommand` | `AnnouncementId` | NOT-R06.1, R06.2, R06.4, R06.5, R07.3, R07.4, R07.6, NOT-NF02 |
| `ListAnnouncementsQuery` | `(page?)` | `AnnouncementsListView` | NOT-R06.2, R06.3, NOT-NF03 |

## Puertos y adaptadores

| Puerto (interfaz) | Capa | Adaptador | Notas |
|-------------------|------|-----------|-------|
| `NotificationRepository`, `NotificationPreferencesRepository`, `SummonsRepository`, `AnnouncementRepository` | Domain | `Eloquent*Repository` | Persistencia bajo RLS + inserción en bloque de notificaciones. |
| `InboxDirectory` | Application | `EloquentInboxDirectory` | Lectura paginada, contador no leídas y agregación `COUNT(*) FILTER (WHERE read_at IS NOT NULL)` para comunicados. |
| `DeliveryChannel` | Application | `QueuedEmailDeliveryChannel` | Despacha `DeliverNotificationEmailJob` (`InstitutionJob` + `RunInInstitution` + `afterCommit()`); extensible a WhatsApp (`F6-06`). |
| `NotificationPermissions` | Application | `GateNotificationPermissions` | `crear-citaciones`, `enviar-comunicados`, rol directivo/coordinador/representante. |
| `AudienceDirectory` | Application | `SchoolAudienceDirectory` | Compone `ActiveMembersByRoleQuery`, `StudentGuardianContactsQuery`, `Enrollment` y `AcademicStructure` (A-06). |
| `AcademicScopeFacts` | Application | `SchoolAcademicScopeFacts` | Años, secciones, grados coordinados y asignaciones docentes. |
| `AttendanceRiskFacts` | Application | `SchoolAttendanceRiskFacts` | Consume `StudentAttendanceSummaryQuery::forStudents()`. |

## Adaptadores de entrada (`app/`)

Todas las rutas viven dentro del grupo de subdominio de plantel con
`['tenant', 'auth', 'membership.active']` y `whereNumber(...)`:

| Ruta | Método | Nombre | Middleware adicional | Controlador | Caso de uso |
|------|--------|--------|----------------------|-------------|-------------|
| `/notificaciones` | GET | `notifications.index` | — (todo miembro activo) | `NotificationController::index` | `ListInboxNotificationsQuery` + `GetNotificationPreferencesQuery` |
| `/notificaciones/{notification}/leer` | POST | `notifications.read` | `throttle:60,1` | `NotificationController::markRead` | `MarkNotificationReadHandler` |
| `/notificaciones/leer-todas` | POST | `notifications.read-all` | `throttle:30,1` | `NotificationController::markAllRead` | `MarkAllNotificationsReadHandler` |
| `/notificaciones/preferencias` | PUT | `notifications.preferences` | `throttle:30,1` | `NotificationController::updatePreferences` | `UpdateNotificationPreferencesHandler` |
| `/citaciones` | GET | `summons.index` | — (política interna: `crear-citaciones` o Representante) | `SummonsController::index` | `ListSummonsQuery` |
| `/citaciones` | POST | `summons.store` | `permission:crear-citaciones`, `throttle:30,1` | `SummonsController::store` | `CreateSummonsHandler` |
| `/citaciones/{summons}/reprogramar` | POST | `summons.reschedule` | `permission:crear-citaciones`, `throttle:30,1` | `SummonsController::reschedule` | `RescheduleSummonsHandler` |
| `/citaciones/{summons}/cerrar` | POST | `summons.close` | `permission:crear-citaciones`, `throttle:30,1` | `SummonsController::close` | `CloseSummonsHandler` |
| `/citaciones/{summons}/cancelar` | POST | `summons.cancel` | `permission:crear-citaciones`, `throttle:30,1` | `SummonsController::cancel` | `CancelSummonsHandler` |
| `/citaciones/{summons}/confirmar` | POST | `summons.confirm` | `throttle:30,1` | `SummonsController::confirm` | `ConfirmSummonsHandler` |
| `/citaciones/{summons}/solicitar-reprogramacion` | POST | `summons.request-reschedule` | `throttle:30,1` | `SummonsController::requestReschedule` | `RequestSummonsRescheduleHandler` |
| `/comunicados` | GET | `announcements.index` | `permission:enviar-comunicados` | `AnnouncementController::index` | `ListAnnouncementsQuery` |
| `/comunicados` | POST | `announcements.store` | `permission:enviar-comunicados`, `throttle:announcements-send` (`10/min` por plantel+usuario) | `AnnouncementController::store` | `SendAnnouncementHandler` |

- `NotificationController`, `SummonsController` y `AnnouncementController` se
  registran en `MIGRATED_CONTROLLERS` (`LayersTest.php`, `A-05`).
- `Workspace`:
  - `MenuEntry::Summons = 'summons'` (grupo `Students`, visible si `crear-citaciones` o `$capabilities->isGuardian`);
  - `MenuEntry::Announcements = 'announcements'` (grupo `Institution`, visible si `enviar-comunicados`);
  - Barra superior (`HandleInertiaRequests` + `AuthenticatedLayout.vue`): acceso a `notifications.index` con contador `unreadCount` para todo miembro activo.

## Datos

### Migración 1 — Permisos (`2026_11_30_000003_add_notification_permissions_to_existing_institutions.php`)

- Crea `crear-citaciones` (Administrador, Director, Coordinador, Docente) y
  `enviar-comunicados` (Administrador, Director, Coordinador) en planteles
  existentes de forma idempotente y reversible en `down()`.

### Migración 2 — Tablas con RLS (`2026_11_30_000004_create_notification_tables.php`)

Cuatro tablas con `belongsToInstitution(index: false)` y
`RowLevelSecurity::enable(...)` (registradas en `TENANT_TABLES` de
`IsolationTestCase.php` y verificadas por `TenantTableTest`):

1. **`notifications`** (`category`, `title`, `body`, `action_url`,
   `source_type`, `source_id`, `dedup_key`, `read_at`) + `CHECK` de categoría
   + índices de bandeja, fuente y `dedup_key`.
2. **`notification_preferences`** (`account_id`, `email_announcements`,
   `email_academic`) + `UNIQUE (institution_id, account_id)`.
3. **`summons`** (`student_id`, `school_year_id`, `section_id`, `grade_code`,
   `created_by`, `scheduled_at`, `location`, `reason_category`, `detail`,
   `status`, campos de confirmación/reprogramación/cierre/cancelación) +
   `CHECK` de `reason_category`, `status` y `cancel_reason` obligatorio al
   cancelar.
4. **`announcements`** (`author_account_id`, `title`, `body`,
   `audience_type`, `audience_level`, `audience_grade`,
   `audience_section_id`, `target_roles`, `recipient_count`,
   `account_recipient_count`, `sent_at`) + `CHECK` de `audience_type` y
   `target_roles`.

## Patrones aplicados

| Patrón | Fuerza que resuelve (C-05) |
|--------|----------------------------|
| **Extension Points (ADR 0012)** | Conecta `AcademicCalendar`, `Attendance` y `Documents` con `Notifications` sin dependencias circulares (`A-06`). |
| **Aggregates (`Summons`, `Announcement`)** | Protege las transiciones irreversibles de citaciones y la inmutabilidad de comunicados enviados. |
| **Domain Service (`NotificationScopePolicy`)** | Centraliza el alcance por rol/grado/sección/vínculo familiar (S-04). |
| **Ports & Adapters (`DeliveryChannel`, `AudienceDirectory`)** | Desacopla el despacho de correo asíncrono multi-tenant y deja el punto exacto para WhatsApp (`F6-06`). |
| **CQRS ligero (`InboxDirectory`)** | Bandeja paginada, contador de barra superior y conteo de lecturas de comunicados con una consulta SQL indexada (`NOT-NF02`). |

## Modelo de amenazas (STRIDE)

| Amenaza | Vector | Mitigación | Verificado por |
|---------|--------|------------|----------------|
| **S**poofing | Usuario envía `institution_id` o `recipient_account_id` ajeno al marcar leída una notificación o responder una citación. | `institution_id` sale solo del subdominio/RLS (`S-02`); `accountId` sale del usuario autenticado (`auth`); verificación estricta de propiedad y vínculo familiar (`NOT-R01.4`, `NOT-R05.2`). | `NotificationsIsolationTest`, `NotificationsHttpTest` |
| **T**ampering | Alterar un comunicado ya enviado, modificar una citación ya cerrada/cancelada o manipular estados vía POST. | Sin rutas de edición/borrado en comunicados (`NOT-R06.4`); máquina de estados estricta en agregado `Summons` + `CHECK` en PostgreSQL (`NOT-R05.5`). | `SummonsTest`, `NotificationsHttpTest` |
| **R**epudiation | Emisor o gestor niega haber citado, cancelado una citación o enviado un comunicado masivo. | Auditoría inmutable transaccional (SPEC-005) en creación, reprogramación, cierre, cancelación de citaciones y envío de comunicados (`NOT-R07.3`). | `SummonsHandlersTest`, `SendAnnouncementTest`, `NotificationsHttpTest` |
| **I**nformation disclosure | Fuga entre planteles en cola o bandeja; PDFs de boletas, notas detalladas o datos médicos enviados por correo; correos expuestos en logs; un representante lee citaciones de otro estudiante. | RLS en Postgres y PgBouncer; `RunInInstitution` en todo job (`RLT-R03.2`); correos sin adjuntos ni notas ni salud (`NOT-R02.4`, `NOT-NF03`); logs solo con IDs (`S-07`); alcance estricto por estudiante representado (`NOT-R05.2`). | `NotificationsIsolationTest` (Postgres + PgBouncer + Queue), `QueuedEmailDeliveryTest`, `NotificationsPermissionsHttpTest` |
| **D**enial of service | Tormenta de correos mediante comunicados repetidos, alertas repetidas de asistencia cada vez que se guarda lista, o N+1 al enviar a 200 personas. | Rate limiter `announcements-send` (`10/min` por plantel + usuario) y `throttle:30,1` en citaciones (`NOT-NF01`); enfriamiento de 7 días por `(estudiante, lapso)` (`NOT-R03.3`); inserción en bloque de notificaciones y correos en cola (`NOT-NF02`). | `NotificationsPerformanceTest`, `AutomaticTriggersTest`, `NotificationsPermissionsHttpTest` |
| **E**levation of privilege | Coordinador intenta enviar comunicado a `todo_el_plantel` o grado ajeno; Docente intenta citar a alumno fuera de sus secciones o enviar comunicados; Representante intenta crear citaciones; ejecución en plantel inactivo. | Doble capa `permission:` + `NotificationScopePolicy` (`S-04`); `ResolveTenant` + `RunInInstitution` bloquean planteles inactivos (`RSP-R08`, `NOT-R07.6`). | `NotificationScopePolicyTest`, `NotificationsPermissionsHttpTest`, `NotificationsIsolationTest` |

## Errores

| Excepción de dominio | HTTP | Mensaje al usuario |
|----------------------|------|--------------------|
| `AuthorizationDenied` | `403` | No tienes permiso para realizar esta acción. |
| `NotificationNotFound` (`ResourceNotFound`) | `404` | No se encontró el registro solicitado. |
| `BusinessRuleViolation` (fecha pasada en citación, sin representante legal, transición inválida sobre citación finalizada, audiencia incompleta, longitud fuera de rango) | `422` | Mensaje específico en el campo afectado (`scheduled_at`, `student_id`, `status`, `reason`, `audience_type`). |
| `ValidationException` (FormRequest) | `422` | Errores de validación de forma (`S-09`). |

## Estrategia de pruebas

- **Dominio (unit, `tests/Unit/Notifications/Domain/`):** `SummonsTest` (transiciones y bloqueos finales), `AnnouncementTest`, `NotificationPreferencesTest`, `NotificationScopePolicyTest`.
- **Aplicación (unit en memoria, `tests/Unit/Notifications/Application/`):** `InboxAndPreferencesTest`, `SummonsHandlersTest`, `SendAnnouncementTest` (deduplicación + alcance), `AutomaticTriggersTest` (cierre/reapertura lapso, alerta `< 75 %` + enfriamiento 7 días, emisión de boleta sin PDF).
- **Infraestructura (Postgres real, `tests/Feature/Notifications/Infrastructure/`):** `GrantNotificationPermissionsMigrationTest`, `NotificationRepositoriesTest` (RLS + `CHECK` + `dedup_key` + inserción en bloque), `QueuedEmailDeliveryTest` (`Queue::fake` / `Mail::fake`, `afterCommit()`, `RunInInstitution` descarta plantel inactivo y logs sin correo).
- **Feature HTTP, Aislamiento RLS, Rendimiento y Navegador:** `NotificationsHttpTest`, `NotificationsPermissionsHttpTest`, `NotificationsIsolationTest` (Postgres directo + PgBouncer), `NotificationsPerformanceTest` (`--group=perf`: bandeja `< 100 ms`, comunicado a 200 destinatarios `< 500 ms` sin N+1), `tests/Browser/NotificationsTest.php` (`axe-core` en 1280px y 360px).
- **Arquitectura (`LayersTest.php`):** `MIGRATED_CONTROLLERS`, `the modules Notifications builds on never depend on it`, `only the provider of Notifications puts its reactions under the extension points`.

## Decisiones y alternativas

Ver [ADR 0017](../adr/0017-notificaciones-por-extension-y-correo-en-cola.md).

## Riesgos y plan de rollback

### Riesgos

1. **Impacto en tests existentes de `LayoutPropsTest` y `NavigationRouteParityTest`:** al añadir `Summons` y `Announcements` al menú y `notifications.unreadCount` al prop compartido, se actualizarán las aserciones de paridad de menú en `Workspace`.
2. **Representantes sin cuenta en citaciones/comunicados:** un representante con email pero sin cuenta no tiene `recipient_account_id`; `DispatchNotificationService` debe separar limpiamente la creación de filas en `notifications` (solo cuentas activas) del despacho de correos (todas las direcciones válidas deduplicadas, respetando preferencias cuando exista cuenta).
3. **Emisión en lote de 40 boletas (`SPEC-012`):** `NotifyOnReportCardIssued` debe crear las notificaciones internas y encolar los correos sin degradar el presupuesto de 15 s de `DocumentPerformanceTest`.

### Plan de rollback

- Migraciones `2026_11_30_000003` y `2026_11_30_000004` son 100 % reversibles en `down()` (`dropIfExists` de las 4 tablas y remoción de los 2 permisos).
- Los 3 puntos de extensión en `AcademicCalendar`, `Attendance` y `Documents` son aditivos y sin efecto cuando no hay hooks registrados.
- Verificación obligatoria: `migrate:fresh --force --seed && migrate:reset --force && migrate --force --seed`.
