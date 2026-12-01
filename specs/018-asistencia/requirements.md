---
spec: 018-asistencia
prefijo: ASI
estado: implementada
fecha: 2026-11-30
aprobada: 2026-11-30
implementada: 2026-11-30
backlog: F2-03, F2-04
módulo: Attendance (nuevo)
depende-de: 005-auditoria, 007-anio-escolar (año activo y lapsos abiertos/cerrados), 008-estructura-academica (secciones, pensum, docente guía, docente por materia, grados coordinados), 009-estudiantes (ficha y retiros), 010-inscripcion (nómina inscrita por sección), 012-documentos (integración en boletas), 013-layout-menu (menú)
la-usan: 012-documentos (resumen de asistencia en boletas), portal del representante (F2-07), notificaciones (F2-05)
---

# Requisitos — Asistencia de estudiantes

## Contexto

Con toda la Fase 1 operativa —calendario escolar (SPEC-007), estructura
académica (SPEC-008), registro de estudiantes (SPEC-009), inscripción y
prosecución (SPEC-010), evaluación, revisión y pendientes (SPEC-011 y
SPEC-016) y documentos del plantel (SPEC-012)— el seguimiento cotidiano del
estudiantado requiere llevar el control sistemático de asistencia e
inasistencia (backlog `F2-03` y `F2-04`).

En el sistema educativo venezolano, la modalidad de control varía por nivel:
en Educación Inicial y Primaria el docente guía lleva una jornada diaria por
sección, mientras que en Media General cada docente controla la asistencia
en su materia dentro de cada sección. Además, el Reglamento General de la LOE
fija un mínimo referencial del **75 % de asistencia**, por lo que el plantel
necesita detectar a tiempo a los estudiantes en riesgo, gestionar
justificaciones con trazabilidad, proteger los lapsos cerrados frente a
cambios no autorizados y reflejar el resumen de asistencia en las boletas de
calificaciones.

## Alcance

- **Incluye:**
  - **Pase de lista diferenciado por nivel:**
    - jornada diaria por sección en Educación Inicial (Maternal y Preescolar)
      y Primaria;
    - sesión por sección, materia del pensum y fecha en Media General;
  - **Cuatro estados de asistencia:** `Presente`, `Ausente` (injustificada),
    `Tardanza` y `Justificada`, con motivo breve en texto plano al justificar
    (sin adjuntos);
  - **Control temporal por calendario escolar:** fechas dentro del lapso
    abierto del año activo y no futuras; bloqueo de escritura en lapsos
    cerrados salvo corrección por gestión con motivo obligatorio auditado;
    solo lectura en años cerrados;
  - **Justificación a posteriori** (individual sobre un asiento o aplicada a
    las ausencias existentes de un estudiante en una fecha o rango de
    fechas);
  - **Resúmenes, porcentaje efectivo y alertas de riesgo (< 75 %)** por
    lapso, acumulado anual y por materia en Media General, estrictamente
    informativos (no alteran automáticamente la prosecución de SPEC-010);
  - **Consulta en la ficha del estudiante** (SPEC-009), pantalla propia de
    asistencia y alertas en el menú lateral (SPEC-013), y **resumen de
    asistencia integrado en las boletas** por lapso y final (SPEC-012);
  - **Permisos `registrar-asistencia` y `gestionar-asistencia`**, alcance por
    rol (Docente guía/materia, Coordinador por grados, Director/Administrador
    en todo el plantel), auditoría y aislamiento multi-tenant (RLS).
- **Excluye:**
  - adjuntos o soportes digitales de justificaciones (p. ej. PDFs o fotos de
    reposos médicos): se evaluará en una iteración posterior;
  - envío automático de avisos o citaciones a representantes por inasistencia
    (`Notifications`, `F2-05` / `F2-06`);
  - consulta directa de asistencia por Representantes y Estudiantes (irá en
    el Portal del Representante, `F2-07`, consumiendo la consulta pública de
    este módulo);
  - asistencia de personal docente o administrativo (Fase 5);
  - toma de asistencia por código QR, biometría o modo sin conexión (Fase 4);
  - calendario de días feriados o bloques horarios por hora exacta (si un
    plantel realiza actividades en fin de semana, el pase de lista sigue
    permitido dentro de las fechas del lapso).

