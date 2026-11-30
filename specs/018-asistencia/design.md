---
spec: 018-asistencia
estado: implementada
fecha: 2026-11-30
aprobada: 2026-11-30
implementada: 2026-11-30
requisitos: requirements.md
adr: ../adr/0016-sesiones-de-asistencia-y-resumenes-cqrs.md
---

# Diseño — Asistencia de estudiantes

## Resumen

Se crea el módulo hexagonal `Attendance` en `src/Attendance/` para gestionar
sesiones de pase de lista (diarias por sección en Educación Inicial y
Primaria; por sección y materia del pensum en Media General), cuatro estados
(`present`, `absent`, `late`, `justified`), justificaciones a posteriori
(individuales o por rango), protección auditada de lapsos cerrados y
resúmenes/alertas del 75 % (Reglamento LOE). Además se añaden: permisos
`registrar-asistencia` y `gestionar-asistencia` en `IdentityAccess`, la
entrada «Asistencia» en `Workspace`, una consulta de nómina por fecha en
`Enrollment`, el resumen en la ficha del estudiante (`Students/Show.vue`) y
un puerto de salida de solo lectura en `Documents` (SPEC-012) para incorporar
el bloque compacto de asistencia en las boletas por lapso y finales.

## Módulo y capas

```
src/Attendance/
├── Domain/
│   ├── AttendanceSessionId.php          # VO bigint (C-04)
│   ├── AttendanceRecordId.php           # VO bigint (C-04)
│   ├── AttendanceStatus.php             # Enum: present | absent | late | justified
│   ├── AttendanceMode.php               # Enum: daily | by_subject (derivado del nivel)
│   ├── AttendanceNote.php               # VO texto plano 0–300 chars (obligatorio si justified)
│   ├── CorrectionReason.php             # VO texto plano obligatorio 1–300 chars (lapso cerrado)
│   ├── JustificationReason.php          # VO texto plano obligatorio 1–300 chars
│   ├── DateRange.php                    # VO from..to (from <= to, máx. 31 días)
│   ├── AttendanceEntry.php              # Entidad hija dentro del agregado (asiento)
│   ├── AttendanceSession.php            # Agregado raíz (cabecera + asientos + invariantes)
│   ├── AttendanceSummary.php            # VO cálculo exacto del % efectivo y alerta < 75.0 %
│   ├── AttendanceScopePolicy.php        # Servicio de dominio: alcance por rol y permiso
│   ├── AttendanceSessionRepository.php  # Puerto de persistencia de agregados
│   └── AttendanceNotFound.php           # ResourceNotFound
├── Application/
│   ├── AttendanceAccess.php             # Helper de autorización fina usando AttendanceScopePolicy
│   ├── AttendanceAudit.php              # Helper que traduce operaciones a AuditEvent (SPEC-005)
│   ├── Port/
│   │   ├── AttendancePermissions.php    # Permisos y roles del actor autenticado
│   │   ├── CalendarFacts.php            # Año activo/histórico, lapsos, rangos de fechas y estado
│   │   ├── StructureFacts.php           # Secciones, grado/nivel, pensum, docente guía/materia, grados coordinados
│   │   ├── RosterFacts.php              # Nómina elegible de una sección en una fecha + inscripciones de un estudiante
│   │   ├── StudentFacts.php             # Nombre e identificación del estudiante (sin datos médicos)
│   │   ├── SubjectFacts.php             # Catálogo de nombres de materias (Catalogs)
│   │   └── AttendanceSummaryDirectory.php # Puerto CQRS ligero de consultas agregadas y detalle cronológico
│   ├── Sheet/
│   │   ├── LoadAttendanceSheetQuery.php # Prepara la planilla de pase de lista (ASI-R01.4)
│   │   ├── AttendanceSheetView.php      # DTO planilla
│   │   └── SheetRowView.php             # DTO fila estudiante
│   ├── RecordSession/
│   │   ├── RecordAttendanceSessionCommand.php
│   │   ├── RecordAttendanceSessionHandler.php # Guarda o actualiza sesión atómicamente (ASI-R01, R02, R04, R09)
│   │   └── RecordedSessionView.php
│   ├── Justify/
│   │   ├── JustifyAbsenceCommand.php
│   │   ├── JustifyAbsenceHandler.php    # Justificación individual a posteriori (ASI-R03.1, R03.2, R03.4)
│   │   ├── JustifyAbsenceRangeCommand.php
│   │   ├── JustifyAbsenceRangeHandler.php # Justificación por rango de fechas (ASI-R03.3, R03.4)
│   │   └── JustifiedRangeResult.php
│   ├── Summary/
│   │   ├── ListAttendanceAlertsQuery.php        # Panel de alertas y resumen por sección/grado/lapso (ASI-R05)
│   │   ├── AttendanceAlertsBoardView.php
│   │   ├── StudentRiskRowView.php
│   │   ├── ShowStudentAttendanceQuery.php       # Historial y resumen de un estudiante (ASI-R06.1, R06.2)
│   │   ├── StudentAttendanceHistoryView.php
│   │   ├── AttendanceRecordDetailView.php
│   │   ├── StudentAttendanceSummaryQuery.php    # API pública entre módulos (ASI-R06.3, ASI-R07)
│   │   ├── StudentAttendanceSummaryView.php
│   │   ├── TermAttendanceSummaryView.php
│   │   └── SubjectAttendanceSummaryView.php
└── Infrastructure/
    ├── AttendanceServiceProvider.php
    ├── Persistence/
    │   ├── AttendanceSessionModel.php           # Eloquent, sin lógica de negocio
    │   ├── AttendanceRecordModel.php            # Eloquent, sin lógica de negocio
    │   ├── AttendanceSessionMapper.php
    │   ├── EloquentAttendanceSessionRepository.php
    │   └── EloquentAttendanceSummaryDirectory.php # Agregación SQL COUNT(*) FILTER (WHERE ...)
    ├── GateAttendancePermissions.php            # Adaptador de permisos/roles desde el actor HTTP
    ├── CalendarAttendanceFacts.php              # Adaptador sobre AcademicCalendar\Application
    ├── StructureAttendanceFacts.php             # Adaptador sobre AcademicStructure\Application
    ├── EnrollmentAttendanceFacts.php            # Adaptador sobre Enrollment\Application
    ├── StudentAttendanceFacts.php               # Adaptador sobre Students\Application
    └── CatalogSubjectFacts.php                  # Adaptador sobre Catalogs\Application
```

