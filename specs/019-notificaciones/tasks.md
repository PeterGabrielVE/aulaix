---
spec: 019-notificaciones
estado: implementando
fecha: 2026-12-01
aprobada: 2026-12-01
diseño: design.md
adr: ../adr/0017-notificaciones-por-extension-y-correo-en-cola.md
---

# Tareas — Notificaciones internas, correo y citaciones

Reglas:

- Una tarea = un cambio pequeño, revisable y que deja la suite en verde.
- Cada tarea cita los criterios que cubre y el test que la verifica.
- Orden de dentro hacia fuera: dominio → infraestructura/datos/extensiones →
  aplicación → adaptadores de entrada.
- TDD (Q-02): primero el test en rojo.
- Marca `[x]` al terminar y añade el test a la matriz de `requirements.md`.

---

## PR A — Permisos, dominio, esquema RLS, correo en cola y puntos de extensión

- [x] **T-01** — Permisos `crear-citaciones` y `enviar-comunicados`: añadir
  `Permission::CreateSummons` y `Permission::SendAnnouncements` en
  `src/IdentityAccess/Domain/Role/Permission.php`, asignarlos en
  `BaseRole.php` (`crear-citaciones` a Administrador, Director, Coordinador y
  Docente; `enviar-comunicados` a Administrador, Director y Coordinador) y
  crear la migración idempotente
  `2026_11_30_000003_add_notification_permissions_to_existing_institutions.php`
  con `up()` y `down()` verificados.
  - Criterios: NOT-R07.1
  - Test: `tests/Feature/Notifications/Infrastructure/GrantNotificationPermissionsMigrationTest.php` › «grants crear-citaciones and enviar-comunicados to existing institutions and rolls back cleanly»
  - Hecho cuando: planteles nuevos y existentes conceden ambos permisos y el
    rollback los retira limpiamente.

- [x] **T-02** — Capa de dominio pura en `src/Notifications/Domain/`:
  `NotificationId`, `SummonsId`, `AnnouncementId`, `NotificationCategory`,
  `NotificationMessage`, `NotificationPreferences`, `SummonsReason`,
  `SummonsStatus`, agregado `Summons` (máquina de estados estricta y bloqueo
  en estados finales), VO `AnnouncementAudience`, agregado `Announcement`
  (inmutable), servicio `NotificationScopePolicy` (citaciones por sección/grado/
  representado y comunicados por audiencia/grado), puertos de repositorio y
  `NotificationNotFound`.
  - Criterios: NOT-R01.3, NOT-R01.5, NOT-R02.3, NOT-R04.1, NOT-R04.2,
    NOT-R04.3, NOT-R04.5, NOT-R05.1, NOT-R05.3, NOT-R05.4, NOT-R05.5,
    NOT-R06.1, NOT-R06.2, NOT-R06.4, NOT-R07.1
  - Tests:
    - `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»
    - `tests/Unit/Notifications/Domain/AnnouncementAndPreferencesTest.php` › «validates announcement audiences and email preference rules by category»
    - `tests/Unit/Notifications/Domain/NotificationScopePolicyTest.php` › «enforces role and grade scope for summons, guardian responses and announcements»
  - Hecho cuando: todas las invariantes pasan sin Laravel y `LayersTest`
    confirma que `Notifications\Domain` es PHP puro.

- [x] **T-03** — Esquema PostgreSQL con RLS y persistencia (ADR 0017):
  migración `2026_11_30_000004_create_notification_tables.php`
  (`notifications`, `notification_preferences`, `summons`, `announcements` con
  `belongsToInstitution()`, `RowLevelSecurity::enable()`, constraints `CHECK`
  e índices de bandeja, fuente y `dedup_key`), modelos Eloquent, repositorios
  (`EloquentNotificationRepository` con inserción en bloque y cooldown de 7
  días, `EloquentNotificationPreferencesRepository`, `EloquentSummonsRepository`,
  `EloquentAnnouncementRepository`) y `EloquentInboxDirectory`.
  - Criterios: NOT-R01.2, NOT-R01.3, NOT-R03.3, NOT-R06.3, NOT-R07.4, NOT-NF02
  - Tests:
    - `tests/Feature/Notifications/Infrastructure/NotificationRepositoriesTest.php` › «persists notifications, preferences, summons and announcements with bulk insert, 7-day cooldown, check constraints and RLS»
    - `tests/Feature/TenantTableTest.php` (verifica automáticamente las 4 tablas)
  - Hecho cuando: las 4 tablas tienen RLS activa, los `CHECK` y el cooldown
    funcionan en Postgres real y `TenantTableTest` pasa.

- [x] **T-04** — Canal de correo asíncrono multi-tenant (ADR 0017): puerto
  `DeliveryChannel`, mailable `NotificationMail` (texto limpio + enlace al
  plantel, sin PDFs, sin notas ni datos médicos), `DeliverNotificationEmailJob`
  (`InstitutionJob` + `RunInInstitution` + `afterCommit()` + `$tries = 3` +
  logs solo con IDs) y adaptador `QueuedEmailDeliveryChannel`.
  - Criterios: NOT-R02.1, NOT-R02.2, NOT-R02.4, NOT-R02.5, NOT-R07.5,
    NOT-R07.6, NOT-NF03
  - Test: `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses»
  - Hecho cuando: los correos se encolan tras commit, respetan `RunInInstitution`,
    se descartan en planteles inactivos y no exponen datos sensibles.

