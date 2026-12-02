---
spec: 020-portal-representante
estado: implementada
fecha: 2026-12-02
aprobada: 2026-12-02
requisitos: requirements.md
adr: ../adr/0009-vistas-compuestas.md
---

# Diseño — Portal del Representante

## Resumen

Se crea el módulo hexagonal de vista compuesta **`GuardianPortal`** en
`src/GuardianPortal/` **sin tablas ni escrituras propias** (siguiendo
[ADR 0009](../adr/0009-vistas-compuestas.md)) para ofrecer a todo
representante vinculado (`EST-R08.2`) una visión académica, de asistencia,
documental y de citaciones de sus representados en el plantel abierto. El
módulo compone consultas públicas de la capa `Application` de `Students`,
`Enrollment`, `AcademicCalendar`, `AcademicStructure`, `Evaluation`,
`Attendance`, `Documents` y `Notifications` (`A-06`), sin exponer jamás datos
médicos ni de terceros (`S-10`). Se amplía además el bloque «Mis
representados» del inicio del Representante en `Workspace` (`NAV-R08`,
`POR-R06`) y las pantallas Inertia `MyStudents/Index.vue`,
`MyStudents/Show.vue` y `Home/HomeScreen.vue`.

## Módulo y capas

```
src/GuardianPortal/
├── Domain/
│   ├── AcademicYearSelector.php         # Regla pura: ordena años cursados y elige año por defecto (activo o más reciente; POR-R01.2 – R01.5)
│   ├── AcademicProgressPolicy.php       # Regla pura: etiqueta lapsos abiertos como «en curso» y oculta definitivas no cerradas (POR-R02.4, R02.6)
│   └── PortalAccessDenied.php           # Excepción de dominio (extiende AuthorizationDenied) o reutiliza AuthorizationDenied / NotFound
├── Application/
│   ├── Port/
│   │   ├── GuardianIdentityPort.php     # Vínculo representante-estudiante, ficha básica sin salud y correcciones (Students\Application)
│   │   ├── EnrollmentHistoryPort.php    # Años cursados y ubicaciones por año (Enrollment + AcademicCalendar + AcademicStructure)
│   │   ├── AcademicProgressPort.php     # Notas, actividades, literales, informes, revisión y pendientes (Evaluation\Application)
│   │   ├── AttendancePortalPort.php     # Resúmenes por lapso/año/materia, riesgo < 75 % e historial reciente (Attendance\Application)
│   │   ├── ValidDocumentsPort.php       # Listado y descarga de PDFs vigentes (no anulados ni vencidos; Documents\Application)
│   │   └── StudentSummonsPort.php       # Citaciones por estudiante y conteos pendientes (Notifications\Application)
│   ├── ListRepresentedStudents/
│   │   ├── RepresentedStudentCardView.php
│   │   ├── GuardianPortalIndexView.php
│   │   └── ListRepresentedStudentsQuery.php   # Lista enriquecida + correcciones para /mis-representados y bloque de inicio
│   ├── ShowStudentPortal/
│   │   ├── StudentPortalView.php
│   │   └── ShowStudentPortalQuery.php         # Vista integral por estudiante y año seleccionado (POR-R01 – R05, R07)
│   └── DownloadStudentDocument/
│       └── DownloadStudentDocumentQuery.php   # Verifica vínculo familiar y entrega PDF inmutable vigente (POR-R04.3, R04.4)
└── Infrastructure/
    ├── GuardianPortalServiceProvider.php      # Registra puertos y adaptadores (A-07)
    ├── StudentsGuardianIdentityAdapter.php    # Usa Students\Application\GuardianPortal & Correction
    ├── SchoolEnrollmentHistoryAdapter.php     # Usa Enrollment, AcademicCalendar & AcademicStructure\Application
    ├── EvaluationProgressAdapter.php          # Usa Evaluation\Application\Progress\StudentAcademicProgressQuery
    ├── AttendancePortalAdapter.php            # Usa Attendance\Application\Summary\StudentAttendancePortalQuery & SummaryQuery
    ├── DocumentsPortalAdapter.php             # Usa Documents\Application\Portal\StudentValidDocumentsQuery & DownloadValidStudentDocumentQuery
    └── NotificationsSummonsAdapter.php        # Usa Notifications\Application\Summons\StudentSummonsQuery
```