### Integraciones explícitas en módulos vecinos (respetando A-06)

- **`IdentityAccess`:**
  - `Permission::RecordAttendance = 'registrar-asistencia'` y
    `Permission::ManageAttendance = 'gestionar-asistencia'` en
    `src/IdentityAccess/Domain/Role/{Permission,BaseRole}.php`.
  - Migración de datos idempotente para otorgar los dos permisos a los roles
    base de todos los planteles existentes.
- **`Enrollment`:**
  - Nueva consulta pública `SectionEnrollmentsOnDateQuery` en
    `src/Enrollment/Application/Roster/` que devuelve, para una sección y una
    fecha (`Y-m-d`), los `student_id` con inscripción no anulada activa en
    esa fecha (`starts_on <= date AND (ends_on IS NULL OR ends_on >= date)`),
    además de las inscripciones no anuladas de un estudiante en un año escolar
    (para determinar su sección/grado y validar alcance en justificaciones y
    consulta histórica).
- **`Documents` (SPEC-012, dirección estricta `Documents → Attendance\Application`):**
  - Nuevo puerto `src/Documents/Application/Port/AttendanceFacts.php` con
    adaptador `src/Documents/Infrastructure/AttendanceSummaryAdapter.php` que
    invoca `Attendance\Application\Summary\StudentAttendanceSummaryQuery`.
  - `ReportCardData`, `ReportCardBuilder`, `IssueTermReportHandler`,
    `IssueFinalReportHandler`, `IssueSectionBatchHandler` y
    `resources/views/documents/_report-card-body.blade.php` incorporan el
    bloque compacto de asistencia cuando `totalSessions > 0`.
- **`Workspace` (SPEC-013):**
  - Nueva entrada `MenuEntry::Attendance = 'attendance'` en
    `MenuGroup::Academic`, visible cuando
    `$capabilities->has('registrar-asistencia') || $capabilities->has('gestionar-asistencia')`,
    conectada en `GateViewerCapabilities`, `MenuCatalog` y
    `HandleInertiaRequests`.
- **`Students` UI (adaptador de entrada `app/`):**
  - `StudentController::show` inyecta opcionalmente `attendanceSummary` (via
    `StudentAttendanceSummaryQuery` cuando el actor tiene permiso de
    asistencia) para mostrar el bloque de resumen y enlace al detalle en
    `resources/js/Pages/Students/Show.vue`.

## Modelo de dominio

