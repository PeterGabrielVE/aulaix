---
spec: 020-portal-representante
prefijo: POR
estado: implementada
fecha: 2026-12-02
aprobada: 2026-12-02
backlog: F2-07
módulo: GuardianPortal (nuevo, vista compuesta sin tablas — ADR 0009)
depende-de: 007-anio-escolar, 008-estructura-academica, 009-estudiantes, 010-inscripcion, 011-evaluacion, 012-documentos, 013-layout-menu, 015-rls-transaccion, 016-revision-pendientes, 018-asistencia, 019-notificaciones
la-usan: portal móvil futuro, facturación para familias (F2-15 – F2-18)
---

# Requisitos — Portal del Representante

## Contexto

Con el núcleo académico y operativo de la Fase 1 y el inicio de la Fase 2 ya
construidos (estudiantes, inscripciones, evaluación en los tres niveles,
revisión y materias pendientes, documentos oficiales con QR, asistencia y
notificaciones/citaciones), los representantes vinculados solo pueden ver hoy
los datos personales básicos de sus representados y enviar solicitudes de
corrección (`SPEC-009 EST-R08`), además de leer notificaciones y responder
citaciones (`SPEC-019`). No disponen todavía de un espacio unificado para
consultar las notas, el seguimiento de asistencia, las boletas y constancias
emitidas por el plantel ni el resumen integral de cada hijo o representado
(backlog **F2-07**).

Esta spec amplía la experiencia de «Mis representados» y el inicio del
Representante para ofrecer una vista académica y documental completa de solo
lectura (apoyada en las acciones ya existentes de corrección de datos y
respuesta a citaciones), respetando estrictamente la privacidad de los menores
y el aislamiento entre planteles.

## Alcance

- **Incluye:**
  - Resumen enriquecido de cada representado en «Mis representados» y en el
    inicio del Representante (`NAV-R08`).
  - Vista integral por estudiante con pestañas o secciones claras: datos
    personales y correcciones (`EST-R08`), calificaciones (Inicial, Primaria y
    Media General, incluida revisión y materias pendientes de `SPEC-016`),
    asistencia y alertas `< 75 %` (`SPEC-018`), documentos oficiales vigentes
    emitidos por el plantel con descarga segura del PDF inmutable (`SPEC-012`),
    y citaciones asociadas (`SPEC-019`).
  - Selector de año escolar para consultar el año activo y el histórico de años
    cerrados en los que el estudiante estuvo inscrito (incluso si fue retirado
    del plantel).
  - Control de acceso por vínculo familiar verificado, protección contra IDOR
    en consultas y descargas, y aislamiento multi-tenant bajo PostgreSQL RLS.
- **Excluye:**
  - Emisión de boletas o constancias nuevas por parte del representante
    (sigue siendo facultad exclusiva del personal con `emitir-documentos`,
    `SPEC-012`).
  - Bandeja de solicitudes de constancias (podrá especificarse aparte si se
    prioriza).
  - Estados de cuenta y registro de pagos de mensualidades (`Billing`,
    `F2-15` – `F2-18`; implementado aparte en `SPEC-022`, enlazado desde la
    cabecera de `/mis-representados/{student}` cuando el plantel es `privada` o
    `subvencionada`).
  - Ficha de salud / alergias / condiciones médicas del estudiante (permanece
    oculta para representantes según `EST-R08.3`).
  - Mensajería libre o chat directo con docentes (fuera de alcance; la
    comunicación formal sigue siendo por citaciones y comunicados de
    `SPEC-019`).
  - Portal propio para la cuenta de Estudiante (sigue fuera de alcance hasta
    que se habilite la cuenta estudiantil).

## Decisiones de producto incorporadas (2026-12-02)

| Pregunta | Decisión aprobada |
|----------|-------------------|
| Q1 — Calificaciones del lapso abierto vs. cerrado | Mostrar las notas de actividades ya cargadas en el lapso abierto con un indicador claro de «en curso» (provisional), junto con los resultados definitivos de los lapsos cerrados y del año. |
| Q2 — Acceso a documentos oficiales (`SPEC-012`) | Permitir descargar **boletas (por lapso y final) y constancias vigentes** (no anuladas ni vencidas) ya emitidas por el plantel, entregando el PDF inmutable almacenado; nunca permitir generar documentos nuevos ni descargar documentos anulados o vencidos. |
| Q3 — Alcance por tipo de vínculo (`is_legal`) | Todo representante con cuenta vinculada al estudiante accede a su seguimiento académico y documental (coherente con `EST-R08.2`), manteniendo oculta la ficha médica y preservando las reglas de citaciones de `SPEC-019`. |
| Q4 — Histórico de años cerrados y estudiantes retirados | Incluir selector de año escolar (año activo por defecto + años cerrados donde el estudiante estuvo inscrito) y permitir consultar el histórico en solo lectura incluso si el estudiante fue retirado del plantel. |