## Decisiones de producto incorporadas (2026-11-30)

| Tema | Decisión |
|------|----------|
| Modalidad por nivel | Diaria por sección en Educación Inicial y Primaria (docente guía); por sección y materia en Media General (docente de la materia). |
| Estados y justificaciones | 4 estados: `Presente`, `Ausente` (injustificada), `Tardanza` y `Justificada`. Justificar exige motivo breve en texto plano (1–300 caracteres); sin archivos adjuntos en esta spec. |
| Regla del 75 % y alertas | Porcentaje de asistencia efectiva = `(Presente + Tardanza + Justificada) / Total × 100`. Únicamente las ausencias injustificadas restan hacia el umbral del 75 %, mostrando siempre ambos conteos (injustificadas y justificadas) por separado. Las alertas son informativas y no cambian automáticamente la prosecución en SPEC-010. |
| Ventana de edición y lapsos cerrados | Solo fechas dentro del lapso abierto y no futuras (`<= hoy`). En lapsos cerrados solo puede corregir quien tenga `gestionar-asistencia` (dentro de su alcance), con motivo obligatorio auditado. En años cerrados es solo lectura. |
| Integración con boletas (SPEC-012) | Las boletas por lapso y finales emitidas en lo sucesivo incluyen el resumen de asistencia del período cuando existan registros, sin alterar boletas ya emitidas (inmutabilidad DOC-R05). |
| Fines de semana dentro del lapso (Q5) | Se permite registrar asistencia en cualquier fecha dentro del rango del lapso abierto y `<= hoy` (incluidos sábados en actividades especiales). |
| Docente guía en Media General (Q6) | El profesor guía de una sección de Media General puede consultar en solo lectura el resumen consolidado de su sección guiada (sin editar materias que no dicta). |

## Glosario

| Término | Significado |
|---------|-------------|
| Sesión de asistencia | Registro de pase de lista para una sección y una fecha concreta (diaria en Inicial/Primaria; asociada además a una materia del pensum en Media General) perteneciente a un lapso de un año escolar. |
| Asiento de asistencia | Estado individual registrado para un estudiante dentro de una sesión de asistencia (`Presente`, `Ausente`, `Tardanza` o `Justificada`), junto con su motivo u observación breve opcional. |
| Asistencia efectiva | Proporción de sesiones registradas en las que el estudiante no acumuló una inasistencia injustificada: `(Presente + Tardanza + Justificada) / Total × 100`. |
| Alerta de riesgo | Indicador visual asignado cuando la asistencia efectiva de un estudiante es estrictamente menor al **75 %** (con al menos una sesión registrada), ya sea en el lapso, en el acumulado del año o en una materia concreta de Media General. |
| Justificación a posteriori | Cambio posterior de un asiento en estado `Ausente` a `Justificada`, dejando constancia del motivo, autor y fecha de justificación. |
| Gestor de asistencia | Miembro del plantel con el permiso `gestionar-asistencia` (Administrador, Director, Coordinador dentro de sus grados, o miembro con el permiso asignado persona a persona). |

## Requisitos

### ASI-R01 — Modalidad de pase de lista por nivel educativo

**Historia:** Como Docente o Coordinador, quiero que el pase de lista se
adapte al nivel educativo de la sección, para tomar asistencia diaria en
Inicial y Primaria y por materia en Media General sin confusión.

**Criterios de aceptación (EARS):**

- **ASI-R01.1** — En secciones de Educación Inicial (Maternal y Preescolar) y
  Primaria, el sistema deberá registrar como máximo una sesión de asistencia
  por sección y fecha, sin materia asociada.