| Elemento | Tipo | Invariantes / responsabilidad |
|----------|------|-------------------------------|
| `AttendanceSession` | Agregado raíz | Constructor privado + `AttendanceSession::record(...)` y `AttendanceSession::reconstitute(...)`. Garantiza: (1) coherencia nivel ↔ materia (`daily` exige `subjectId === null`; `by_subject` exige `subjectId !== null`); (2) sin estudiantes duplicados en la sesión; (3) al menos un asiento al guardar; (4) `updateEntries(...)` conserva los metadatos de justificación previos si un asiento ya justificado no cambia; (5) `justifyStudent(...)` solo permite pasar de `absent` a `justified` con `JustificationReason` válido y registra autor y marca temporal; (6) si se edita en lapso cerrado exige `CorrectionReason`. |
| `AttendanceEntry` | Entidad hija | Representa el asiento de un estudiante en la sesión (`studentId`, `status`, `note`, `justifiedBy`, `justifiedAt`). Invariante: si `status === AttendanceStatus::Justified`, `note` no puede estar vacío (`AttendanceNote::required(...)`). |
| `AttendanceStatus` | Enum / VO | Casos `Present = 'present'`, `Absent = 'absent'`, `Late = 'late'`, `Justified = 'justified'`. Etiquetas en español para la vista. |
| `AttendanceMode` | Enum / VO | `Daily` (para niveles `inicial` y `primaria`) y `BySubject` (para `media_general`). Método `AttendanceMode::forLevel(string $level)`. |
| `AttendanceNote` | Value Object | Texto plano saneado (`trim`), máximo 300 caracteres; `optional(?string)` y `required(string)` para justificaciones. |
| `JustificationReason` | Value Object | Texto plano obligatorio entre 1 y 300 caracteres. |
| `CorrectionReason` | Value Object | Texto plano obligatorio entre 1 y 300 caracteres para escrituras en lapsos cerrados. |
| `DateRange` | Value Object | `from` y `to` (`DateTimeImmutable` fecha pura), invariantes `from <= to` y rango máximo de 31 días inclusivos (`ASI-R03.3`). |
| `AttendanceSummary` | Value Object | Encapsula `totalSessions`, `present`, `late`, `unjustifiedAbsences`, `justifiedAbsences`. Calcula `effectivePercentage(): ?float` como `round(($present + $late + $justifiedAbsences) / $totalSessions * 100, 1)` (o `null` si `totalSessions === 0`) y `isAtRisk(): bool` (`totalSessions > 0 && effectivePercentage < 75.0`). Constante `RISK_THRESHOLD = 75.0`. |
| `AttendanceScopePolicy` | Servicio de dominio | Reglas puras de autorización fina (S-04): determina `canRecordInSection`, `canEditClosedTerm`, `canJustifyInGrade`, `canViewSectionSummary` combinando permisos (`registrar-asistencia`, `gestionar-asistencia`), rol base (Admin/Director vs Coordinador por grados vs Docente guía/materia, incluyendo lectura consolidada del Docente guía en Media General). |
| `AttendanceSessionId`, `AttendanceRecordId` | Value Objects | Envoltorios `int` positivos (C-04). |

## Casos de uso (Application)

| Caso de uso | Entrada | Salida | Criterios |
|-------------|---------|--------|-----------|
| `LoadAttendanceSheetQuery` | `(schoolYearId, sectionId, occurredOn, ?subjectId)` | `AttendanceSheetView` | ASI-R01.1, R01.2, R01.3, R01.4, R04.1, R04.4, R08.2, R08.3, R08.4, R08.5, ASI-NF01, NF03 |
| `RecordAttendanceSessionHandler` | `RecordAttendanceSessionCommand` | `RecordedSessionView` | ASI-R01.1, R01.2, R01.3, R02.1, R02.2, R02.3, R02.4, R02.5, R02.6, R04.1, R04.2, R04.3, R04.4, R08.2, R08.3, R08.4, R08.5, R09.1, R09.2, R09.3, R09.4, ASI-NF01 |
| `JustifyAbsenceHandler` | `JustifyAbsenceCommand` | `void` (o `AttendanceRecordId`) | ASI-R03.1, R03.2, R03.4, R04.1, R04.4, R08.3, R08.4, R08.5, R09.1, R09.2, R09.4 |
| `JustifyAbsenceRangeHandler` | `JustifyAbsenceRangeCommand` | `JustifiedRangeResult` | ASI-R03.2, R03.3, R03.4, R04.1, R04.4, R08.3, R08.4, R08.5, R09.1, R09.2, R09.4 |
| `ListAttendanceAlertsQuery` | `(schoolYearId?, term?, grade?, sectionId?, onlyAtRisk?)` | `AttendanceAlertsBoardView` | ASI-R05.1, R05.2, R05.3, R05.4, R05.5, R05.6, R08.2, R08.3, R08.4, R08.5, ASI-NF02, NF03 |
| `ShowStudentAttendanceQuery` | `(studentId, schoolYearId?, term?)` | `StudentAttendanceHistoryView` | ASI-R02.6, R05.1, R05.2, R05.3, R05.4, R06.1, R06.2, R08.2, R08.3, R08.4, R08.5, ASI-NF03 |
| `StudentAttendanceSummaryQuery` | `(studentId, schoolYearId)` / `forStudents(studentIds, schoolYearId)` | `StudentAttendanceSummaryView` / `array<int, StudentAttendanceSummaryView>` | ASI-R05.1, R05.2, R05.3, R05.5, R06.3, R07.1, R07.2, R07.3 |