## Glosario

| Término | Significado |
|---------|-------------|
| Representante vinculado | Cuenta de usuario activa en el plantel vinculada a un registro de representante asociado al estudiante en ese mismo plantel (`EST-R08.2`). |
| Año consultado | Año escolar del plantel seleccionado en el portal del estudiante: el año activo por defecto (si el estudiante tiene inscripción en él) o el año más reciente con inscripción válida del estudiante; el representante puede cambiar entre los años en los que el estudiante estuvo inscrito. |
| Calificación en curso | Nota de actividad o avance registrado dentro de un lapso todavía abierto; es informativa y puede cambiar hasta el cierre del lapso. |
| Documento descargable | Boleta (de lapso o final) o constancia ya emitida por el plantel para ese estudiante (`SPEC-012`) cuyo estado es `vigente` (no anulada y no vencida a la fecha actual). |

## Requisitos

### POR-R01 — Listado de representados y selector de año escolar

**Historia:** Como Representante, quiero ver en un solo lugar a todos mis
representados con su ubicación académica actual y poder navegar por sus años
escolares cursados en el plantel, incluso si alguno ya fue retirado.

**Criterios de aceptación (EARS):**

- **POR-R01.1** — Cuando un representante vinculado abre «Mis representados»,
  el sistema deberá mostrar cada estudiante vinculado a su cuenta en el plantel
  abierto con nombre completo, identificación, estado (`activo`, `retirado` o
  `egresado`), grado y sección vigentes (si tiene inscripción en el año
  activo), indicador de alerta de asistencia `< 75 %` (si aplica) y conteo de
  citaciones pendientes.
- **POR-R01.2** — Cuando el representante abre la vista de un representado, el
  sistema deberá mostrar un selector con los años escolares del plantel en los
  que el estudiante tiene al menos una inscripción no anulada (del más reciente
  al más antiguo), seleccionando por defecto el año activo si el estudiante
  está inscrito en él o, en su defecto, el último año cursado.
- **POR-R01.3** — Cuando el representante elige otro año escolar del selector,
  el sistema deberá actualizar las secciones de calificaciones, asistencia y
  documentos para corresponder exactamente a ese año escolar.
- **POR-R01.4** — Mientras un representado se encuentre en estado `retirado` o
  `egresado`, el sistema deberá permitir consultar su histórico de años
  cursados, notas, asistencia y documentos vigentes en modo solo lectura.
- **POR-R01.5** — Si el estudiante no tiene ninguna inscripción válida en el
  plantel todavía, entonces el sistema deberá mostrar su ficha básica y un
  estado vacío claro en las secciones académicas, sin errores.

### POR-R02 — Calificaciones y progreso académico por nivel

**Historia:** Como Representante, quiero consultar las calificaciones de mi
representado adaptadas a su nivel educativo (Inicial, Primaria o Media
General), distinguiendo claramente lo que está en curso de lo ya cerrado.

**Criterios de aceptación (EARS):**

- **POR-R02.1** — Para un estudiante inscrito en **Educación Media General** en
  el año consultado, el sistema deberá mostrar por cada materia del pensum:
  las actividades evaluadas y notas cargadas por lapso (`1`–`20`, `NP`, `NA`),
  el promedio de cada lapso, la calificación definitiva del año (cuando exista)
  y, si aplica, la nota de **prueba de revisión** (`SPEC-016`).
- **POR-R02.2** — Para un estudiante inscrito en **Educación Primaria** en el
  año consultado, el sistema deberá mostrar por cada lapso el literal obtenido
  (`A`–`E`) y su observación descriptiva, junto con el literal definitivo anual
  y el resultado de prosecución cuando existan.
- **POR-R02.3** — Para un estudiante inscrito en **Educación Inicial** en el
  año consultado, el sistema deberá mostrar el informe descriptivo registrado
  por cada lapso y el cierre anual cuando existan.
- **POR-R02.4** — Mientras un lapso esté en estado `abierto`, el sistema deberá
  mostrar las evaluaciones ya cargadas marcándolas explícitamente como **«en
  curso»** (provisionales), sin mostrar promedios definitivos del año ni
  boletas provisionales como si estuvieran cerradas.