- [x] **T-05** — Consultas públicas y puntos de extensión en módulos emisores
  (ADR 0012):
  - `IdentityAccess`: `ActiveMembersByRoleQuery` (`accountId`, `name`, `email`);
  - `Students`: `StudentGuardianContactsQuery` (contactos de representantes
    con filtro opcional `onlyLegal`, sin datos médicos);
  - `AcademicCalendar`: `TermTransitionHook` + `TermTransitionHooks` invocados
    en `CloseTermHandler` y `ReopenTermHandler`;
  - `Attendance`: `AttendanceRecordedHook` + `AttendanceRecordedHooks`
    invocado en `RecordAttendanceSessionHandler`;
  - `Documents`: `ReportCardIssuedHook` + `ReportCardIssuedHooks` invocado en
    `IssueTermReportHandler`, `IssueFinalReportHandler` e
    `IssueSectionBatchHandler`.
  - Criterios: NOT-R03.1, NOT-R03.2, NOT-R03.4, NOT-R03.5, NOT-R04.4, NOT-NF03
  - Test: `tests/Feature/Notifications/Infrastructure/NotificationSourceQueriesTest.php` › «resolves active members by role and legal guardian contacts without health data»
  - Hecho cuando: todas las consultas y puntos de extensión mantienen en verde
    los tests previos de `IdentityAccess`, `Students`, `AcademicCalendar`,
    `Attendance` y `Documents`.

- [x] **T-06** — Adaptadores de salida, `NotificationsServiceProvider` y
  blindaje arquitectónico: `GateNotificationPermissions`,
  `SchoolAudienceDirectory`, `SchoolAcademicScopeFacts`,
  `SchoolAttendanceRiskFacts`, registro en `bootstrap/providers.php`
  (etiquetando los 3 hooks en los puntos de extensión) y reglas en
  `tests/Architecture/LayersTest.php` (`the modules Notifications builds on
  never depend on it` y `only the provider of Notifications puts its reactions
  under the extension points`).
  - Criterios: NOT-R03.5, NOT-R07.1, NOT-NF03
  - Test: `tests/Architecture/LayersTest.php` › «the modules Notifications builds on never depend on it»
  - Hecho cuando: todos los puertos resuelven por DI y `LayersTest` pasa en
    verde.

---

## PR B — Casos de uso de aplicación y disparadores automáticos

- [ ] **T-07** — Servicio de despacho, bandeja y preferencias:
  `NotificationAccess`, `NotificationAudit`, `DispatchNotificationService`
  (deduplicación por cuenta/correo, inserción en bloque para cuentas activas y
  encolado de correos según preferencias), `UnreadNotificationCountQuery`,
  `ListInboxNotificationsQuery`, `MarkNotificationReadHandler`,
  `MarkAllNotificationsReadHandler`, `GetNotificationPreferencesQuery` y
  `UpdateNotificationPreferencesHandler` (con fixtures en memoria en
  `tests/Fixtures/Notifications/`).
  - Criterios: NOT-R01.1, NOT-R01.2, NOT-R01.3, NOT-R01.4, NOT-R01.5,
    NOT-R02.1, NOT-R02.3, NOT-R02.4, NOT-R02.5, NOT-R06.5, NOT-NF03
  - Test: `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»
  - Hecho cuando: bandeja, propiedad, deduplicación y preferencias pasan en
    memoria.

- [ ] **T-08** — Casos de uso de citaciones (`F2-06`):
  `CreateSummonsHandler`, `RescheduleSummonsHandler`, `ConfirmSummonsHandler`,
  `RequestSummonsRescheduleHandler`, `CloseSummonsHandler`,
  `CancelSummonsHandler` y `ListSummonsQuery`.
  - Criterios: NOT-R04.1, NOT-R04.2, NOT-R04.3, NOT-R04.4, NOT-R04.5,
    NOT-R05.1, NOT-R05.2, NOT-R05.3, NOT-R05.4, NOT-R05.5, NOT-R07.3, NOT-NF03
  - Test: `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»
  - Hecho cuando: todo el ciclo de citaciones, validaciones y auditoría pasan
    en memoria.