### Consultas públicas mínimas añadidas a módulos dueños (`A-06`)

Ningún módulo existente importa `GuardianPortal`. Cada módulo dueño expone su
consulta de lectura pública en `Application/` (sin requerir permisos de
personal, porque `GuardianPortal` ya verificó el vínculo familiar del
representante antes de llamarla):

1. **`Evaluation`:** `src/Evaluation/Application/Progress/StudentAcademicProgressQuery.php`
   (y DTOs `AcademicProgressView`, `SubjectProgressView`, `TermActivityScoreView`).
   - En **Media General**: carga planes, actividades, calificaciones del
     estudiante, promedios por lapso, definitivas, notas de revisión y materias
     pendientes en consultas por lote (sin N+1 por materia/actividad).
   - En **Primaria**: literales (`A`–`E`) y observaciones por lapso y final.
   - En **Inicial**: informes descriptivos por lapso.
2. **`Attendance`:** `src/Attendance/Application/Summary/StudentAttendancePortalQuery.php`
   (y DTO `StudentAttendancePortalView`).
   - Reutiliza `AttendanceSummaryDirectory` para devolver en consultas acotadas:
     resúmenes por lapso y anual, desglose por materia (Media General), bandera
     de riesgo `< 75,0 %` (en lapso actual, anual o materia) y últimos registros
     no presentes (`absent`, `late`, `justified` con fecha, materia y motivo).
3. **`Documents`:**
   - `src/Documents/Application/Portal/StudentValidDocumentsQuery.php`: devuelve
     únicamente documentos en estado `valid` (no anulados ni vencidos a
     `$clock->now()`) del estudiante (filtrados por año consultado o
     constancias sin año) y conteo por lote `validCountsForStudents(...)`.
   - `src/Documents/Application/Portal/DownloadValidStudentDocumentQuery.php`:
     verifica que `$document->studentId === $studentId` y
     `$document->statusAt($clock->now()) === DocumentStatus::Valid`, lee los
     bytes inmutables de `DocumentStorage` y devuelve `DownloadablePdf` (si no
     cumple alguna condición, lanza `DocumentNotFound` sin filtrar existencia).
4. **`Notifications`:** `src/Notifications/Application/Summons/StudentSummonsQuery.php`
   - Devuelve las citaciones de un estudiante (con nombre del emisor, fecha,
     lugar, motivo, estado y acuerdos) y el método en bloque
     `pendingCountsForStudents(array $studentIds)`.
5. **`Enrollment`:** añade `currentPlacementsForStudents(int $schoolYearId, array $studentIds)`
   en `SectionEnrollmentsOnDateQuery` (usando `EnrollmentList::ofStudentsInYear`
   en una sola consulta SQL) para el listado de representados y el inicio sin
   N+1.
6. **`Workspace`:** amplía `StudentSource::representedBy(int $accountId)` (o
   enriquece `StudentsSource` usando `ListRepresentedStudentsQuery` de
   `GuardianPortal\Application`) para alimentar el bloque «Mis representados» y
   los pendientes de citaciones en `/guardian` (`POR-R06`, `NAV-R08`).

## Modelo de dominio (`src/GuardianPortal/Domain/`)

| Elemento | Tipo | Invariantes / responsabilidad |
|----------|------|-------------------------------|
| `AcademicYearSelector` | Servicio de dominio (puro) | Recibe la lista de años cursados por el estudiante y el año solicitado opcional (`?int $requestedYearId`). Ordena del más reciente al más antiguo, elige por defecto el año `active` si el estudiante está inscrito en él o el más reciente cursado, e ignora/rechaza años donde el estudiante no estuvo inscrito (`POR-R01.2` – `R01.5`). |
| `AcademicProgressPolicy` | Servicio de dominio (puro) | Recibe el estado de cada lapso (`open` / `closed` / `pending`) y los resultados de evaluación: etiqueta los lapsos `open` como `inProgress = true` («en curso»), suprime promedios definitivos del año cuando el año sigue activo sin los 3 lapsos cerrados (`POR-R02.4`) y normaliza materias/lapsos vacíos sin ceros falsos (`POR-R02.6`). |