- **POR-R02.5** — Donde el estudiante tenga **materias pendientes** asignadas
  en el año consultado (`SPEC-016`), el sistema deberá mostrar en una sección
  dedicada cada materia pendiente, su grado de origen, sus notas por lapso y su
  estado (aprobada, reprobada o en curso).
- **POR-R02.6** — Si una materia o lapso aún no tiene evaluaciones cargadas,
  entonces el sistema deberá indicar «Sin evaluaciones registradas» en lugar de
  mostrar ceros falsos o errores.

### POR-R03 — Seguimiento de asistencia y alertas de riesgo

**Historia:** Como Representante, quiero consultar la asistencia acumulada y el
detalle de inasistencias de mi representado para actuar a tiempo si su
asistencia se acerca al mínimo reglamentario del 75 %.

**Criterios de aceptación (EARS):**

- **POR-R03.1** — En la vista del representado para el año consultado, el
  sistema deberá mostrar el resumen de asistencia por lapso y acumulado anual:
  total de sesiones registradas, `Presente`, `Tardanza`, `Ausente`
  (injustificadas), `Justificada` y porcentaje de asistencia efectiva
  (`SPEC-018`).
- **POR-R03.2** — Donde el estudiante curse **Educación Media General**, el
  sistema deberá mostrar además el desglose de asistencia y porcentaje efectivo
  por materia del año consultado.
- **POR-R03.3** — Cuando la asistencia efectiva del estudiante sea
  estrictamente menor al **75,0 %** en el lapso actual, en el acumulado del año
  o en alguna materia de Media General, el sistema deberá mostrar un aviso
  informativo destacado de riesgo por inasistencia.
- **POR-R03.4** — El sistema deberá mostrar el listado cronológico reciente de
  inasistencias y tardanzas del estudiante en el año consultado (fecha, estado,
  materia si aplica y motivo/nota de justificación si fue justificada), sin
  exponer registros de otros estudiantes.

### POR-R04 — Documentos oficiales emitidos y descarga segura

**Historia:** Como Representante, quiero ver y descargar las boletas y
constancias vigentes que el plantel ya emitió para mi representado, sin tener
que pedir una copia física cada vez.

**Criterios de aceptación (EARS):**

- **POR-R04.1** — En la vista del representado, el sistema deberá listar los
  documentos oficiales **vigentes** (boletas por lapso, boletas finales y
  constancias no anuladas y no vencidas) emitidos por el plantel para ese
  estudiante en el año consultado (y constancias sin año o del año consultado),
  indicando tipo de documento, período, fecha de emisión, fecha de vencimiento
  (si aplica) y enlace de descarga.
- **POR-R04.2** — El sistema no deberá mostrar ni permitir descargar documentos
  **anulados** ni **vencidos**, ni ofrecer acciones para emitir o anular
  documentos desde el portal del representante.
- **POR-R04.3** — Cuando el representante solicita la descarga de un documento
  vigente de su representado, el sistema deberá entregar el PDF inmutable
  almacenado (`SPEC-012`) con cabeceras `Content-Type: application/pdf`,
  `X-Content-Type-Options: nosniff` y `Content-Disposition: attachment` con
  nombre de archivo seguro.
- **POR-R04.4** — Si un representante intenta descargar un documento que
  pertenece a otro estudiante que no representa, un documento de otro plantel,
  un documento anulado o un documento vencido, entonces el sistema deberá
  rechazar la petición con `403` o `404` sin filtrar existencia ni bytes del
  archivo.

### POR-R05 — Citaciones y correcciones integradas en la vista del estudiante

**Historia:** Como Representante, quiero ver en la ficha de cada representado
sus citaciones activas e históricas y poder pedir correcciones de sus datos
personales sin perder el contexto.

**Criterios de aceptación (EARS):**

- **POR-R05.1** — En la vista del representado, el sistema deberá mostrar las
  citaciones asociadas a ese estudiante (fecha/hora, lugar, motivo, estado y
  acuerdos registrados si está cerrada), ofreciendo un enlace directo a
  `/citaciones` para confirmar asistencia o solicitar reprogramación mientras
  existan citaciones en estado `pendiente`.
- **POR-R05.2** — El sistema deberá conservar en la vista del representado la
  ficha básica de datos personales (sin ficha de salud, `EST-R08.3`), la lista
  de representantes con su parentesco y si son representantes legales, y el
  formulario de solicitud de corrección de datos (`EST-R08.4`).