- **ASI-R01.2** — En secciones de Media General, el sistema deberá registrar
  como máximo una sesión de asistencia por sección, materia del pensum del
  grado y fecha.
- **ASI-R01.3** — Si se intenta registrar una sesión con materia en Inicial o
  Primaria, o sin materia —o con una materia que no pertenece al pensum de la
  sección— en Media General, entonces el sistema deberá rechazarlo.
- **ASI-R01.4** — Cuando un usuario autorizado abre la planilla de pase de
  lista de una sección (y materia en Media General) para una fecha dada, el
  sistema deberá cargar únicamente a los estudiantes con inscripción vigente
  en esa sección en esa fecha (excluyendo inscripciones anuladas y
  estudiantes retirados antes de esa fecha), precargando `Presente` si la
  sesión aún no existe o los estados guardados si ya fue registrada.

### ASI-R02 — Registro y edición del pase de lista en lapso abierto

**Historia:** Como Docente, quiero pasar lista de forma rápida para mi
sección o materia en una fecha del lapso abierto y corregir algún error el
mismo lapso, para mantener el registro diario al día.

**Criterios de aceptación (EARS):**

- **ASI-R02.1** — Cuando un usuario autorizado guarda el pase de lista de una
  sección (y materia en Media General) en una fecha válida de un lapso
  abierto del año activo, el sistema deberá persistir de forma atómica la
  sesión y los asientos de los estudiantes enviados con uno de los cuatro
  estados válidos (`Presente`, `Ausente`, `Tardanza` o `Justificada`).
- **ASI-R02.2** — Cuando un asiento se guarda con estado `Justificada`, el
  sistema deberá exigir un motivo en texto plano de 1 a 300 caracteres; para
  `Presente`, `Ausente` o `Tardanza`, la observación deberá ser opcional y no
  superar 300 caracteres.
- **ASI-R02.3** — Si no existe un año escolar activo o un lapso abierto, o si
  la fecha del pase de lista es futura (posterior al día en curso) o queda
  fuera del rango de fechas del lapso abierto, entonces el sistema deberá
  rechazar el registro.
- **ASI-R02.4** — Si el pase de lista incluye un estudiante que no tiene
  inscripción vigente en esa sección para la fecha indicada, o repite al
  mismo estudiante en la misma sesión, entonces el sistema deberá rechazarlo.
- **ASI-R02.5** — Mientras el lapso permanezca abierto, cuando un usuario
  autorizado guarda nuevamente la misma sesión (misma sección, fecha y, en
  Media General, misma materia), el sistema deberá actualizar los asientos
  existentes sin crear sesiones ni asientos duplicados.
- **ASI-R02.6** — Cuando un estudiante es retirado o cambiado de sección en
  una fecha posterior (SPEC-009 / SPEC-010), el sistema deberá conservar
  intactos sus asientos históricos de fechas anteriores.

### ASI-R03 — Justificación de inasistencias a posteriori

**Historia:** Como Coordinador o Director, quiero justificar una inasistencia
ya registrada (puntual o por un rango de días) dejando el motivo, para que
los reposos y permisos válidos queden reflejados correctamente.

**Criterios de aceptación (EARS):**

- **ASI-R03.1** — Cuando un gestor de asistencia justifica un asiento en
  estado `Ausente` indicando un motivo válido (1 a 300 caracteres), el
  sistema deberá actualizar el asiento a `Justificada`, registrar el motivo,
  el autor y la fecha/hora de la justificación.
- **ASI-R03.2** — Si se intenta justificar un asiento que no está en estado
  `Ausente`, o con un motivo vacío o mayor a 300 caracteres, entonces el
  sistema deberá rechazarlo.