## Casos de uso (Application)

| Caso de uso | Entrada | Salida | Criterios |
|-------------|---------|--------|-----------|
| `ListRepresentedStudentsQuery` | `(accountId)` | `GuardianPortalIndexView` (tarjetas de representados + correcciones + total citaciones pendientes) | POR-R01.1, R01.4, R01.5, R06.1, R06.2, R06.3, R07.1, R07.3, POR-NF02, NF03 |
| `ShowStudentPortalQuery` | `(accountId, studentId, ?schoolYearId)` | `StudentPortalView` (ficha básica sin salud, selector de años, notas, asistencia, documentos vigentes, citaciones) | POR-R01.2 – R01.5, R02.1 – R02.6, R03.1 – R03.4, R04.1, R04.2, R05.1, R05.2, R07.1 – R07.4, POR-NF02, NF03 |
| `DownloadStudentDocumentQuery` | `(accountId, studentId, documentId)` | `DownloadablePdf` | POR-R04.2, R04.3, R04.4, R07.1, R07.2, R07.4, POR-NF01 |

## Adaptadores de entrada (`app/`)

Todas las rutas viven dentro del grupo de subdominio de plantel con
`['tenant', 'auth', 'active', 'verified']` y `whereNumber(...)`:

| Ruta | Método | Nombre | Middleware adicional | Controlador | Caso de uso |
|------|--------|--------|----------------------|-------------|-------------|
| `/mis-representados` | GET | `my-students.index` | — (verificación por vínculo en caso de uso) | `GuardianPortalController::index` | `ListRepresentedStudentsQuery` |
| `/mis-representados/{student}` | GET | `my-students.show` | — (verificación por vínculo en caso de uso) | `GuardianPortalController::show` | `ShowStudentPortalQuery` |
| `/mis-representados/{student}/documentos/{document}/descargar` | GET | `my-students.documents.download` | `throttle:portal-downloads` (`30/min` por plantel + cuenta) | `GuardianPortalController::downloadDocument` | `DownloadStudentDocumentQuery` |

- `GuardianPortalController` ya está registrado en `MIGRATED_CONTROLLERS`
  (`LayersTest.php`, `A-05`) y seguirá invocando únicamente casos de uso de
  `GuardianPortal\Application`.
- Cabeceras de respuesta en `downloadDocument`:
  - `Content-Type: application/pdf`
  - `X-Content-Type-Options: nosniff`
  - `Content-Disposition: attachment; filename="..."`
  - `Cache-Control: private, no-store` (al ser PDF privado de un menor).
- Menú lateral (`Workspace`): no se agregan entradas nuevas — «Mis
  representados» (`my-students.index`) y «Citaciones» (`summons.index`) ya
  existen y mantienen paridad 100 % con `NavigationRouteParityTest`.

## Datos

Ninguna tabla ni migración nueva (`ADR 0009`). Toda la información se lee bajo
las políticas RLS existentes de `students`, `guardians`, `guardianships`,
`enrollments`, `school_years`, `terms`, `sections`, `evaluation_plans`,
`evaluation_activities`, `activity_grades`, `student_marks`, `revisions`,
`pending_groups`, `attendance_sessions`, `attendance_records`,
`issued_documents`, `summons` y `correction_requests`.

## Patrones aplicados

| Patrón | Fuerza que resuelve (C-05) |
|--------|----------------------------|
| **Composite View Module without Tables (ADR 0009)** | Compone datos de 8 módulos sin crear tablas duplicadas ni romper `A-06` ni engordar controladores (`A-05`). |
| **Ports & Adapters (`*Port` / `*Adapter`)** | Permite probar todas las reglas del portal (`AcademicYearSelector`, `AcademicProgressPolicy`, propiedad, privacidad) en memoria sin base de datos. |
| **Batch Read Queries (`forStudents` / `pendingCountsForStudents` / `validCountsForStudents`)** | Mantiene el número de consultas SQL acotado y constante para cumplir `< 300 ms` sin N+1 (`POR-NF02`). |
| **Zero-Oracle Ownership Guard** | Verifica vínculo familiar antes de consultar cualquier módulo y responde `403`/`404` homogéneo ante estudiantes o documentos ajenos, anulados o vencidos (`POR-R04.4`, `POR-R07.2`). |

