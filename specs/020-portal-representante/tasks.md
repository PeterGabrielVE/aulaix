---
spec: 020-portal-representante
estado: implementando
fecha: 2026-12-02
aprobada: 2026-12-02
diseño: design.md
adr: ../adr/0009-vistas-compuestas.md
---

# Tareas — Portal del Representante

Reglas:

- Una tarea = un cambio pequeño, revisable y que deja la suite en verde.
- Cada tarea cita los criterios que cubre y el test que la verifica.
- Orden de dentro hacia fuera: dominio → consultas públicas en módulos dueños →
  aplicación → adaptadores de salida → adaptadores de entrada y UI.
- TDD (Q-02): primero el test en rojo.
- Marca `[x]` al terminar y añade el test a la matriz de `requirements.md`.

---

## PR A — Dominio puro, consultas públicas sin N+1, aplicación y adaptadores

- [x] **T-01** — Capa de dominio pura en `src/GuardianPortal/Domain/`:
  `AcademicYearSelector` (ordena años cursados de más reciente a más antiguo,
  selecciona el año activo por defecto o el último cursado, y maneja
  estudiantes retirados o sin inscripciones) y `AcademicProgressPolicy`
  (etiqueta lapsos abiertos como «en curso», oculta definitivas provisionales
  antes del cierre de los 3 lapsos y normaliza materias/lapsos sin notas sin
  ceros falsos).
  - Criterios: POR-R01.2, POR-R01.3, POR-R01.4, POR-R01.5, POR-R02.4, POR-R02.6
  - Tests:
    - `tests/Unit/GuardianPortal/Domain/AcademicYearSelectorTest.php` › «orders enrolled years newest first, defaults to active year and handles retired or unenrolled students»
    - `tests/Unit/GuardianPortal/Domain/AcademicProgressPolicyTest.php` › «marks open terms as in-progress, hides provisional annual finals and avoids false zeros»
  - Hecho cuando: todas las reglas de composición pasan sin Laravel y
    `LayersTest` confirma que `GuardianPortal\Domain` es PHP puro.

- [x] **T-02** — Consultas públicas en módulos dueños (en bloque, sin N+1,
  `A-06`):
  - `Evaluation`: `StudentAcademicProgressQuery` (Media General con actividades
    y notas por lapso + revisión + materias pendientes en consultas por lote;
    Primaria literales y observaciones; Inicial informes descriptivos);
  - `Attendance`: `StudentAttendancePortalQuery` (resúmenes por lapso, anual,
    por materia en Media General, riesgo `< 75 %` e historial reciente no
    presente);
  - `Documents`: `StudentValidDocumentsQuery` (solo `DocumentStatus::Valid`,
    más `validCountsForStudents` en bloque) y
    `DownloadValidStudentDocumentQuery` (verifica `student_id` y vigencia,
    devolviendo `DocumentNotFound` ante ajenos/anulados/vencidos);
  - `Notifications`: `StudentSummonsQuery` (citaciones por estudiante y
    `pendingCountsForStudents` en bloque);
  - `Enrollment`: `currentPlacementsForStudents` en
    `SectionEnrollmentsOnDateQuery`.
  - Criterios: POR-R01.1, POR-R02.1, POR-R02.2, POR-R02.3, POR-R02.5,
    POR-R03.1, POR-R03.2, POR-R03.3, POR-R03.4, POR-R04.1, POR-R04.2,
    POR-R04.4, POR-R05.1, POR-NF02
  - Test: `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»
  - Hecho cuando: todas las consultas pasan en PostgreSQL real sin romper
    ningún test existente de los módulos dueños.

- [x] **T-03** — Puertos y casos de uso de `src/GuardianPortal/Application/`:
  `GuardianIdentityPort`, `EnrollmentHistoryPort`, `AcademicProgressPort`,
  `AttendancePortalPort`, `ValidDocumentsPort`, `StudentSummonsPort`,
  `ListRepresentedStudentsQuery`, `ShowStudentPortalQuery` y
  `DownloadStudentDocumentQuery`, con fixtures en memoria PSR-4 en
  `tests/Fixtures/GuardianPortal/`.
  - Criterios: POR-R01.1 – R01.5, POR-R02.1 – R02.6, POR-R03.1 – R03.4,
    POR-R04.1 – R04.4, POR-R05.1, POR-R05.2, POR-R07.1 – R07.3, POR-NF03
  - Test: `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»
  - Hecho cuando: todos los casos de uso pasan en memoria respetando vínculo
    familiar, años cerrados/retirados y privacidad.

- [x] **T-04** — Adaptadores de salida, `GuardianPortalServiceProvider`,
  enriquecimiento del inicio del Representante (`Workspace`) y blindaje en
  `LayersTest.php`:
  - 6 adaptadores en `src/GuardianPortal/Infrastructure/` y registro de
    `GuardianPortalServiceProvider` en `bootstrap/providers.php`;
  - enriquecimiento aditivo del bloque `MyStudents` en `Workspace`
    (`StudentsSource`, `ShowHomeQuery`) con ubicación vigente, alerta de
    asistencia `< 75 %`, citaciones pendientes y documentos vigentes
    (`POR-R06`, `NAV-R08`);
  - regla en `tests/Architecture/LayersTest.php`: los módulos base nunca
    dependen de `GuardianPortal` y `GuardianPortal` no tiene persistencia
    propia (`ADR 0009`).
  - Criterios: POR-R06.1, POR-R06.2, POR-R06.3, POR-NF03
  - Test: `tests/Architecture/LayersTest.php` › «the modules GuardianPortal composes never depend on it»
  - Hecho cuando: DI resuelve todos los puertos, `Workspace` sigue 100 % en
    verde y `LayersTest` pasa en verde.

---