- **ASI-R03.3** — Cuando un gestor de asistencia justifica las inasistencias
  de un estudiante en un rango de fechas (desde/hasta, de máximo 31 días y
  dentro del año escolar activo), el sistema deberá actualizar a
  `Justificada` únicamente los asientos en estado `Ausente` de ese estudiante
  dentro del rango y del alcance del gestor, sin modificar asientos
  `Presente` ni `Tardanza` ni crear asientos en días sin sesión registrada.
- **ASI-R03.4** — Si un rango de justificación abarca fechas de un lapso
  cerrado (con el año aún activo), el sistema deberá aplicar la justificación
  y registrar la intervención sobre lapso cerrado en la bitácora (SPEC-005).

### ASI-R04 — Protección de lapsos cerrados y años cerrados

**Historia:** Como Director, quiero que un lapso cerrado no pueda ser
alterado por descuido, pero que la dirección o coordinación pueda corregir un
error excepcional dejando rastro en la bitácora.

**Criterios de aceptación (EARS):**

- **ASI-R04.1** — Mientras un lapso esté cerrado, si un usuario sin el
  permiso `gestionar-asistencia` intenta registrar, editar o justificar
  asistencia en fechas de ese lapso, entonces el sistema deberá rechazarlo
  con `403`.
- **ASI-R04.2** — Mientras el año escolar siga activo y un lapso esté
  cerrado, cuando un gestor de asistencia (dentro de su alcance) registra o
  corrige una sesión de ese lapso indicando un motivo de corrección
  obligatorio (1 a 300 caracteres), el sistema deberá aplicar el cambio y
  registrar el evento en la bitácora con lapso, sección, materia (si aplica),
  fecha y motivo.
- **ASI-R04.3** — Si un gestor de asistencia intenta registrar o corregir una
  sesión de un lapso cerrado sin indicar motivo de corrección (o superando
  300 caracteres), entonces el sistema deberá rechazarlo.
- **ASI-R04.4** — Mientras un año escolar esté cerrado, el sistema deberá
  rechazar toda creación, edición o justificación de asistencia en cualquiera
  de sus lapsos, permitiendo únicamente la consulta.

### ASI-R05 — Resumen, porcentaje efectivo y alertas de riesgo (75 % LOE)

**Historia:** Como Coordinador, Director o Docente guía, quiero ver el
porcentaje de asistencia y las alertas de quienes bajan del 75 %, para
intervenir a tiempo antes de que pierdan el año por inasistencia.

**Criterios de aceptación (EARS):**

- **ASI-R05.1** — Para cada estudiante inscrito, el sistema deberá calcular
  por lapso y en el acumulado del año escolar: total de sesiones en las que
  tiene asiento, cantidad de `Presente`, `Tardanza`, `Ausente`
  (injustificadas), `Justificada` y el porcentaje de asistencia efectiva.
- **ASI-R05.2** — El sistema deberá calcular el porcentaje de asistencia
  efectiva como `(Presente + Tardanza + Justificada) / Total × 100`
  redondeado a 1 decimal, exponiendo siempre por separado las inasistencias
  injustificadas (`Ausente`) y las `Justificada`; cuando `Total = 0`, el
  porcentaje deberá ser nulo (sin dato) y no activar alerta.
- **ASI-R05.3** — Cuando un estudiante tenga al menos una sesión registrada y
  su asistencia efectiva sea estrictamente menor al **75,0 %** en el lapso o
  en el acumulado del año, el sistema deberá marcarlo en estado de **alerta
  de riesgo por inasistencia**.
- **ASI-R05.4** — En secciones de Media General, el sistema deberá calcular y
  mostrar además el resumen y porcentaje por materia, marcando alerta de
  riesgo si el estudiante cae por debajo del 75,0 % en el consolidado o en al
  menos una materia.
- **ASI-R05.5** — El sistema deberá mantener las alertas de riesgo como
  indicadores estrictamente informativos, sin modificar automáticamente el
  resultado de prosecución del estudiante en `Enrollment` (SPEC-010).
