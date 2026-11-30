---
spec: 018-asistencia
estado: implementada
fecha: 2026-11-30
aprobada: 2026-11-30
implementada: 2026-11-30
diseño: design.md
adr: ../adr/0016-sesiones-de-asistencia-y-resumenes-cqrs.md
---

# Tareas — Asistencia de estudiantes

Reglas:

- Una tarea = un cambio pequeño, revisable y que deja la suite en verde.
- Cada tarea cita los criterios que cubre y el test que la verifica.
- Orden de dentro hacia fuera: dominio → infraestructura/datos → aplicación →
  adaptadores de entrada.
- TDD (Q-02): primero el test en rojo.
- Marca `[x]` al terminar y añade el test a la matriz de `requirements.md`.

---

## PR A — Permisos, dominio, esquema con RLS y puertos/adaptadores

- [x] **T-01** — Permisos `registrar-asistencia` y `gestionar-asistencia`:
  añadir `Permission::RecordAttendance` y `Permission::ManageAttendance` en
  `src/IdentityAccess/Domain/Role/Permission.php`, asignarlos en
  `BaseRole.php` (`registrar-asistencia` a Administrador, Director,
  Coordinador y Docente; `gestionar-asistencia` a Administrador, Director y
  Coordinador) y crear la migración de datos idempotente
  `2026_11_30_000001_add_attendance_permissions_to_existing_institutions.php`
  con `up()` y `down()` verificados.
  - Criterios: ASI-R08.1
  - Test: `tests/Feature/Attendance/Infrastructure/GrantAttendancePermissionsMigrationTest.php` › «grants registrar-asistencia and gestionar-asistencia to existing institutions and rolls back cleanly»
  - Hecho cuando: planteles nuevos (`RolePermissionSeeder`) y existentes
    (migración) reciben ambos permisos y `down()` revierte limpiamente.