### POR-R06 — Inicio enriquecido del Representante (`NAV-R08`)

**Historia:** Como Representante, quiero ver desde la pantalla de inicio un
resumen útil de cada uno de mis representados y sus pendientes inmediatos para
ir directo a lo que requiere mi atención.

**Criterios de aceptación (EARS):**

- **POR-R06.1** — En el bloque «Mis representados» de la pantalla de inicio del
  Representante (`NAV-R08`), el sistema deberá mostrar por cada representado:
  nombre completo, grado y sección vigentes (si tiene inscripción en el año
  activo), indicador de riesgo de asistencia `< 75 %` (si aplica), cantidad de
  citaciones pendientes, cantidad de documentos vigentes disponibles y enlace
  directo a su vista en el portal.
- **POR-R06.2** — Donde el Representante tenga citaciones en estado `pendiente`
  o correcciones pendientes de revisión, el sistema deberá destacarlo en el
  inicio con enlace directo a `/citaciones` y `/mis-representados`.
- **POR-R06.3** — Mientras el Representante no tenga todavía ningún estudiante
  vinculado en el plantel, el sistema deberá conservar el mensaje claro de
  estado vacío sin errores (`NAV-R08.3`).

### POR-R07 — Autorización, privacidad de menores y aislamiento multi-tenant

**Historia:** Como Director y operador de plataforma, quiero garantía de que
un representante solo vea y descargue información de sus propios representados
dentro del plantel activo y jamás acceda a datos médicos ni a registros de
terceros.

**Criterios de aceptación (EARS):**

- **POR-R07.1** — El acceso a todas las rutas del portal (`/mis-representados`,
  `/mis-representados/{student}` y descarga de documentos del portal) deberá
  derivarse exclusivamente del vínculo real entre la cuenta autenticada y el
  estudiante en el plantel abierto (`EST-R08.2`), nunca de parámetros enviados
  por el cliente ni de un rol genérico sin vínculo.
- **POR-R07.2** — Si un usuario autenticado que no es representante de ese
  estudiante (incluido otro Representante, un Estudiante o un miembro del
  personal sin vínculo familiar) intenta abrir `/mis-representados/{student}` o
  descargar uno de sus documentos por la ruta del portal, entonces el sistema
  deberá rechazarlo con `403` o `404`.
- **POR-R07.3** — Ninguna respuesta del portal (listado, vista del estudiante,
  inicio ni descargas) deberá exponer datos médicos (`allergies`,
  `medical_conditions`, `medications`, `blood_type`, `doctor_*`), notas o
  asistencia de otros estudiantes ni correos/teléfonos privados de otros
  representantes (`EST-R08.3`, `S-10`).
- **POR-R07.4** — Todas las consultas del portal deberán ejecutarse bajo el
  plantel resuelto por subdominio y Row Level Security (`S-01`, `S-02`), de
  modo que un representante con hijos en dos planteles distintos vea en cada
  subdominio únicamente los datos, notas, asistencia, citaciones y documentos
  del plantel abierto (verificado en PostgreSQL directo y PgBouncer).
- **POR-R07.5** — Mientras un plantel esté inactivo (`RSP-R08`), todas las
  rutas del portal y descargas de documentos deberán quedar bloqueadas (`404`
  por resolución de tenant inactivo).

## Requisitos no funcionales

- **POR-NF01** — **Rate limiting en descargas (S-06):** la descarga de PDFs
  desde el portal del representante deberá estar limitada a `30` peticiones por
  minuto por cuenta y plantel para evitar abuso o enumeración.
- **POR-NF02** — **Rendimiento y ausencia de N+1:** abrir la vista integral de
  un representado (ficha + calificaciones de hasta 12 materias × 3 lapsos +
  asistencia + documentos vigentes + citaciones) deberá completarse en menos de
  **300 ms** en pruebas de integración y con un número acotado y constante de
  consultas SQL (sin consultas N+1 por materia o actividad).
- **POR-NF03** — **Superficie mínima y arquitectura limpia (A-06, ADR 0009,
  S-10):** `GuardianPortal` no crea tablas ni escrituras propias; compone
  exclusivamente consultas públicas de la capa `Application` de los módulos
  dueños (`Students`, `Enrollment`, `AcademicCalendar`, `AcademicStructure`,
  `Evaluation`, `Attendance`, `Documents`, `Notifications`) y entrega al
  frontend únicamente DTOs explícitos (nunca modelos Eloquent).