> **Nota de rendimiento para emisión en lote (`ASI-R07.1` / `ASI-NF02`):** `StudentAttendanceSummaryQuery::forStudents(array $studentIds, int $schoolYearId)` resuelve en **una sola consulta SQL agregada** los resúmenes de todos los estudiantes de la sección para que `IssueSectionBatchHandler` no haga N consultas extra al generar 40 boletas.

## Puertos y adaptadores

| Puerto (interfaz) | Capa | Adaptador | Notas |
|-------------------|------|-----------|-------|
| `AttendanceSessionRepository` | Domain | `EloquentAttendanceSessionRepository` | Guarda/carga `AttendanceSession` por ID, por clave natural `(section, subject?, occurredOn)`, por `recordId`, y por `(studentId, DateRange)` con bloqueo transaccional. |
| `AttendanceSummaryDirectory` | Application | `EloquentAttendanceSummaryDirectory` | Consultas CQRS ligeras (`COUNT(*) FILTER`) por estudiante, lote de estudiantes, sección y detalle cronológico; hidrata `AttendanceSummary` de Dominio. |
| `AttendancePermissions` | Application | `GateAttendancePermissions` | Expone `accountId`, `canRecord`, `canManage`, `isInstitutionWide` (Admin/Director). |
| `CalendarFacts` | Application | `CalendarAttendanceFacts` | Consulta `AcademicCalendar\Application` para obtener años escolares, lapso al que pertenece una fecha (`startsOn <= date <= endsOn`) y estado (`pending`, `open`, `closed`) del lapso y del año. |
| `StructureFacts` | Application | `StructureAttendanceFacts` | Consulta `AcademicStructure\Application` (`SectionsOfYearQuery`, `CurriculumQuery`, `TeachingQuery`, `CoordinatedGradesQuery`, `MyAssignmentsQuery`). |
| `RosterFacts` | Application | `EnrollmentAttendanceFacts` | Consulta `Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery` para validar nómina vigente en una fecha y conocer el alcance de grado/sección de un estudiante. |
| `StudentFacts` | Application | `StudentAttendanceFacts` | Consulta `Students\Application\StudentForDocumentsQuery` / `StudentDirectory` devolviendo únicamente `id`, `fullName` e `identification` (S-10). |
| `SubjectFacts` | Application | `CatalogSubjectFacts` | Consulta `Catalogs\Application` para nombres de materias de Media General. |
| `Documents\Application\Port\AttendanceFacts` | Application (`Documents`) | `Documents\Infrastructure\AttendanceSummaryAdapter` | Único puente `Documents → Attendance\Application\Summary\StudentAttendanceSummaryQuery`. |

## Adaptadores de entrada (`app/`)

Todas las rutas viven dentro del grupo de subdominio de plantel con
middleware `['tenant', 'auth', 'membership.active']` (garantizando `S-02` y
`RSP-R08` en planteles inactivos) y restricciones `whereNumber(...)`:

| Ruta | Método | Nombre | Middleware adicional | Controlador / Request | Caso de uso |
|------|--------|--------|----------------------|-----------------------|-------------|
| `/asistencia` | GET | `attendance.index` | `permission:registrar-asistencia\|gestionar-asistencia` | `AttendanceController::index` | `ListAttendanceAlertsQuery` + opciones de secciones/materias accesibles |
| `/asistencia/pase-lista` | GET | `attendance.sheet` | `permission:registrar-asistencia\|gestionar-asistencia` | `AttendanceController::sheet` | `LoadAttendanceSheetQuery` |
| `/asistencia/pase-lista` | POST | `attendance.record` | `permission:registrar-asistencia\|gestionar-asistencia`, `throttle:60,1` | `AttendanceController::record` (`RecordAttendanceSessionRequest`) | `RecordAttendanceSessionHandler` |
| `/asistencia/estudiantes/{student}` | GET | `attendance.student` | `permission:registrar-asistencia\|gestionar-asistencia` | `AttendanceController::student` | `ShowStudentAttendanceQuery` |
| `/asistencia/asientos/{record}/justificar` | POST | `attendance.records.justify` | `permission:gestionar-asistencia`, `throttle:30,1` | `AttendanceJustificationController::justifyRecord` (`JustifyAttendanceRecordRequest`) | `JustifyAbsenceHandler` |
| `/asistencia/estudiantes/{student}/justificar-rango` | POST | `attendance.students.justify-range` | `permission:gestionar-asistencia`, `throttle:30,1` | `AttendanceJustificationController::justifyRange` (`JustifyAttendanceRangeRequest`) | `JustifyAbsenceRangeHandler` |

- `AttendanceController` y `AttendanceJustificationController` se registran
  en `MIGRATED_CONTROLLERS` de `tests/Architecture/LayersTest.php` (`A-05`).