- **ASI-R05.6** — El sistema deberá proveer un panel de alertas y resumen por
  sección filtrable por año escolar, lapso, grado y sección (acotado al
  alcance del usuario), ordenado por defecto de menor a mayor porcentaje de
  asistencia para priorizar los casos en riesgo.

### ASI-R06 — Historial del estudiante y consulta pública entre módulos

**Historia:** Como Coordinador o Docente, quiero ver el historial completo de
asistencia de un estudiante desde su ficha, y que otros módulos puedan
consultar ese resumen sin acoplarse a tablas internas.

**Criterios de aceptación (EARS):**

- **ASI-R06.1** — Cuando un usuario autorizado consulta la ficha de un
  estudiante (SPEC-009), el sistema deberá mostrar el resumen de asistencia
  del año escolar activo (por lapso y acumulado, con indicador de riesgo si
  aplica) y un enlace o vista al detalle cronológico de asientos (fecha,
  materia si es Media, estado y motivo si existe).
- **ASI-R06.2** — El sistema deberá permitir consultar el resumen y detalle
  cronológico de asistencia de años escolares cerrados del estudiante en modo
  solo lectura.
- **ASI-R06.3** — El módulo `Attendance` deberá exponer una consulta pública
  de aplicación que devuelva el resumen de asistencia por estudiante, año
  escolar y lapso (y acumulado anual) en DTOs explícitos, lista para ser
  consumida por `Documents` (SPEC-012) y futuras vistas como el portal del
  representante (`F2-07`).

### ASI-R07 — Resumen de asistencia en boletas (SPEC-012)

**Historia:** Como Director o Coordinador, quiero que las boletas emitidas en
PDF reflejen las asistencias e inasistencias del estudiante, para entregar un
reporte completo a los representantes.

**Criterios de aceptación (EARS):**

- **ASI-R07.1** — Cuando se emite una boleta por lapso (individual o en lote,
  SPEC-012) y el estudiante cuenta con registros de asistencia en ese lapso,
  el PDF deberá incluir un bloque compacto con total de sesiones/jornadas,
  asistencias, inasistencias injustificadas, justificadas, tardanzas y
  porcentaje de asistencia efectiva.
- **ASI-R07.2** — Cuando se emite una boleta final del año (SPEC-012) y el
  estudiante cuenta con registros de asistencia en ese año escolar, el PDF
  deberá incluir el resumen de asistencia por lapso y el acumulado anual.
- **ASI-R07.3** — Si el estudiante no posee registros de asistencia en el
  período de la boleta emitida, el sistema deberá emitir la boleta sin
  errores omitiendo el bloque o mostrando «Sin registros», sin alterar ningún
  PDF previamente emitido (DOC-R05).

### ASI-R08 — Permisos, alcance por rol y entrada en el menú

**Historia:** Como Administrador del plantel, quiero que cada rol vea y opere
únicamente la asistencia de las secciones o materias que le corresponden, con
acceso directo desde el menú.

**Criterios de aceptación (EARS):**

- **ASI-R08.1** — El sistema deberá incorporar los permisos
  `registrar-asistencia` (asignado por defecto a Administrador, Director,
  Coordinador y Docente) y `gestionar-asistencia` (asignado por defecto a
  Administrador, Director y Coordinador), ambos asignables persona a persona
  a miembros activos del plantel (enmienda a `IAM-R11.1`).
- **ASI-R08.2** — Un Docente con `registrar-asistencia` (sin rol directivo ni
  coordinación) únicamente podrá registrar y editar en lapso abierto: (a) las
  secciones que guía en Educación Inicial y Primaria, y (b) las secciones y
  materias que dicta en Media General (`TeachingQuery`, SPEC-008). Además, si
  es docente guía de una sección de Media General, podrá consultar en solo
  lectura el resumen consolidado de su sección guiada. Sobre cualquier otra
  sección o materia el sistema deberá responder con `403`.