- [x] **T-02** — Capa de dominio pura en `src/Attendance/Domain/`:
  `AttendanceSessionId`, `AttendanceRecordId`, `AttendanceStatus`,
  `AttendanceMode`, `AttendanceNote`, `JustificationReason`,
  `CorrectionReason`, `DateRange`, `AttendanceEntry`, agregado
  `AttendanceSession` (`record`, `reconstitute`, `updateEntries`,
  `justifyStudent`), VO `AttendanceSummary` (fórmula `(P + T + J) / Total × 100`
  y umbral `< 75.0 %`), servicio `AttendanceScopePolicy`, puerto
  `AttendanceSessionRepository` y `AttendanceNotFound`.
  - Criterios: ASI-R01.1, ASI-R01.2, ASI-R01.3, ASI-R02.2, ASI-R03.1,
    ASI-R03.2, ASI-R03.3, ASI-R04.2, ASI-R04.3, ASI-R05.1, ASI-R05.2,
    ASI-R05.3, ASI-R08.2, ASI-R08.3, ASI-R08.4
  - Tests:
    - `tests/Unit/Attendance/Domain/AttendanceSummaryTest.php` › «computes effective attendance percentage and flags risk strictly below 75 percent»
    - `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»
    - `tests/Unit/Attendance/Domain/AttendanceScopePolicyTest.php` › «enforces role and grade scope including read-only homeroom view for Media General guides»
    - `tests/Unit/Attendance/Domain/DateRangeTest.php` › «validates chronological order and enforces the 31-day maximum range»
  - Hecho cuando: todas las invariantes pasan sin Laravel y `LayersTest`
    confirma que `Attendance\Domain` es PHP puro.

- [x] **T-03** — Persistencia con RLS e índices parciales (ADR 0016):
  migración `2026_11_30_000002_create_attendance_tables.php`
  (`attendance_sessions` y `attendance_records` con `belongsToInstitution()`,
  `RowLevelSecurity::enable()`, índices únicos parciales `WHERE subject_id IS
  NULL` y `IS NOT NULL`, y restricciones `CHECK`), `AttendanceSessionModel`,
  `AttendanceRecordModel`, `AttendanceSessionMapper`,
  `EloquentAttendanceSessionRepository` (bloqueo de fila + escritura en
  bloque) y `EloquentAttendanceSummaryDirectory` (`COUNT(*) FILTER`).
  - Criterios: ASI-R01.1, ASI-R01.2, ASI-R02.5, ASI-R05.1, ASI-R05.2,
    ASI-R05.4, ASI-R09.2
  - Tests:
    - `tests/Feature/Attendance/Infrastructure/AttendanceSessionRepositoryTest.php` › «persists sessions, enforces partial uniqueness and check constraints, and isolates by RLS»
    - `tests/Feature/Attendance/Infrastructure/AttendanceSummaryDirectoryTest.php` › «aggregates attendance summaries by term, year, subject and section across section moves»
    - `tests/Feature/TenantTableTest.php` (incluye ambas tablas automáticamente)
  - Hecho cuando: ambas tablas tienen RLS activa, los índices parciales y
    `CHECK` funcionan en Postgres real y `TenantTableTest` está en verde.

- [x] **T-04** — Consulta pública `SectionEnrollmentsOnDateQuery` en
  `src/Enrollment/Application/Roster/`: devuelve la nómina elegible de una
  sección en una fecha concreta (`starts_on <= date AND (ends_on IS NULL OR
  ends_on >= date)`, sin anuladas) y las inscripciones no anuladas de un
  estudiante en un año escolar.
  - Criterios: ASI-R01.4, ASI-R02.4, ASI-R02.6
  - Test: `tests/Feature/Enrollment/Infrastructure/SectionEnrollmentsOnDateQueryTest.php` › «returns students actively enrolled in a section on a given date excluding annulments and prior withdrawals»
  - Hecho cuando: la consulta devuelve exactamente los estudiantes elegibles
    en la fecha pedida y pasa contra PostgreSQL real.

- [x] **T-05** — Adaptadores de salida, `AttendanceServiceProvider` y blindaje
  arquitectónico: puertos en `src/Attendance/Application/Port/` y adaptadores
  en `src/Attendance/Infrastructure/` (`GateAttendancePermissions`,
  `CalendarAttendanceFacts`, `StructureAttendanceFacts`,
  `EnrollmentAttendanceFacts`, `StudentAttendanceFacts`, `CatalogSubjectFacts`),
  registro de `AttendanceServiceProvider` en `bootstrap/providers.php` y nueva
  regla `the modules Attendance builds on never depend on it` en
  `tests/Architecture/LayersTest.php`.
  - Criterios: ASI-R08.1, ASI-R09.2, ASI-NF03
  - Test: `tests/Architecture/LayersTest.php` › «the modules Attendance builds on never depend on it»
  - Hecho cuando: todos los puertos resuelven por DI sin service locator y
    `LayersTest` pasa en verde.

---

## PR B — Casos de uso de aplicación e integración con boletas

- [x] **T-06** — Planilla y registro de sesión: `AttendanceAccess`,
  `AttendanceAudit`, `LoadAttendanceSheetQuery` y
  `RecordAttendanceSessionHandler` (con fixtures en memoria en
  `tests/Fixtures/Attendance/`). Cubre modalidad Inicial/Primaria vs Media,
  nómina por fecha, 4 estados, motivo en `Justificada`, fecha no futura y
  dentro del lapso, edición idempotente en lapso abierto, bloqueo de lapso
  cerrado sin `gestionar-asistencia`, corrección auditada con motivo en lapso
  cerrado, año cerrado en solo lectura y preservación histórica.
  - Criterios: ASI-R01.1, ASI-R01.2, ASI-R01.3, ASI-R01.4, ASI-R02.1,
    ASI-R02.2, ASI-R02.3, ASI-R02.4, ASI-R02.5, ASI-R02.6, ASI-R04.1,
    ASI-R04.2, ASI-R04.3, ASI-R04.4, ASI-R08.2, ASI-R08.3, ASI-R08.4,
    ASI-R08.5, ASI-R09.1
  - Tests:
    - `tests/Unit/Attendance/Application/LoadAttendanceSheetTest.php` › «loads eligible roster for date with present defaults or saved entries»
    - `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»
  - Hecho cuando: todos los casos límite de pase de lista y lapso cerrado
    están cubiertos por tests unitarios en memoria.

- [x] **T-07** — Justificaciones a posteriori: `JustifyAbsenceHandler`
  (asiento individual) y `JustifyAbsenceRangeHandler` (rango de fechas de
  hasta 31 días para un estudiante, alterando solo `Ausente` dentro del
  alcance del gestor, sin tocar `Presente`/`Tardanza` ni crear asientos,
  auditando si alcanza lapsos cerrados).
  - Criterios: ASI-R03.1, ASI-R03.2, ASI-R03.3, ASI-R03.4, ASI-R04.1,
    ASI-R04.4, ASI-R08.3, ASI-R08.4, ASI-R08.5, ASI-R09.1
  - Test: `tests/Unit/Attendance/Application/JustifyAbsenceTest.php` › «justifies individual and date-range absences within scope and audits closed-term interventions»
  - Hecho cuando: justificaciones individuales y por rango respetan alcance,
    estados y auditoría.