- En `resources/js/Pages/Attendance/`:
  - `Index.vue` — Panel principal con filtros (año, lapso, grado, sección,
    «Solo en riesgo»), tabla de alertas ordenada por porcentaje ascendente y
    accesos rápidos al pase de lista por sección/materia.
  - `Sheet.vue` — Planilla rápida de pase de lista (selector de fecha, acción
    «Marcar todos presentes», botones táctiles/teclado por estado `P / A / T / J`,
    campo inline de motivo al elegir `Justificada`, banner de lapso cerrado
    con campo de motivo de corrección solo para gestores).
  - `Student.vue` — Historial completo del estudiante (resumen por lapso,
    acumulado anual, desglose por materia en Media General, lista cronológica
    con acción «Justificar» en ausencias y formulario de justificación por
    rango para gestores).

## Datos

### Migración 1 — Permisos en planteles existentes (`2026_11_30_000001_add_attendance_permissions_to_existing_institutions.php`)

- Crea los permisos `registrar-asistencia` y `gestionar-asistencia` (guard
  `web`) si no existen.
- En cada institución existente (bajo su *team* de Spatie), asigna:
  - `registrar-asistencia` a `Administrador`, `Director`, `Coordinador` y
    `Docente`;
  - `gestionar-asistencia` a `Administrador`, `Director` y `Coordinador`.
- Reversible en `down()` retirando ambos permisos.

### Migración 2 — Tablas de asistencia (`2026_11_30_000002_create_attendance_tables.php`)

1. **`attendance_sessions`** (`belongsToInstitution()` + `RowLevelSecurity::enable('attendance_sessions')`):
   - `id` (`bigIncrements`)
   - `institution_id` (via `belongsToInstitution()`)
   - `school_year_id` (`foreignId` → `school_years`, `restrictOnDelete`)
   - `term` (`unsignedSmallInteger`) — `CHECK (term BETWEEN 1 AND 3)`
   - `section_id` (`foreignId` → `sections`, `restrictOnDelete`)
   - `subject_id` (`foreignId` nullable → `subjects`, `restrictOnDelete`)
   - `occurred_on` (`date`)
   - `recorded_by` (`foreignId` → `users`, `restrictOnDelete`)
   - `updated_by` (`foreignId` → `users`, `restrictOnDelete`)
   - `closed_term_correction_reason` (`string(300)` nullable)
   - `timestamps`
   - Índices únicos parciales (ADR 0016):
     - `attendance_sessions_daily_unique`: `(institution_id, section_id, occurred_on) WHERE subject_id IS NULL`
     - `attendance_sessions_subject_unique`: `(institution_id, section_id, subject_id, occurred_on) WHERE subject_id IS NOT NULL`
   - Índices de consulta:
     - `attendance_sessions_year_term_section_idx`: `(institution_id, school_year_id, term, section_id, occurred_on)`
     - `attendance_sessions_section_date_idx`: `(institution_id, section_id, occurred_on)`

2. **`attendance_records`** (`belongsToInstitution()` + `RowLevelSecurity::enable('attendance_records')`):
   - `id` (`bigIncrements`)
   - `institution_id` (via `belongsToInstitution()`)
   - `attendance_session_id` (`foreignId` → `attendance_sessions`, `cascadeOnDelete`)
   - `student_id` (`foreignId` → `students`, `restrictOnDelete`)
   - `status` (`string(16)`) — `CHECK (status IN ('present', 'absent', 'late', 'justified'))`
   - `note` (`string(300)` nullable) — `CHECK (status <> 'justified' OR (note IS NOT NULL AND char_length(btrim(note)) > 0))`
   - `justified_by` (`foreignId` nullable → `users`, `restrictOnDelete`)
   - `justified_at` (`timestamp` nullable)
   - `timestamps`
   - Índice único: `(institution_id, attendance_session_id, student_id)`
   - Índices de consulta:
     - `attendance_records_student_session_idx`: `(institution_id, student_id, attendance_session_id)`
     - `attendance_records_session_status_idx`: `(institution_id, attendance_session_id, status)`

Ambas tablas se registran en `TENANT_TABLES` de `tests/IsolationTestCase.php`
(y son verificadas automáticamente por `TenantTableTest`).

## Patrones aplicados