- **ASI-R08.3** — Un Coordinador (sin rol Administrador ni Director)
  únicamente podrá registrar, justificar, corregir en lapso cerrado y
  consultar asistencia de las secciones pertenecientes a los grados que
  coordina (`CoordinatedGradesQuery`, SPEC-008); fuera de esos grados el
  sistema deberá responder con `403`.
- **ASI-R08.4** — Un Administrador o Director con el permiso correspondiente
  podrá operar sobre todas las secciones y materias del plantel.
- **ASI-R08.5** — Si un usuario autenticado sin `registrar-asistencia` ni
  `gestionar-asistencia` (p. ej. un Representante o Estudiante) intenta
  acceder a cualquier ruta de asistencia, entonces el sistema deberá
  responder con `403`.
- **ASI-R08.6** — El menú lateral (SPEC-013, `NAV-R03`) deberá incluir la
  entrada «Asistencia» dentro del grupo académico, visible exactamente cuando
  el usuario posee `registrar-asistencia` o `gestionar-asistencia`.

### ASI-R09 — Auditoría y aislamiento multi-tenant

**Historia:** Como operador de plataforma y Director del plantel, quiero
garantía de que toda corrección sensible quede auditada y que ningún plantel
pueda ver ni tocar la asistencia de otro.

**Criterios de aceptación (EARS):**

- **ASI-R09.1** — El sistema deberá registrar en la bitácora (SPEC-005),
  dentro de la misma transacción: (a) cada sesión registrada o actualizada
  (evento a nivel de sesión, no por estudiante), (b) cada justificación a
  posteriori individual o por rango de fechas, y (c) cada creación o
  corrección realizada sobre un lapso cerrado, incluyendo actor, sección,
  materia (si aplica), lapso, fecha y motivo cuando corresponda.
- **ASI-R09.2** — Todas las tablas de asistencia deberán incluir
  `belongsToInstitution()` y Row Level Security habilitada (S-01), impidiendo
  cualquier lectura o escritura cruzada entre planteles tanto en PostgreSQL
  directo como a través de PgBouncer en modo transacción.
- **ASI-R09.3** — El sistema deberá resolver el plantel activo únicamente
  desde el subdominio de la petición (S-02), ignorando cualquier
  `institution_id` enviado en el cuerpo, cabeceras o query string.
- **ASI-R09.4** — Mientras un plantel esté inactivo (RSP-R08), el sistema
  deberá rechazar cualquier intento de registrar, editar, justificar o
  corregir asistencia.

## Requisitos no funcionales

- **ASI-NF01** — **Rendimiento del pase de lista:** abrir la planilla y
  guardar una sesión completa de 40 estudiantes deberá ejecutarse en menos de
  500 ms en el entorno de pruebas y con número acotado y constante de
  consultas SQL (sin consultas N+1 por estudiante).
- **ASI-NF02** — **Rendimiento de resúmenes y alertas:** calcular el resumen
  y detectar alertas de riesgo para una sección de 40 estudiantes con 60
  sesiones registradas deberá completarse en menos de 500 ms mediante
  agregación en base de datos.
- **ASI-NF03** — **Privacidad y superficie mínima (S-10):** las respuestas
  Inertia solo deberán exponer DTOs explícitos con los datos académicos de
  asistencia; jamás se serializarán modelos Eloquent ni datos médicos de la
  ficha de salud (SPEC-009).
- **ASI-NF04** — **Usabilidad y accesibilidad:** la planilla de pase de lista
  deberá ofrecer marcado rápido en un clic/toque (incluida acción «Marcar
  todos presentes»), ser operable por teclado y pasar la auditoría `axe-core`
  sin violaciones críticas ni serias (SPEC-013 / Q-05).

## Fuera de alcance y preguntas abiertas

Todas las decisiones de producto (incluidas Q5 y Q6) fueron confirmadas el
2026-11-30 antes de pasar a fase de diseño. No quedan preguntas abiertas
bloqueantes.