## Modelo de amenazas (STRIDE)

| Amenaza | Vector | Mitigación | Verificado por |
|---------|--------|------------|----------------|
| **S**poofing | Representante manipula `{student}`, `{document}` o `school_year_id` en la URL para ver notas, asistencia o PDFs de otro alumno. | `GuardianIdentityPort::showRepresentedStudent($accountId, $studentId)` exige vínculo real en el plantel abierto; `DownloadValidStudentDocumentQuery` verifica `$document->studentId === $studentId` y estado `Valid` (`POR-R04.4`, `POR-R07.1`, `POR-R07.2`). | `GuardianPortalHttpTest`, `GuardianPortalSecurityTest` |
| **T**ampering | Representante intenta forzar emisión de boletas o editar notas/asistencia/citaciones desde rutas del portal. | `GuardianPortal` es 100 % de solo lectura (`GET` únicamente); ninguna ruta del portal acepta escrituras salvo la existente `POST /mis-representados/correcciones` (`EST-R08.4`). | `LayersTest`, `GuardianPortalSecurityTest` |
| **R**epudiation | Dudas sobre accesos o descargas de documentos oficiales. | Los PDFs entregados son los mismos documentos inmutables emitidos y auditados en `SPEC-012` (con código QR verificable); no se crean copias alterables. | `GuardianPortalHttpTest` |
| **I**nformation disclosure | Exposición de ficha médica (`allergies`, `medications`, `blood_type`), notas/asistencia de otros alumnos, datos de contacto privados de otros representantes, documentos anulados/vencidos, o cruce entre planteles en cuenta multi-plantel. | DTOs explícitos sin campos médicos ni emails/teléfonos de otros representantes (`POR-R07.3`, `S-10`); filtro estricto `DocumentStatus::Valid` (`POR-R04.2`); RLS en PostgreSQL directo y PgBouncer (`POR-R07.4`); `Cache-Control: private, no-store` en descargas PDF. | `GuardianPortalSecurityTest`, `GuardianPortalIsolationTest` (Postgres + PgBouncer) |
| **D**enial of service | Descargas masivas de PDFs o consultas N+1 al abrir un estudiante con 12 materias × 3 lapsos. | Rate limiter `portal-downloads` (`30/min` por plantel + cuenta, `POR-NF01`); consultas en bloque sin N+1 verificadas `< 300 ms` (`POR-NF02`). | `GuardianPortalSecurityTest`, `GuardianPortalPerformanceTest` |
| **E**levation of privilege | Usuario sin vínculo familiar (Estudiante, Docente, otro Representante) accede al portal, o acceso mientras el plantel está inactivo. | Verificación obligatoria del vínculo en `ShowRepresentedStudentQuery` / `GuardianStudentsQuery`; `ResolveTenant` bloquea planteles inactivos con `404` (`RSP-R08`, `POR-R07.5`). | `GuardianPortalSecurityTest`, `NavigationRouteParityTest` |

## Errores

| Excepción de dominio | HTTP | Mensaje al usuario |
|----------------------|------|--------------------|
| `AuthorizationDenied` (cuenta sin vínculo con el estudiante o sin acceso al portal) | `403` | No tienes permiso para consultar la información de este estudiante. |
| `DocumentNotFound` / `NotFound` (documento inexistente, de otro estudiante, anulado o vencido; plantel inactivo) | `404` | No se encontró el documento solicitado. |
| Rate limit excedido en descarga (`portal-downloads`) | `429` | Demasiadas descargas seguidas. Intenta nuevamente en un minuto. |

## Estrategia de pruebas