| Patrón | Fuerza que resuelve (C-05) |
|--------|----------------------------|
| **Aggregate (`AttendanceSession`)** | Protege la atomicidad del pase de lista, la coherencia nivel/materia, la ausencia de duplicados por estudiante y el control de correcciones en lapso cerrado en un único límite transaccional (ADR 0016). |
| **Value Objects (`AttendanceSummary`, `AttendanceNote`, `DateRange`, `CorrectionReason`, `JustificationReason`)** | Centraliza el cálculo exacto del porcentaje efectivo / umbral 75 % y todas las validaciones de longitud/rango en PHP puro, compartible entre escrituras y lecturas sin duplicación. |
| **Domain Service (`AttendanceScopePolicy`)** | Encapsula la matriz de autorización fina por rol (Admin/Director, Coordinador por grados, Docente guía/materia y solo lectura del guía de Media) sin dispersar condicionales en handlers ni controladores (S-04). |
| **CQRS ligero (`AttendanceSummaryDirectory`)** | Permite agregar miles de asientos en una sola consulta SQL para el panel de alertas y la emisión en lote de boletas (`ASI-NF02`), manteniendo todas las escrituras a través del agregado (`A-08`, ADR 0016). |
| **Ports & Adapters (`CalendarFacts`, `StructureFacts`, `RosterFacts`, `AttendanceFacts`)** | Desacopla `Attendance` de los módulos vecinos y mantiene la dependencia `Documents → Attendance\Application` estrictamente unidireccional (`A-06`), habilitando tests de aplicación 100 % en memoria (`Q-01`). |
| **Repository + Mapper** | Oculta el mapeo entre el agregado `AttendanceSession` y las dos tablas Eloquent con bloqueo de fila y escritura en bloque sin N+1 (`ASI-NF01`). |

## Modelo de amenazas (STRIDE)

| Amenaza | Vector | Mitigación | Verificado por |
|---------|--------|------------|----------------|
| **S**poofing | Usuario sin membresía activa o desde otro subdominio intenta registrar o consultar asistencia pasando `institution_id` en el cuerpo. | Middleware `tenant`, `auth`, `membership.active`; `institution_id` se ignora del request y nace únicamente del default RLS de la transacción (`S-02`, ADR 0011). | `AttendanceIsolationTest`, `AttendancePermissionsHttpTest` |
| **T**ampering | Docente intenta modificar un lapso cerrado, inyectar un `student_id` de otra sección o de otro plantel, o duplicar una sesión por envío concurrente. | Validación de estado de lapso/año + `AttendanceScopePolicy` en el handler (`ASI-R04`), verificación contra `RosterFacts` para la fecha (`ASI-R02.4`), `RowLevelSecurity` en Postgres (`S-01`) e índices únicos parciales + `SELECT ... FOR UPDATE` en transacción (ADR 0016). | `RecordAttendanceSessionTest`, `AttendanceSessionRepositoryTest`, `AttendanceIsolationTest` |
| **R**epudiation | Un gestor corrige un lapso cerrado o justifica ausencias pasadas y luego niega el cambio o su motivo. | Todo pase de lista, justificación a posteriori (individual o rango) y corrección en lapso cerrado graba un `AuditEvent` inmutable dentro de la misma transacción con actor, sección, materia, lapso, fecha y motivo (`ASI-R09.1`, SPEC-005). | `RecordAttendanceSessionTest`, `JustifyAbsenceTest`, `AttendanceHttpTest` |
| **I**nformation disclosure | Fuga entre planteles en consultas agregadas de alertas o en boletas; filtración de datos médicos (SPEC-009) o acceso de Representante/Docente ajeno a otras secciones. | RLS obligatoria en `attendance_sessions` y `attendance_records` verificada en Postgres y PgBouncer; DTOs explícitos sin datos médicos (`ASI-NF03`); doble capa de permisos (`permission:` + `AttendanceScopePolicy`). | `AttendanceIsolationTest` (Postgres + PgBouncer), `AttendancePermissionsHttpTest` |
| **D**enial of service | Peticiones masivas de escritura en pase de lista/justificaciones, rangos abusivos de años enteros en justificación o N+1 en secciones de 40 estudiantes / 60 sesiones. | Rate limiting (`throttle:60,1` en pase de lista, `throttle:30,1` en justificaciones), límite duro de 31 días en `DateRange`, escritura en bloque sin N+1 y agregación SQL en línea (`ASI-NF01`, `ASI-NF02`). | `AttendancePerformanceTest`, `DateRangeTest`, `JustifyAbsenceTest` |
| **E**levation of privilege | Docente intenta llamar a `/justificar` o corregir lapso cerrado; Coordinador intenta operar en un grado que no coordina; docente guía de Media intenta editar una materia que no dicta; mutación sobre plantel inactivo. | Middleware `permission:gestionar-asistencia` en rutas de justificación; `AttendanceScopePolicy` en todo handler (verificando `TeachingQuery` y `CoordinatedGradesQuery`); bloqueo total de plantel inactivo por `ResolveTenant` (`RSP-R08`). | `AttendancePermissionsHttpTest`, `AttendanceScopePolicyTest`, `AttendanceIsolationTest` |

## Errores

Todos los errores de dominio se mapean mediante el manejador centralizado de
`bootstrap/app.php` (SPEC-000, C-06):