*Enmienda 2026-12-01 (SPEC-019, `NOT-R03.2`, `NOT-R03.3`, `NOT-R03.5`, ADR 0012 / ADR 0017): `RecordAttendanceSessionHandler` expone el punto de extensión opcional `AttendanceRecordedHook` para disparar alertas automáticas de riesgo `< 75 %` con enfriamiento de 7 días sin que `Attendance` dependa de `Notifications`.*

## Matriz de trazabilidad

| Criterio | Test(s) |
|----------|---------|
| ASI-R01.1 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Feature/Attendance/Infrastructure/AttendanceSessionRepositoryTest.php` › «persists sessions, enforces partial uniqueness and check constraints, and isolates by RLS» |
| ASI-R01.2 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Feature/Attendance/Infrastructure/AttendanceSessionRepositoryTest.php` › «persists sessions, enforces partial uniqueness and check constraints, and isolates by RLS» |
| ASI-R01.3 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Unit/Attendance/Application/LoadAttendanceSheetTest.php` › «loads eligible roster for date with present defaults or saved entries» |
| ASI-R01.4 | `tests/Unit/Attendance/Application/LoadAttendanceSheetTest.php` › «loads eligible roster for date with present defaults or saved entries»; `tests/Feature/Enrollment/Infrastructure/SectionEnrollmentsOnDateQueryTest.php` › «returns students actively enrolled in a section on a given date excluding annulments and prior withdrawals» |
| ASI-R02.1 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R02.2 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules» |
| ASI-R02.3 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules» |
| ASI-R02.4 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Feature/Enrollment/Infrastructure/SectionEnrollmentsOnDateQueryTest.php` › «returns students actively enrolled in a section on a given date excluding annulments and prior withdrawals» |
| ASI-R02.5 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R02.6 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Feature/Attendance/Infrastructure/AttendanceSummaryDirectoryTest.php` › «aggregates attendance summaries by term, year, subject and section across section moves» |
| ASI-R03.1 | `tests/Unit/Attendance/Application/JustifyAbsenceTest.php` › «justifies individual and date-range absences within scope and audits closed-term interventions»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R03.2 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Unit/Attendance/Application/JustifyAbsenceTest.php` › «justifies individual and date-range absences within scope and audits closed-term interventions» |
| ASI-R03.3 | `tests/Unit/Attendance/Domain/DateRangeTest.php` › «validates chronological order and enforces the 31-day maximum range»; `tests/Unit/Attendance/Application/JustifyAbsenceTest.php` › «justifies individual and date-range absences within scope and audits closed-term interventions» |
| ASI-R03.4 | `tests/Unit/Attendance/Application/JustifyAbsenceTest.php` › «justifies individual and date-range absences within scope and audits closed-term interventions»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R04.1 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions» |
| ASI-R04.2 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R04.3 | `tests/Unit/Attendance/Domain/AttendanceSessionTest.php` › «enforces level mode, justification notes, closed-term reasons and idempotent entry updates»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R04.4 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs» |
| ASI-R05.1 | `tests/Unit/Attendance/Domain/AttendanceSummaryTest.php` › «computes effective attendance percentage and flags risk strictly below 75 percent»; `tests/Feature/Attendance/Infrastructure/AttendanceSummaryDirectoryTest.php` › «aggregates attendance summaries by term, year, subject and section across section moves» |
| ASI-R05.2 | `tests/Unit/Attendance/Domain/AttendanceSummaryTest.php` › «computes effective attendance percentage and flags risk strictly below 75 percent» |
| ASI-R05.3 | `tests/Unit/Attendance/Domain/AttendanceSummaryTest.php` › «computes effective attendance percentage and flags risk strictly below 75 percent»; `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs» |
| ASI-R05.4 | `tests/Feature/Attendance/Infrastructure/AttendanceSummaryDirectoryTest.php` › «aggregates attendance summaries by term, year, subject and section across section moves»; `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs» |
| ASI-R05.5 | `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs»; `tests/Architecture/LayersTest.php` › «the modules Attendance builds on never depend on it» |
| ASI-R05.6 | `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R06.1 | `tests/Feature/Attendance/AttendanceHttpTest.php` › «shows attendance summary card on student profile without exposing medical data»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R06.2 | `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs» |
| ASI-R06.3 | `tests/Unit/Attendance/Application/AttendanceSummaryAndAlertsTest.php` › «builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs»; `tests/Architecture/LayersTest.php` › «the modules Attendance builds on never depend on it» |
| ASI-R07.1 | `tests/Feature/Attendance/AttendanceReportCardIntegrationTest.php` › «includes attendance summary in term, final and batch report cards without breaking empty periods or altering prior PDFs» |
| ASI-R07.2 | `tests/Feature/Attendance/AttendanceReportCardIntegrationTest.php` › «includes attendance summary in term, final and batch report cards without breaking empty periods or altering prior PDFs» |
| ASI-R07.3 | `tests/Feature/Attendance/AttendanceReportCardIntegrationTest.php` › «includes attendance summary in term, final and batch report cards without breaking empty periods or altering prior PDFs» |
| ASI-R08.1 | `tests/Feature/Attendance/Infrastructure/GrantAttendancePermissionsMigrationTest.php` › «grants registrar-asistencia and gestionar-asistencia to existing institutions and rolls back cleanly» |
| ASI-R08.2 | `tests/Unit/Attendance/Domain/AttendanceScopePolicyTest.php` › «enforces role and grade scope including read-only homeroom view for Media General guides»; `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions» |
| ASI-R08.3 | `tests/Unit/Attendance/Domain/AttendanceScopePolicyTest.php` › «enforces role and grade scope including read-only homeroom view for Media General guides»; `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions» |
| ASI-R08.4 | `tests/Unit/Attendance/Domain/AttendanceScopePolicyTest.php` › «enforces role and grade scope including read-only homeroom view for Media General guides»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R08.5 | `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions» |
| ASI-R08.6 | `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions»; `tests/Feature/Workspace/LayoutPropsTest.php` › «groups the menu, with links and the current screen marked» |
| ASI-R09.1 | `tests/Unit/Attendance/Application/RecordAttendanceSessionTest.php` › «records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail» |
| ASI-R09.2 | `tests/Feature/Attendance/Infrastructure/AttendanceSessionRepositoryTest.php` › «persists sessions, enforces partial uniqueness and check constraints, and isolates by RLS»; `tests/Isolation/AttendanceIsolationTest.php` › «isolates attendance sessions and records across institutions under PostgreSQL and PgBouncer» |
| ASI-R09.3 | `tests/Isolation/AttendanceIsolationTest.php` › «isolates attendance sessions and records across institutions under PostgreSQL and PgBouncer» |
| ASI-R09.4 | `tests/Feature/Attendance/AttendancePermissionsHttpTest.php` › «enforces role and scope permissions across routes, menu visibility and inactive institutions» |
| ASI-NF01 | `tests/Feature/Attendance/AttendancePerformanceTest.php` › «meets roll-call and risk-alerts latency and query-count budgets» |
| ASI-NF02 | `tests/Feature/Attendance/AttendancePerformanceTest.php` › «meets roll-call and risk-alerts latency and query-count budgets» |
| ASI-NF03 | `tests/Feature/Attendance/AttendanceHttpTest.php` › «runs end-to-end roll call, closed-term correction, justifications, student history and audit trail»; `tests/Feature/Attendance/AttendanceHttpTest.php` › «shows attendance summary card on student profile without exposing medical data» |
| ASI-NF04 | `tests/Browser/AttendanceTest.php` › «records roll call quickly, reviews risk alerts and passes axe accessibility checks» |