## PR B — HTTP, UI Inertia, accesibilidad, aislamiento RLS, rendimiento y cierre

- [ ] **T-05** — Adaptador HTTP, ruta de descarga PDF, rate limiting y pruebas
  de seguridad:
  - actualizar `GuardianPortalController` (`index`, `show`, `downloadDocument`)
    invocando únicamente casos de uso de `GuardianPortal\Application`;
  - añadir rate limiter `portal-downloads` (`30/min` por plantel + cuenta) en
    `AppServiceProvider` y ruta
    `GET /mis-representados/{student}/documentos/{document}/descargar`
    (`my-students.documents.download`) en `routes/web.php` con cabeceras
    `Content-Type: application/pdf`, `X-Content-Type-Options: nosniff` y
    `Cache-Control: private, no-store`.
  - Criterios: POR-R01.1 – R01.5, POR-R02.1 – R02.6, POR-R03.1 – R03.4,
    POR-R04.1 – R04.4, POR-R05.1, POR-R05.2, POR-R06.1 – R06.3,
    POR-R07.1 – R07.3, POR-R07.5, POR-NF01, POR-NF03
  - Tests:
    - `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block»
    - `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions»
  - Hecho cuando: flujos HTTP y controles de seguridad pasan en verde.

- [ ] **T-06** — Pantallas Inertia enriquecidas y prueba de accesibilidad
  (`axe-core`):
  - `resources/js/Pages/MyStudents/Index.vue` (tarjetas enriquecidas con grado,
    sección, alerta de asistencia `< 75 %`, citaciones pendientes y
    correcciones);
  - `resources/js/Pages/MyStudents/Show.vue` (selector de año escolar y
    secciones accesibles de Calificaciones por nivel + materias pendientes,
    Asistencia + riesgo `< 75 %` + historial, Documentos vigentes descargables,
    Citaciones con acceso rápido a `/citaciones` y Datos básicos + formulario
    de corrección);
  - `resources/js/Pages/Home/HomeScreen.vue` (bloque enriquecido del
    Representante con alertas, citaciones pendientes y documentos disponibles);
  - `tests/Browser/GuardianPortalTest.php` (`axe-core` en 1280 px y 360 px).
  - Criterios: POR-R01.1, POR-R01.2, POR-R02.1 – R02.4, POR-R03.1, POR-R03.3,
    POR-R04.1, POR-R05.1, POR-R06.1, POR-NF04
  - Test: `tests/Browser/GuardianPortalTest.php` › «renders guardian home, represented list and student portal without axe accessibility violations at desktop and 360px»
  - Hecho cuando: `npm run build` compila limpio y las pantallas pasan
    `axe-core` en escritorio y móvil 360 px sin desbordamiento horizontal.

- [ ] **T-07** — Aislamiento RLS multi-plantel (PostgreSQL + PgBouncer) y
  presupuesto de rendimiento:
  - `tests/Isolation/GuardianPortalIsolationTest.php`: cuenta representante con
    representados en dos planteles distintos bajo PostgreSQL directo y
    `phpunit.pgbouncer.xml`, verificando aislamiento total en listado, notas,
    asistencia, citaciones y descarga de PDFs;
  - `tests/Feature/GuardianPortal/GuardianPortalPerformanceTest.php`
    (`--group=perf`): vista integral de estudiante de Media General (12
    materias × 3 lapsos + asistencia + documentos + citaciones) en `< 300 ms`
    con número acotado de consultas SQL sin N+1.
  - Criterios: POR-R07.4, POR-NF02
  - Tests:
    - `tests/Isolation/GuardianPortalIsolationTest.php` › «isolates guardian portal views and document downloads across institutions under PostgreSQL and PgBouncer»
    - `tests/Feature/GuardianPortal/GuardianPortalPerformanceTest.php` › «loads full 12-subject media general student portal within 300ms and bounded SQL queries»
  - Hecho cuando: aislamiento pasa en Postgres y PgBouncer y el presupuesto de
    rendimiento pasa holgadamente.

- [ ] **T-08** — Cierre documental, trazabilidad 33/33 y `/security-review`
  (`S-12`):
  - actualizar enmiendas cruzadas en `specs/009-estudiantes/requirements.md`,
    `specs/012-documentos/requirements.md` y
    `specs/013-layout-menu/requirements.md` (`NAV-R08`);
  - completar las 33 filas de la matriz de trazabilidad en
    `specs/020-portal-representante/requirements.md`;
  - ejecutar `/security-review` (`S-12`: IDOR, descarga privada de PDFs,
    aislamiento multi-plantel, privacidad de menores sin datos médicos y rate
    limiting);
  - marcar `estado: implementada` en `requirements.md`, `design.md`,
    `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
  - Criterios: todos (`POR-R01.1` – `POR-R07.5`, `POR-NF01` – `POR-NF04`)
  - Test: `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php`
  - Hecho cuando: `SpecsTest` valida las 33/33 trazas y el checklist final
    está completo.

---

## Verificación final

- [ ] Suite de `GuardianPortal`, `Workspace`, `Students`, `Evaluation`, `Attendance`, `Documents` y `Notifications` en verde.
- [ ] Suite `--group=rls` en verde en PostgreSQL directo y bajo PgBouncer (`phpunit.pgbouncer.xml`).
- [ ] Suite `--group=perf` en verde (`GuardianPortalPerformanceTest`).
- [ ] `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php` en verde.
- [ ] `vendor/bin/pint --format agent` sin cambios pendientes y `npm run build` en verde.
- [ ] Matriz de trazabilidad completa (33/33 criterios).
- [ ] `/security-review` ejecutado y sin hallazgos críticos/altos/medios abiertos (S-12).
- [ ] `estado: implementada` actualizado en `requirements.md`, `design.md`, `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