| Excepción de dominio | HTTP | Mensaje al usuario |
|----------------------|------|--------------------|
| `AuthorizationDenied` | `403` | No tienes permiso para realizar esta acción sobre la asistencia indicada. |
| `AttendanceNotFound` (extiende `ResourceNotFound`) | `404` | No se encontró el registro de asistencia indicado. |
| `BusinessRuleViolation` (nivel ↔ materia inválido, fecha futura o fuera del lapso, lapso sin abrir, año cerrado, estudiante fuera de la nómina en esa fecha, motivo faltante o > 300 chars, rango > 31 días, justificación de un asiento que no está `Ausente`) | `422` | Mensaje específico ligado al campo correspondiente (`occurred_on`, `subject_id`, `entries`, `reason`, `correction_reason`, `from`/`to`). |
| `ValidationException` (FormRequest en el borde, S-09) | `422` | Errores de formato y tipos de entrada. |

## Estrategia de pruebas

Siguiendo la pirámide de `Q-01`:

- **Dominio (unit, sin Laravel, `tests/Unit/Attendance/Domain/`):**
  - `AttendanceSummaryTest`: fórmula exacta `(P + T + J) / Total × 100`,
    redondeo a 1 decimal, umbral estricto `< 75.0 %` (`75.0 %` no alerta,
    `74.9 %` sí), `Total = 0` devuelve `null` y sin alerta.
  - `AttendanceSessionTest`: invariantes de modo diario vs por materia,
    estudiantes duplicados, motivo obligatorio en `justified`, justificación
    solo desde `absent`, motivo obligatorio en lapso cerrado, preservación de
    metadatos al actualizar.
  - `AttendanceScopePolicyTest`: matriz completa Admin/Director, Coordinador
    (grados coordinados vs ajenos), Docente guía Inicial/Primaria, Docente
    materia Media, Docente guía Media (solo lectura consolidada), usuario sin
    permisos.
  - `DateRangeTest`: `from > to`, rango de 31 días válido, 32 días rechazado.
- **Aplicación (unit, adaptadores en memoria, `tests/Unit/Attendance/Application/`):**
  - `LoadAttendanceSheetTest`: precarga de nómina elegible por fecha
    (incluyendo exclusión de retirados previos y anulados), valores por
    defecto `Presente` y recarga de sesión existente.
  - `RecordAttendanceSessionTest`: creación atómica, actualización idempotente
    en lapso abierto, rechazo de fecha futura / fuera del lapso / sin año
    activo / estudiante ajeno, bloqueo en lapso cerrado sin permiso,
    corrección en lapso cerrado con motivo y auditoría, bloqueo en año
    cerrado, preservación histórica tras retiro/cambio de sección.
  - `JustifyAbsenceTest`: justificación individual y por rango (solo altera
    `absent`, respeta `present`/`late`, no crea asientos, audita si toca
    lapso cerrado, respeta alcance de Coordinador).
  - `AttendanceSummaryAndAlertsTest`: consolidado por lapso, año y materia en
    Media General, orden ascendente por porcentaje, garantía de no alterar
    `Enrollment`, y query pública `StudentAttendanceSummaryQuery`.
- **Infraestructura (integración contra PostgreSQL real, `tests/Feature/Attendance/Infrastructure/`):**
  - `AttendanceSessionRepositoryTest`: verifica índices únicos parciales
    (`subject_id IS NULL` y `IS NOT NULL`), `CHECK` constraints de estado y
    motivo en `justified`, recarga fiel del agregado y actualización sin
    duplicados.
  - `AttendanceSummaryDirectoryTest`: verifica agregación SQL `COUNT(*) FILTER`
    por estudiante, lote de estudiantes, sección y materia (incluyendo
    estudiantes que cambiaron de sección a mitad de lapso).
  - `SectionEnrollmentsOnDateQueryTest`: verifica en Postgres la nómina por
    fecha (activos, retirados después de la fecha incluidos, retirados antes
    excluidos, anulados excluidos).
- **Feature HTTP, Integración con Boletas, Aislamiento RLS, Rendimiento y Navegador:**
  - `tests/Feature/Attendance/AttendanceHttpTest.php`: flujo completo pase de
    lista (Inicial/Primaria y Media), edición en lapso abierto, lapso cerrado,
    justificación individual y por rango, historial en ficha del estudiante y
    auditoría en `audit_logs`.
  - `tests/Feature/Attendance/AttendancePermissionsHttpTest.php`: matriz HTTP
    `200`/`403` por rol y alcance, menú `NAV-R03`, plantel inactivo
    (`RSP-R08`).
  - `tests/Feature/Attendance/AttendanceReportCardIntegrationTest.php`: emisión
    de boleta por lapso, boleta final y lote por sección con bloque de
    asistencia, caso sin registros e inmutabilidad de boletas previas
    (`ASI-R07.1` – `R07.3`).
  - `tests/Isolation/AttendanceIsolationTest.php`: aislamiento RLS cruzado en
    PostgreSQL directo **y** bajo PgBouncer (`phpunit.pgbouncer.xml`),
    ignorando `institution_id` en el cuerpo.
  - `tests/Feature/Attendance/AttendancePerformanceTest.php` (`--group=perf`):
    pase de lista de 40 estudiantes < 500 ms y sin N+1 (`DB::enableQueryLog`),
    alertas de 40 estudiantes × 60 sesiones < 500 ms.
  - `tests/Browser/AttendanceTest.php`: flujo en navegador (marcar todos
    presentes, cambiar estados, justificar, panel de alertas) + `axe-core`
    sin violaciones críticas ni serias (`ASI-NF04`).