- **Dominio (unit puro, `tests/Unit/GuardianPortal/Domain/`):** `AcademicYearSelectorTest` (orden, año activo por defecto, años cerrados, retirados, sin inscripciones) y `AcademicProgressPolicyTest` (etiquetado «en curso» de lapsos abiertos, ocultamiento de definitivas provisionales, materias sin notas).
- **Aplicación (unit en memoria, `tests/Unit/GuardianPortal/Application/`):** `GuardianPortalUseCasesTest` (`ListRepresentedStudentsQuery`, `ShowStudentPortalQuery` en Inicial/Primaria/Media + pendientes + asistencia + documentos vigentes + citaciones, `DownloadStudentDocumentQuery` bloqueando anulados/vencidos/ajenos).
- **Feature HTTP y Seguridad (`tests/Feature/GuardianPortal/`):**
  - `GuardianPortalHttpTest`: flujo completo en los 3 niveles (Inicial, Primaria, Media con revisión y pendientes), cambio de año escolar, estudiante retirado, asistencia + riesgo `< 75 %`, descarga PDF vigente con cabeceras seguras, citaciones, correcciones e inicio `/guardian` enriquecido.
  - `GuardianPortalSecurityTest`: IDOR sobre otro estudiante y documentos ajenos, rechazo de documentos anulados/vencidos, ausencia total de campos médicos y correos de terceros en props Inertia, rate limit `30/min` en descarga, bloqueo en plantel inactivo (`404`).
- **Aislamiento RLS (`tests/Isolation/GuardianPortalIsolationTest.php`):** misma cuenta representante con hijos en dos planteles distintos bajo PostgreSQL directo y PgBouncer (`phpunit.pgbouncer.xml`), verificando cero fuga en listado, notas, asistencia, citaciones y descarga de PDFs.
- **Rendimiento (`tests/Feature/GuardianPortal/GuardianPortalPerformanceTest.php`, `--group=perf`):** estudiante de Media General con 12 materias × 3 lapsos + asistencia + documentos + citaciones en `< 300 ms` y número acotado de consultas SQL sin N+1.
- **Navegador (`tests/Browser/GuardianPortalTest.php`):** `axe-core` WCAG 2.1 AA en `/guardian`, `/mis-representados` y `/mis-representados/{student}` a 1280 px y 360 px sin desbordamiento horizontal.
- **Arquitectura (`tests/Architecture/LayersTest.php`):** `GuardianPortal` sin `Infrastructure/Persistence`, los módulos base nunca importan `GuardianPortal`, y `GuardianPortalController` sigue protegido en `MIGRATED_CONTROLLERS`.

## Decisiones y alternativas

Ver [ADR 0009](../adr/0009-vistas-compuestas.md) (módulo de vista compuesta sin
tablas). No se requiere un ADR nuevo porque no se alteran decisiones previas ni
se introducen patrones fuera de los ya aceptados.

## Riesgos y plan de rollback

### Riesgos

1. **Regresión en tests de `Workspace` (`ShowHomeTest`, `HomeVisibilityTest`):** al enriquecer el bloque `MyStudents` en `ShowHomeQuery` y `StudentsSource`, se deben mantener compatibles los campos existentes (`id`, `name`, `relationship`, `isLegal`) añadiendo los nuevos campos (`gradeLabel`, `attendanceAtRisk`, `pendingSummonsCount`, `validDocumentsCount`) de forma aditiva.
2. **Consultas N+1 en Media General (12 materias × 3 lapsos):** `StudentAcademicProgressQuery` debe cargar todos los planes del año/sección, todas las actividades de esos planes y todas las calificaciones del estudiante en 3 consultas `WHERE IN`, nunca dentro de un bucle por materia.
3. **Almacenamiento privado en descargas PDF:** `DownloadValidStudentDocumentQuery` debe verificar pertenencia (`student_id`) y vigencia (`Valid`) antes de tocar `DocumentStorage`, devolviendo `404` homogéneo para evitar enumeración de IDs.

### Plan de rollback

- Cero migraciones de base de datos: revertir los cambios de código y vistas devuelve el sistema al estado exacto de `SPEC-019` sin impacto alguno en el esquema ni en datos persistidos.