- [ ] **T-09** — Casos de uso de comunicados (`F2-05`):
  `SendAnnouncementHandler` (audiencias, alcance de Coordinador, inmutabilidad,
  deduplicación y auditoría a nivel de comunicado) y `ListAnnouncementsQuery`
  (con conteo de destinatarios y lecturas).
  - Criterios: NOT-R06.1, NOT-R06.2, NOT-R06.3, NOT-R06.4, NOT-R06.5,
    NOT-R07.3, NOT-NF03
  - Test: `tests/Unit/Notifications/Application/SendAnnouncementTest.php` › «sends immutable announcements within role scope, deduplicates recipients and tracks read counts»
  - Hecho cuando: envío, alcance, deduplicación y métricas de lectura pasan en
    memoria.

- [ ] **T-10** — Disparadores automáticos (ADR 0012 / ADR 0017):
  `NotifyOnTermTransition`, `NotifyOnAttendanceRisk` (enfriamiento de 7 días
  por estudiante y lapso, fallback a Dirección cuando no hay Coordinador) y
  `NotifyOnReportCardIssued` (sin adjunto PDF ni notas), con tests unitarios y
  de integración de extremo a extremo.
  - Criterios: NOT-R02.4, NOT-R03.1, NOT-R03.2, NOT-R03.3, NOT-R03.4, NOT-R03.5
  - Tests:
    - `tests/Unit/Notifications/Application/AutomaticTriggersTest.php` › «triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance»
    - `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards»
  - Hecho cuando: los tres disparadores automáticos operan sin romper los
    tests existentes de `AcademicCalendar`, `Attendance` ni `Documents`.

---

## PR C — HTTP, barra superior, menú, UI Inertia, aislamiento RLS, rendimiento y cierre

- [ ] **T-11** — Controladores HTTP, FormRequests, rate limiting y menú
  (`NAV-R03`): `NotificationController`, `SummonsController`,
  `AnnouncementController`, FormRequests, rate limiter `announcements-send`
  (`10/min` por plantel+usuario) en `AppServiceProvider`, rutas en
  `routes/web.php`, registro en `MIGRATED_CONTROLLERS`, entradas
  `MenuEntry::Summons` y `MenuEntry::Announcements` en `Workspace` +
  `MenuCatalog` + `HandleInertiaRequests` (incluyendo `notifications.unreadCount`
  en la barra superior).
  - Criterios: NOT-R01.1, NOT-R01.2, NOT-R01.3, NOT-R01.4, NOT-R01.5,
    NOT-R02.3, NOT-R04.1, NOT-R04.2, NOT-R04.3, NOT-R04.4, NOT-R04.5,
    NOT-R05.1, NOT-R05.2, NOT-R05.3, NOT-R05.4, NOT-R05.5, NOT-R06.1,
    NOT-R06.2, NOT-R06.3, NOT-R06.4, NOT-R06.5, NOT-R07.1, NOT-R07.2,
    NOT-R07.3, NOT-R07.5, NOT-R07.6, NOT-NF01, NOT-NF03
  - Tests:
    - `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail»
    - `tests/Feature/Notifications/NotificationsPermissionsHttpTest.php` › «enforces permissions, role scope, rate limits, menu entries and inactive institution blocks»
    - `tests/Feature/Workspace/NavigationRouteParityTest.php` y `LayoutPropsTest.php`
  - Hecho cuando: rutas HTTP, matriz de permisos, rate limits y paridad del
    menú están en verde.