- [x] **T-08** — Alertas de riesgo, historial del estudiante y consulta
  pública: `ListAttendanceAlertsQuery` (filtros por año/lapso/grado/sección,
  desglose por materia en Media General, orden ascendente por porcentaje,
  informativo sin tocar `Enrollment`), `ShowStudentAttendanceQuery` (año
  activo y cerrados en solo lectura) y `StudentAttendanceSummaryQuery` (por
  estudiante y en lote `forStudents()`).
  - Criterios: ASI-R02.6, ASI-R05.1, ASI-R05.2, ASI-R05.3, ASI-R05.4,
    ASI-R05.5, ASI-R05.6, ASI-R06.1, ASI-R06.2, ASI-R06.3, ASI-R08.2,
    ASI-R08.3, ASI-R08.4, ASI-R08.5, ASI-NF03
  - Test: `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs»
  - Hecho cuando: alertas, historial y API pública pasan en memoria con DTOs
    mínimos sin exponer datos médicos.

- [x] **T-09** — Integración con boletas (`Documents`, SPEC-012): puerto
  `Documents\Application\Port\AttendanceFacts`, adaptador
  `AttendanceSummaryAdapter` sobre `StudentAttendanceSummaryQuery`, bloque
  compacto en `ReportCardData`, `ReportCardBuilder`, `IssueTermReportHandler`,
  `IssueFinalReportHandler`, `IssueSectionBatchHandler` y
  `resources/views/documents/_report-card-body.blade.php` (por lapso, final
  anual, sin registros sin error, y preservando inmutabilidad de PDFs ya
  emitidos).
  - Criterios: ASI-R07.1, ASI-R07.2, ASI-R07.3
  - Tests:
    - `tests/Unit/Documents/Application/IssueReportCardsTest.php` (actualizado y verificado con resumen de asistencia opcional)
    - `tests/Feature/Attendance/AttendanceReportCardIntegrationTest.php` › «includes attendance summary in term, final and batch report cards without breaking empty periods or altering prior PDFs»
  - Hecho cuando: las boletas recién emitidas muestran el bloque de
    asistencia cuando existen datos, omiten/indican «Sin registros» cuando no
    hay datos y todos los tests previos de `Documents` siguen en verde.

---

## PR C — HTTP, menú, UI Inertia, aislamiento RLS, rendimiento y cierre

- [x] **T-10** — Adaptadores de entrada HTTP y menú lateral (`NAV-R03`):
  rutas en `routes/web.php`, `AttendanceController`,
  `AttendanceJustificationController`, FormRequests
  (`RecordAttendanceSessionRequest`, `JustifyAttendanceRecordRequest`,
  `JustifyAttendanceRangeRequest`), registro en `MIGRATED_CONTROLLERS`
  (`LayersTest.php`), y entrada `MenuEntry::Attendance` en `Workspace` +
  `GateViewerCapabilities` + `MenuCatalog` + `HandleInertiaRequests`.
  - Criterios: ASI-R01.1, ASI-R01.2, ASI-R01.3, ASI-R01.4, ASI-R02.1,
    ASI-R02.2, ASI-R02.3, ASI-R02.4, ASI-R02.5, ASI-R03.1, ASI-R03.2,
    ASI-R03.3, ASI-R03.4, ASI-R04.1, ASI-R04.2, ASI-R04.3, ASI-R04.4,
    ASI-R05.6, ASI-R06.1, ASI-R06.2, ASI-R08.1, ASI-R08.2, ASI-R08.3,
    ASI-R08.4, ASI-R08.5, ASI-R08.6, ASI-R09.1, ASI-R09.3, ASI-R09.4,
    ASI-NF03
  - Tests:
    - `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail»
    - `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions»
    - `tests/Feature/Workspace/NavigationRouteParityTest.php` y `LayoutPropsTest.php`
  - Hecho cuando: las rutas HTTP, la matriz de permisos y la paridad del menú
    están en verde.

- [x] **T-11** — Pantallas Inertia, bloque en ficha del estudiante y prueba
  de navegador:
  - `resources/js/Pages/Attendance/Index.vue` (panel de alertas y acceso a
    planilla);
  - `resources/js/Pages/Attendance/Sheet.vue` (marcado rápido, «Marcar todos
    presentes», motivo inline en `Justificada`, corrección en lapso cerrado);
  - `resources/js/Pages/Attendance/Student.vue` (historial, desglose por
    materia, justificación individual y por rango);
  - bloque de resumen de asistencia en `StudentController::show` +
    `resources/js/Pages/Students/Show.vue`;
  - `tests/Browser/AttendanceTest.php` (flujo interactivo + `axe-core`).
  - Criterios: ASI-R01.4, ASI-R02.1, ASI-R03.1, ASI-R03.3, ASI-R05.6,
    ASI-R06.1, ASI-R06.2, ASI-NF03, ASI-NF04
  - Tests:
    - `tests/Feature/Attendance/AttendanceHttpTest.php` › «shows attendance summary card on student profile without exposing medical data»
    - `tests/Browser/AttendanceTest.php` › «records roll call quickly, reviews risk alerts and passes axe accessibility checks»
  - Hecho cuando: `npm run build` compila sin errores y los tests HTTP/browser
    cubren la UI y accesibilidad.

- [x] **T-12** — Aislamiento multi-tenant RLS (Postgres + PgBouncer) y
  presupuestos de rendimiento:
  - añadir `'attendance_records'` y `'attendance_sessions'` a `TENANT_TABLES`
    en `tests/IsolationTestCase.php`;
  - crear `tests/Isolation/AttendanceIsolationTest.php` (aislamiento cruzado
    en Postgres directo y `phpunit.pgbouncer.xml`, ignorando `institution_id`
    en el cuerpo);
  - crear `tests/Feature/Attendance/AttendancePerformanceTest.php`
    (`--group=perf`: planilla + guardado de 40 estudiantes < 500 ms y número
    constante de consultas; alertas 40 × 60 sesiones < 500 ms).
  - Criterios: ASI-R09.2, ASI-R09.3, ASI-R09.4, ASI-NF01, ASI-NF02
  - Tests:
    - `tests/Isolation/AttendanceIsolationTest.php` › «isolates attendance sessions and records across institutions under PostgreSQL and PgBouncer»
    - `tests/Feature/Attendance/AttendancePerformanceTest.php` › «meets roll-call and risk-alerts latency and query-count budgets»
  - Hecho cuando: aislamiento pasa en Postgres y PgBouncer y ambos
    presupuestos de rendimiento pasan holgadamente.

- [x] **T-13** — Cierre documental, trazabilidad 44/44 y `/security-review`
  (`S-12`):
  - actualizar enmiendas cruzadas en `specs/002-identidad-acceso/requirements.md`
    (`IAM-R11.1`), `specs/013-layout-menu/requirements.md` (`NAV-R03`) y
    `specs/012-documentos/requirements.md` (nota de asistencia integrada en
    boletas);
  - completar las 44 filas de la matriz de trazabilidad en
    `specs/018-asistencia/requirements.md`;
  - ejecutar `/security-review` (toca permisos, RLS y endpoints de escritura);
  - marcar `estado: implementada` en `requirements.md`, `design.md`,
    `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
  - Criterios: todos (`ASI-R01.1` – `ASI-R09.4`, `ASI-NF01` – `ASI-NF04`)
  - Test: `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php`
  - Hecho cuando: `SpecsTest` valida las 44/44 trazas y el checklist final
    está completo.

---

## Verificación final

- [x] `php artisan test --compact` en verde (incluyendo `Attendance`, `Documents`, `Students`, `Enrollment`, `Workspace`).
- [x] Suite `--group=rls` en verde en PostgreSQL directo y bajo PgBouncer (`phpunit.pgbouncer.xml`).
- [x] Suite `--group=perf` en verde (`AttendancePerformanceTest`).
- [x] `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php` en verde.
- [x] `vendor/bin/pint --format agent` sin cambios pendientes y `npm run build` en verde.
- [x] `migrate:fresh --force --seed && migrate:reset --force && migrate --force --seed` en verde.
- [x] Matriz de trazabilidad completa (44/44 criterios).
- [x] `/security-review` ejecutado el 2026-11-30: 0 hallazgos críticos, altos, medios ni bajos (RLS en Postgres y PgBouncer, autorización en 2 capas, rate limiting en escrituras, DTOs sin datos médicos, escape Blade en boletas, bloqueo de planteles inactivos `RSP-R08`).
- [x] `estado: implementada` actualizado en `requirements.md`, `design.md`, `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
- Nota: `tests/Browser/AttendanceTest.php` requiere el job `browser` de CI con Playwright (el contenedor Alpine local no incluye navegador).