- **Arquitectura (`tests/Architecture/LayersTest.php`):**
  - Nuevas entradas en `MIGRATED_CONTROLLERS` (`AttendanceController`,
    `AttendanceJustificationController`).
  - Nueva regla `the modules Attendance builds on never depend on it`
    garantizando dirección acíclica (`Documents → Attendance\Application`).

## Decisiones y alternativas

Ver [ADR 0016](../adr/0016-sesiones-de-asistencia-y-resumenes-cqrs.md) para
las decisiones estructurales con alternativas reales:

| Decisión | Alternativa descartada | Motivo |
|----------|------------------------|--------|
| Agregado `AttendanceSession` (`attendance_sessions` + `attendance_records`) | Tabla plana sin cabecera de sesión | Atomicidad del pase de lista, bloqueo limpio y auditoría a nivel de sesión (ADR 0016). |
| Dos índices únicos parciales en Postgres (`WHERE subject_id IS NULL` y `IS NOT NULL`) | Centinela `subject_id = 0` | Conserva FK real a `subjects` y expresa explícitamente las dos modalidades (ADR 0016). |
| CQRS ligero SQL + VO `AttendanceSummary` en Dominio | Contadores denormalizados o hidratación masiva | Sin deriva de datos, una sola fórmula de 75 % en PHP puro y < 500 ms en 40 × 60 (ADR 0016). |
| Dos permisos separados (`registrar-asistencia` y `gestionar-asistencia`) | Un único permiso para todo | Permite que Docentes tomen lista sin habilitarles corrección de lapsos cerrados ni justificaciones masivas a posteriori (`S-04`). |
| Integración con `Documents` vía puerto `AttendanceFacts` en `Documents` | Que `Attendance` genere PDFs o modifique documentos | Respeta `A-06` y mantiene `Documents` como único dueño de la generación e inmutabilidad de PDFs. |

## Riesgos y plan de rollback

### Riesgos

1. **Migración de permisos en planteles existentes:** si algún plantel no
   tuviera uno de los roles base (p. ej. tras borrado manual en pruebas), la
   migración debe buscar roles de forma tolerante (`first()`) y ser
   idempotente.
2. **Estudiantes que cambian de sección a mitad de lapso:** la consulta
   agregada `AttendanceSummaryDirectory` agrega por `student_id` +
   `school_year_id` (+ `term`) sin filtrar por la sección actual del alumno,
   para no perder asistencias registradas en la sección previa (`ASI-R02.6`).
   Al filtrar el panel de alertas por una sección, se parte de los estudiantes
   inscritos en esa sección y se muestran sus totales del lapso/año completos.
3. **Envío concurrente de la misma sesión:** dos peticiones simultáneas sobre
   una sesión nueva podrían competir en el índice único parcial; el
   repositorio maneja la transacción con `SELECT ... FOR UPDATE` en sesiones
   existentes y captura/reintenta o serializa la inserción limpia dentro de la
   transacción.
4. **Regresión en pruebas existentes de `SPEC-012` (`Documents`) y `SPEC-013`
   (`Workspace`):** al añadir la entrada `Attendance` al menú y el puerto
   opcional `AttendanceFacts` a `Documents`, hay que actualizar/verificar
   `NavigationRouteParityTest`, `LayoutPropsTest`, `ReportCardsHttpTest` y los
   unit tests de `Documents` (inyectando un adaptador vacío por defecto en el
   constructor o fixture para no romper pruebas existentes).

### Plan de rollback

- **Migración de tablas (`2026_11_30_000002`):** reversible limpiamente con
  `dropIfExists('attendance_records')` y `dropIfExists('attendance_sessions')`
  (no modifica tablas de otros módulos).
- **Migración de permisos (`2026_11_30_000001`):** reversible revocando y
  eliminando `registrar-asistencia` y `gestionar-asistencia` de la tabla de
  permisos de Spatie.
- **Boletas (`SPEC-012`):** el bloque de asistencia es aditivo y opcional
  (`?array $attendance = null`); los PDFs ya emitidos son inmutables y no se
  ven afectados en ningún escenario de rollback.
- Verificación obligatoria en CI: `migrate:fresh --seed` → `migrate:reset` →
  `migrate --seed` (Q-05).