- [ ] **T-12** — Pantallas Inertia, indicador en barra superior y prueba de
  navegador:
  - `resources/js/Pages/Notifications/Index.vue` (bandeja paginada, filtro
    «Todas / No leídas», marcar leída / todas, preferencias de correo);
  - `resources/js/Pages/Summons/Index.vue` (listado, creación por personal,
    confirmación/reprogramación por representante, cierre con acuerdos y
    cancelación);
  - `resources/js/Pages/Announcements/Index.vue` (redacción por audiencia y
    roles, historial inmutable con conteo de lecturas);
  - campana + contador de no leídas en `resources/js/Layouts/AuthenticatedLayout.vue`;
  - `tests/Browser/NotificationsTest.php` (`axe-core` en 1280 px y 360 px).
  - Criterios: NOT-R01.1, NOT-R01.2, NOT-R01.3, NOT-R02.3, NOT-R04.1,
    NOT-R05.1, NOT-R06.1, NOT-R06.3, NOT-NF03, NOT-NF04
  - Test: `tests/Browser/NotificationsTest.php` › «renders inbox, summons and announcements without axe accessibility violations at desktop and 360px»
  - Hecho cuando: `npm run build` compila limpio y los tests HTTP/browser
    cubren la UI y accesibilidad.

- [ ] **T-13** — Aislamiento RLS (PostgreSQL + PgBouncer) y presupuestos de
  rendimiento:
  - añadir `'notifications'`, `'notification_preferences'`, `'summons'` y
    `'announcements'` a `TENANT_TABLES` en `tests/IsolationTestCase.php`;
  - `tests/Isolation/NotificationsIsolationTest.php` (aislamiento de las 4
    tablas en Postgres directo y `phpunit.pgbouncer.xml`, más descarte de
    correos en cola si el plantel está inactivo);
  - `tests/Feature/Notifications/NotificationsPerformanceTest.php`
    (`--group=perf`: bandeja + contador `< 100 ms`, comunicado a 200
    destinatarios `< 500 ms` con inserción en bloque sin N+1).
  - Criterios: NOT-R02.2, NOT-R07.4, NOT-R07.5, NOT-R07.6, NOT-NF01, NOT-NF02
  - Tests:
    - `tests/Isolation/NotificationsIsolationTest.php` › «isolates notifications, preferences, summons, announcements and queued emails across institutions under PostgreSQL and PgBouncer»
    - `tests/Feature/Notifications/NotificationsPerformanceTest.php` › «meets inbox latency and 200-recipient bulk announcement performance budgets»
  - Hecho cuando: aislamiento pasa en Postgres y PgBouncer y ambos
    presupuestos de rendimiento pasan holgadamente.

- [ ] **T-14** — Cierre documental, trazabilidad 40/40 y `/security-review`
  (`S-12`):
  - actualizar enmiendas cruzadas en `specs/002-identidad-acceso/requirements.md`
    (`IAM-R11.1`), `specs/013-layout-menu/requirements.md` (`NAV-R03`),
    `specs/007-anio-escolar/requirements.md`, `specs/012-documentos/requirements.md`
    y `specs/018-asistencia/requirements.md`;
  - completar las 40 filas de la matriz de trazabilidad en
    `specs/019-notificaciones/requirements.md`;
  - ejecutar `/security-review` (toca permisos, RLS, cola multi-tenant y envío
    de correos);
  - marcar `estado: implementada` en `requirements.md`, `design.md`,
    `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
  - Criterios: todos (`NOT-R01.1` – `NOT-R07.6`, `NOT-NF01` – `NOT-NF04`)
  - Test: `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php`
  - Hecho cuando: `SpecsTest` valida las 40/40 trazas y el checklist final
    está completo.

---

## Verificación final

- [ ] `php artisan test --compact` en verde (incluyendo `Notifications`, `AcademicCalendar`, `Attendance`, `Documents`, `Workspace`).
- [ ] Suite `--group=rls` en verde en PostgreSQL directo y bajo PgBouncer (`phpunit.pgbouncer.xml`).
- [ ] Suite `--group=perf` en verde (`NotificationsPerformanceTest`).
- [ ] `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php` en verde.
- [ ] `vendor/bin/pint --format agent` sin cambios pendientes y `npm run build` en verde.
- [ ] `migrate:fresh --force --seed && migrate:reset --force && migrate --force --seed` en verde.
- [ ] Matriz de trazabilidad completa (40/40 criterios).
- [ ] `/security-review` ejecutado y sin hallazgos críticos/altos/medios abiertos (S-12).
- [ ] `estado: implementada` actualizado en `requirements.md`, `design.md`, `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