- **POR-NF04** — **Accesibilidad móvil-primero (`Q-05` / SPEC-013):** el
  listado «Mis representados» y la vista integral del representado deberán
  pasar `axe-core` (WCAG 2.1 AA) sin violaciones críticas ni serias en 1280 px
  y 360 px sin desbordamiento horizontal, con navegación por teclado entre
  secciones y selector de año escolar accesible.

## Fuera de alcance y preguntas abiertas

No quedan preguntas bloqueantes abiertas tras las decisiones de producto
confirmadas el 2026-12-02.

## Matriz de trazabilidad

| Criterio | Test(s) |
|----------|---------|
| POR-R01.1 | `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R01.2 | `tests/Unit/GuardianPortal/Domain/AcademicYearSelectorTest.php` › «orders enrolled years newest first, defaults to active year and handles retired or unenrolled students»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R01.3 | `tests/Unit/GuardianPortal/Domain/AcademicYearSelectorTest.php` › «orders enrolled years newest first, defaults to active year and handles retired or unenrolled students»; `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R01.4 | `tests/Unit/GuardianPortal/Domain/AcademicYearSelectorTest.php` › «orders enrolled years newest first, defaults to active year and handles retired or unenrolled students»; `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R01.5 | `tests/Unit/GuardianPortal/Domain/AcademicYearSelectorTest.php` › «orders enrolled years newest first, defaults to active year and handles retired or unenrolled students»; `tests/Feature/Students/GuardianPortalTest.php` › «a guardian sees the basic record of its student, without health data» |
| POR-R02.1 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R02.2 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R02.3 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R02.4 | `tests/Unit/GuardianPortal/Domain/AcademicProgressPolicyTest.php` › «marks open terms as in-progress, hides provisional annual finals and avoids false zeros»; `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R02.5 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Unit/Evaluation/Application/StudentPendingsTest.php` › «shows each pending subject of the student with how it stands and its final grade after revision» |
| POR-R02.6 | `tests/Unit/GuardianPortal/Domain/AcademicProgressPolicyTest.php` › «marks open terms as in-progress, hides provisional annual finals and avoids false zeros» |
| POR-R03.1 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R03.2 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R03.3 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R03.4 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R04.1 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R04.2 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-R04.3 | `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R04.4 | `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-R05.1 | `tests/Feature/GuardianPortal/Infrastructure/PortalSourceQueriesTest.php` › «reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R05.2 | `tests/Feature/Students/GuardianPortalTest.php` › «a guardian sees the basic record of its student, without health data»; `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-R06.1 | `tests/Feature/Workspace/Infrastructure/HomeSourcesTest.php` › «gives a guardian its students and corrections waiting, or nothing before any link»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R06.2 | `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block» |
| POR-R06.3 | `tests/Feature/Workspace/Infrastructure/HomeSourcesTest.php` › «gives a guardian its students and corrections waiting, or nothing before any link»; `tests/Unit/Workspace/Domain/HomePlanTest.php` › «gives the Guardian its block even before any student is linked» |
| POR-R07.1 | `tests/Feature/GuardianPortal/GuardianPortalHttpTest.php` › «runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block»; `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-R07.2 | `tests/Unit/GuardianPortal/Application/GuardianPortalUseCasesTest.php` › «composes represented student cards, full multi-level portal view and ownership-checked PDF downloads»; `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-R07.3 | `tests/Feature/Workspace/HomeVisibilityTest.php` › «a Guardian sees its students by name and link, never their health data»; `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-R07.4 | `tests/Isolation/GuardianPortalIsolationTest.php` › «isolates guardian portal views and document downloads across institutions under PostgreSQL and PgBouncer» |
| POR-R07.5 | `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-NF01 | `tests/Feature/GuardianPortal/GuardianPortalSecurityTest.php` › «blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions» |
| POR-NF02 | `tests/Feature/GuardianPortal/GuardianPortalPerformanceTest.php` › «loads full 12-subject media general student portal within 300ms and bounded SQL queries» |
| POR-NF03 | `tests/Architecture/LayersTest.php` › «GuardianPortal has no tables nor writes of its own»; `tests/Architecture/LayersTest.php` › «the modules GuardianPortal composes never depend on it» |
| POR-NF04 | `tests/Browser/GuardianPortalTest.php` › «renders guardian home, represented list and student portal without axe accessibility violations at desktop and 360px» |
