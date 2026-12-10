---
spec: 019-notificaciones
prefijo: NOT
estado: implementada
fecha: 2026-11-30
aprobada: 2026-11-30
backlog: F2-05, F2-06
módulo: Notifications (nuevo)
depende-de: 005-auditoria, 007-anio-escolar (cierre/reapertura de lapso), 008-estructura-academica (secciones, docentes, grados coordinados), 009-estudiantes (representantes y cuentas vinculadas), 010-inscripcion (nómina por sección/grado/nivel), 012-documentos (emisión de boletas), 013-layout-menu (barra superior y menú), 015-rls-transaccion (cola multi-tenant RLT-R03), 018-asistencia (alertas < 75 %)
la-usan: portal del representante (F2-07), integraciones WhatsApp (F6-06)
---

# Requisitos — Notificaciones internas, correo y citaciones

## Contexto

Con el calendario escolar (SPEC-007), la gestión de estudiantes y
representantes (SPEC-009), las inscripciones (SPEC-010), la evaluación
(SPEC-011 / SPEC-016), los documentos con QR (SPEC-012) y el control de
asistencia con alertas del 75 % (SPEC-018) ya implementados, el plantel
necesita un canal oficial de comunicación interna y externa (backlog `F2-05`
y `F2-06`) que evite depender de chats informales sin trazabilidad:

- **Avisos automáticos del sistema** ante hitos críticos (cierre/reapertura
  de lapso, estudiante en riesgo de inasistencia `< 75 %` con enfriamiento
  para no saturar, boleta recién emitida y movimiento de citaciones).
- **Citaciones formales a representantes** con ciclo de vida completo
  (convocatoria, confirmación o solicitud de reprogramación por el
  representante, y cierre con asistencia y acuerdos breves).
- **Comunicados / circulares del plantel** dirigidos a todo el plantel, a un
  nivel, un grado o una sección, con conteo de lectura y envío asíncrono por
  correo electrónico.

## Alcance

- **Incluye:**
  - **Bandeja interna de notificaciones** en la barra superior (con contador
    de no leídas), listado paginado con filtro «Todas / No leídas» y marcado
    de lectura individual o masivo;
  - **Envío asíncrono de correo electrónico** mediante cola multi-tenant
    (`RLT-R03.2` y `RSP-R08.5`), con preferencias básicas de correo por
    usuario y un puerto de entrega extensible a futuros canales como WhatsApp
    (`F6-06`);
  - **Disparadores automáticos:**
    - cierre o reapertura de lapso (SPEC-007) → Docentes y Coordinadores;
    - alerta de riesgo por inasistencia `< 75 %` al guardar pase de lista
      (SPEC-018) → Coordinador del grado (o Dirección) y representantes, con
      período de enfriamiento de **7 días** por estudiante y lapso;
    - emisión de boleta por lapso o final (SPEC-012) → representantes del
      estudiante (aviso sin PDF adjunto ni calificaciones en el correo);
    - creación, reprogramación y cancelación de citaciones → representantes
      (y solicitud de reprogramación → emisor);
  - **Citaciones a representantes (`F2-06`):** creación acotada al alcance
    del rol, confirmación o solicitud de reprogramación por el representante,
    reprogramación, cierre (`asistio` / `no_asistio`) con acuerdos breves y
    cancelación con motivo obligatorio;
  - **Comunicados / circulares del plantel:** envío inmutable por audiencia
    (`todo_el_plantel`, `nivel`, `grado`, `seccion`) y roles destinatarios
    (`representantes`, `docentes`, `ambos`), deduplicación de destinatarios y
    seguimiento de lecturas;
  - **Permisos `crear-citaciones` y `enviar-comunicados`**, entradas en menú
    y barra superior, auditoría y aislamiento multi-tenant (RLS en PostgreSQL
    y PgBouncer).
- **Excluye:**
  - integración con WhatsApp Business API o SMS (`F6-06`, se conectará más
    adelante mediante el puerto de canales);
  - notificaciones push móviles (`F7-01`);
  - mensajería directa / chat bidireccional libre entre docentes y
    representantes;
  - archivos adjuntos en comunicados o citaciones (y nunca adjuntar PDFs de
    boletas por correo por privacidad de menores);
  - plantillas HTML editables por el plantel.

## Decisiones de producto incorporadas (2026-11-30)

| Tema | Decisión |
|------|----------|
| Canales de entrega | Bandeja interna en la barra superior + correo electrónico asíncrono en cola con preferencias básicas por usuario; puerto de canales preparado para WhatsApp (`F6-06`). |
| Disparadores automáticos | Cierre/reapertura de lapso (a docentes y coordinadores), alerta de asistencia `< 75 %` con enfriamiento de 7 días por estudiante y lapso, emisión de boleta (sin adjunto PDF ni notas en correo), y eventos del ciclo de citaciones. |
| Ciclo de citaciones (`F2-06`) | Crear (Admin/Director/Coordinador en sus grados/Docente en sus secciones o materias) → `pendiente` → Representante puede `confirmar` o solicitar reprogramación con nota → emisor/gestión puede reprogramar, cerrar (`asistio` / `no_asistio`) con acuerdos breves (0–1000 chars) o `cancelar` con motivo obligatorio. |
| Comunicados del plantel | Redactables por Admin/Director (todo el plantel, nivel, grado o sección) y Coordinador (solo sus grados/secciones), inmutables tras el envío, con deduplicación de destinatarios y contador de lecturas. |

## Glosario

| Término | Significado |
|---------|-------------|
| Notificación interna | Aviso persistido en la bandeja del plantel para un usuario concreto, con categoría, título, cuerpo breve, enlace opcional y marca de lectura. |
| Citación | Convocatoria formal del plantel a los representantes legales de un estudiante para una fecha, hora, lugar y motivo determinados, con seguimiento de confirmación y cierre. |
| Comunicado / circular | Mensaje oficial unidireccional enviado por el plantel a un segmento de destinatarios (todo el plantel, nivel, grado o sección), inmutable una vez despachado. |
| Período de enfriamiento | Ventana mínima (7 días por estudiante y lapso) durante la cual una alerta automática repetida de inasistencia `< 75 %` se suprime para evitar saturación. |
| Preferencia de correo | Configuración por usuario y plantel que indica si desea recibir correos por comunicados y avisos académicos además de su bandeja interna. |

## Requisitos

### NOT-R01 — Bandeja interna de notificaciones y barra superior

**Historia:** Como miembro activo del plantel, quiero ver en la barra
superior cuántas notificaciones sin leer tengo y revisarlas en mi bandeja,
para no perder avisos importantes del plantel.

**Criterios de aceptación (EARS):**

- **NOT-R01.1** — Para todo miembro activo autenticado en un plantel, el
  sistema deberá mostrar en la barra superior el acceso a la bandeja de
  notificaciones junto con el contador exacto de sus notificaciones no leídas
  en ese plantel.
- **NOT-R01.2** — Cuando el usuario abre su bandeja de notificaciones, el
  sistema deberá listar únicamente las suyas dentro del plantel activo,
  ordenadas de la más reciente a la más antigua, con filtro «Todas / No
  leídas» y paginación.
- **NOT-R01.3** — Cuando el usuario marca una notificación como leída, o
  ejecuta «Marcar todas como leídas», el sistema deberá registrar la fecha y
  hora de lectura y actualizar el contador de no leídas.
- **NOT-R01.4** — Si un usuario intenta consultar o marcar como leída una
  notificación que pertenece a otro usuario o a otro plantel, entonces el
  sistema deberá rechazarlo (`403` o `404`).
- **NOT-R01.5** — Cada notificación interna deberá mostrar categoría
  (`calendario`, `asistencia`, `boleta`, `citacion`, `comunicado`; ampliado con
  `pagos`/`billing` por SPEC-022 PAG-R05.2 y PAG-R07.2), título, cuerpo breve
  en texto plano, fecha de creación, estado de lectura y enlace de destino
  cuando exista.

### NOT-R02 — Envío asíncrono de correo electrónico y preferencias

**Historia:** Como miembro o representante, quiero recibir correos en segundo
plano sin ralentizar el uso del sistema y poder elegir qué correos recibir,
sin exponer datos sensibles de menores.

**Criterios de aceptación (EARS):**

- **NOT-R02.1** — Cuando se genera una notificación con entrega por correo
  para un destinatario que posee correo electrónico válido y no desactivó esa
  categoría en sus preferencias, el sistema deberá encolar el envío en
  segundo plano después de confirmarse la transacción de origen (`RLT-R03.2`),
  con reintentos acotados ante fallos temporales.
- **NOT-R02.2** — Cuando se ejecuta un trabajo de correo en cola para un
  plantel, el sistema deberá activar expresamente el plantel guardado en el
  trabajo y, si el plantel está inactivo al ejecutarse, descartar el trabajo
  sin enviar correo ni escribir datos (`RSP-R08.5`).
- **NOT-R02.3** — Todo miembro activo deberá poder actualizar sus
  preferencias de correo en el plantel (activar o desactivar correos de
  comunicados y avisos académicos), manteniendo siempre activa la bandeja
  interna.
- **NOT-R02.4** — El sistema nunca deberá adjuntar archivos PDF de boletas ni
  incluir calificaciones detalladas ni datos médicos de estudiantes dentro
  del correo electrónico; solo enviará información mínima no sensible y el
  enlace al plantel.
- **NOT-R02.5** — Si el envío de un correo falla definitivamente, el sistema
  deberá conservar intacta la notificación interna y registrar el fallo
  usando únicamente identificadores (nunca direcciones de correo ni secretos
  en logs, S-07).

### NOT-R03 — Disparadores automáticos del plantel

**Historia:** Como Director, Docente o Representante, quiero recibir avisos
automáticos cuando se cierra o reabre un lapso, cuando un estudiante cae en
riesgo de inasistencia o cuando se emite una boleta, sin que nadie tenga que
avisar manualmente uno por uno.

**Criterios de aceptación (EARS):**

- **NOT-R03.1** — Cuando un gestor del calendario cierra o reabre un lapso
  del año escolar activo (SPEC-007), el sistema deberá generar una
  notificación (bandeja interna y correo según preferencia) para los Docentes
  y Coordinadores activos del plantel indicando año escolar, lapso y acción.
- **NOT-R03.2** — Cuando al guardar un pase de lista (SPEC-018) un estudiante
  queda con porcentaje de asistencia efectiva estrictamente menor al 75,0 %
  en el lapso o en el acumulado anual, el sistema deberá notificar al
  Coordinador del grado (o a los Directores/Administradores si no hay
  coordinador asignado a ese grado) y a los representantes del estudiante.
- **NOT-R03.3** — Si ya se envió una alerta automática de riesgo de
  inasistencia para el mismo estudiante y lapso dentro de los últimos **7
  días**, entonces el sistema deberá suprimir una nueva alerta automática
  hasta cumplirse ese plazo.
- **NOT-R03.4** — Cuando se emite una boleta por lapso o final (individual o
  en lote, SPEC-012), el sistema deberá notificar a los representantes
  vinculados del estudiante que la boleta del período está disponible, sin
  adjuntar el PDF ni exponer calificaciones en el correo.
- **NOT-R03.5** — Los disparadores automáticos deberán operar mediante puntos
  de extensión síncronos/desacoplados (ADR 0012) de forma que los módulos
  emisores (`AcademicCalendar`, `Attendance`, `Documents`) nunca importen el
  módulo `Notifications` (`A-06`).

### NOT-R04 — Citaciones a representantes: creación y reprogramación (`F2-06`)

**Historia:** Como Director, Coordinador o Docente, quiero citar formalmente
a los representantes legales de un estudiante con fecha, hora, lugar y motivo
para atender situaciones académicas, de asistencia o de convivencia.

**Criterios de aceptación (EARS):**

- **NOT-R04.1** — Cuando un usuario autorizado (`crear-citaciones`, dentro de
  su alcance) crea una citación para un estudiante indicando fecha/hora
  futura, lugar (1–150 chars), motivo (`academico`, `asistencia`, `conducta`,
  `administrativo`, `otro`) y detalle (1–500 chars), el sistema deberá
  guardarla en estado `pendiente` y notificar de inmediato a los
  representantes legales del estudiante (bandeja interna a quienes tienen
  cuenta y correo a quienes tienen correo registrado).
- **NOT-R04.2** — Si la fecha/hora de la citación no es posterior al momento
  actual, o el lugar o detalle están vacíos o superan su longitud máxima,
  entonces el sistema deberá rechazar la creación.
- **NOT-R04.3** — Un Docente solo podrá crear y gestionar citaciones de
  estudiantes inscritos en las secciones que guía o donde dicta en el año
  activo; un Coordinador solo sobre estudiantes de sus grados coordinados;
  Administrador y Director sobre todo el plantel. Cualquier intento fuera de
  alcance deberá responder con `403`.
- **NOT-R04.4** — Si el estudiante no posee ningún representante legal
  registrado en el plantel, entonces el sistema deberá rechazar la creación
  de la citación.
- **NOT-R04.5** — Mientras una citación esté `pendiente` o `confirmada`,
  cuando el emisor (o Dirección/Coordinación en su alcance) la reprograma a
  una nueva fecha/hora futura indicando motivo (1–300 chars), el sistema deberá
  actualizar fecha/hora (y lugar si cambia), volver el estado a `pendiente` y
  notificar a los representantes.

### NOT-R05 — Citaciones: respuesta del representante y cierre con acuerdos

**Historia:** Como Representante, quiero confirmar mi asistencia o pedir
reprogramación de una citación; y como emisor, quiero registrar si asistió y
los acuerdos alcanzados.

**Criterios de aceptación (EARS):**

- **NOT-R05.1** — Un Representante con cuenta vinculada a un estudiante
  citado deberá poder ver sus citaciones en el plantel y, mientras la
  citación esté `pendiente`, **confirmar asistencia** (cambiando el estado a
  `confirmada` y notificando al emisor) o **solicitar reprogramación** con
  una nota obligatoria (1–300 chars, quedando registrada en la citación y
  notificando al emisor).
- **NOT-R05.2** — Si un Representante intenta consultar o responder la
  citación de un estudiante que no representa, entonces el sistema deberá
  responder con `403` o `404`.
- **NOT-R05.3** — Mientras una citación esté `pendiente` o `confirmada`,
  cuando el emisor (o Dirección/Coordinación en su alcance) la cierra como
  **`asistio`** o **`no_asistio`**, el sistema deberá guardar el estado final
  y los acuerdos u observaciones opcionales (0–1000 chars) junto con fecha y
  autor del cierre.
- **NOT-R05.4** — Mientras una citación esté `pendiente` o `confirmada`,
  cuando el emisor (o Dirección/Coordinación en su alcance) la cancela con un
  motivo obligatorio (1–300 chars), el sistema deberá pasarla a **`cancelada`**
  y notificar la cancelación a los representantes.
- **NOT-R05.5** — Una vez que una citación alcanza un estado final
  (`asistio`, `no_asistio` o `cancelada`), el sistema deberá rechazar
  cualquier cambio de estado, respuesta del representante o reprogramación.

### NOT-R06 — Comunicados y circulares del plantel

**Historia:** Como Director o Coordinador, quiero enviar comunicados
oficiales a todo el plantel, a un nivel, a un grado o a una sección, y saber
cuántos destinatarios lo han leído.

**Criterios de aceptación (EARS):**

- **NOT-R06.1** — Cuando un usuario con permiso `enviar-comunicados` (dentro
  de su alcance) envía un comunicado con título (1–150 chars), cuerpo en
  texto plano (1–2000 chars), audiencia (`todo_el_plantel`, `nivel`, `grado`
  o `seccion`) y roles destinatarios (`representantes`, `docentes` o
  `ambos`), el sistema deberá persistirlo, crear las notificaciones internas
  para los destinatarios con cuenta activa y encolar los correos para los
  destinatarios elegibles.
- **NOT-R06.2** — Un Coordinador (sin rol Administrador ni Director) solo
  podrá enviar comunicados a grados o secciones que coordina (nunca a
  `todo_el_plantel` ni a niveles o grados ajenos); cualquier intento fuera de
  alcance deberá responder con `403`.
- **NOT-R06.3** — El historial de comunicados deberá mostrar título,
  audiencia, roles destinatarios, autor, fecha de envío, total de
  destinatarios alcanzados y cantidad de destinatarios con cuenta que
  marcaron lectura.
- **NOT-R06.4** — Un comunicado ya enviado deberá ser inmutable: el sistema
  no deberá ofrecer edición ni eliminación de comunicados despachados.
- **NOT-R06.5** — El sistema deberá deduplicar destinatarios de modo que un
  representante con varios hijos en la audiencia o un usuario con múltiples
  roles reciba exactamente una notificación interna y un correo por
  comunicado.

### NOT-R07 — Permisos, menú, auditoría y aislamiento multi-tenant

**Historia:** Como Administrador del plantel y operador de plataforma, quiero
garantía de que los permisos estén bien segmentados, todo envío sensible
quede auditado y nunca se crucen avisos ni correos entre planteles.

**Criterios de aceptación (EARS):**

- **NOT-R07.1** — El sistema deberá incorporar los permisos
  `crear-citaciones` (asignado por defecto a Administrador, Director,
  Coordinador y Docente) y `enviar-comunicados` (asignado por defecto a
  Administrador, Director y Coordinador), ambos asignables persona a persona
  (enmienda a `IAM-R11.1`).
- **NOT-R07.2** — El menú lateral (`NAV-R03`) deberá incorporar las entradas
  «Citaciones» (visible para quienes tengan `crear-citaciones` o sean
  Representantes) y «Comunicados» (visible para quienes tengan
  `enviar-comunicados`), y la barra superior deberá mostrar el acceso y
  contador de notificaciones para todo miembro activo.
- **NOT-R07.3** — El sistema deberá registrar en la bitácora (SPEC-005),
  dentro de la misma transacción: la creación, reprogramación, cierre y
  cancelación de citaciones, y el envío de cada comunicado masivo (un evento
  por comunicado, no uno por destinatario).
- **NOT-R07.4** — Todas las tablas del módulo (`notifications`,
  `notification_preferences`, `summons`, `announcements`) deberán usar
  `belongsToInstitution()` y Row Level Security habilitada (S-01), probada en
  PostgreSQL directo y bajo PgBouncer en modo transacción.
- **NOT-R07.5** — El plantel activo deberá resolverse únicamente desde el
  subdominio de la petición (S-02) o desde el identificador persistido con el
  trabajo en cola (`RLT-R03.2`), ignorando cualquier `institution_id` del
  request.
- **NOT-R07.6** — Mientras un plantel esté inactivo (`RSP-R08`), ninguna
  creación de citación, envío de comunicado ni despacho de correo en cola
  podrá ejecutarse.

## Requisitos no funcionales

- **NOT-NF01** — **Rate limiting en envíos (S-06):** la creación/reprogramación
  de citaciones (`30/min`) y el envío de comunicados (`10/min` por plantel +
  usuario) deberán tener límite de peticiones para evitar abusos y tormentas
  de correo.
- **NOT-NF02** — **Rendimiento de bandeja y despachos masivos:** consultar la
  bandeja y el contador de no leídas deberá ejecutarse en < 100 ms con
  índices dedicados; despachar un comunicado a 200 destinatarios deberá
  insertar las notificaciones internas en bloque (sin N+1) y encolar los
  correos en < 500 ms.
- **NOT-NF03** — **Privacidad de menores y superficie mínima (S-07, S-10):**
  ni correos ni notificaciones ni logs deberán exponer datos médicos
  (SPEC-009), PDFs de boletas, calificaciones detalladas, contraseñas ni
  correos en trazas de error; el frontend recibe únicamente DTOs explícitos.
- **NOT-NF04** — **Accesibilidad (`Q-05` / SPEC-013):** la bandeja de
  notificaciones, la pantalla de citaciones y la pantalla de comunicados
  deberán pasar `axe-core` sin violaciones críticas ni serias en 1280 px y
  360 px sin desbordamiento horizontal.

## Fuera de alcance y preguntas abiertas

No quedan preguntas bloqueantes abiertas tras las decisiones de producto del
2026-11-30.

## Matriz de trazabilidad

| Criterio | Test(s) |
|----------|---------|
| NOT-R01.1 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R01.2 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/Infrastructure/NotificationRepositoriesTest.php` › «persists notifications, preferences, summons and announcements with bulk insert, 7-day cooldown, check constraints and RLS» |
| NOT-R01.3 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R01.4 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R01.5 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R02.1 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses» |
| NOT-R02.2 | `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses»; `tests/Isolation/NotificationsIsolationTest.php` › «isolates notifications, preferences, summons, announcements and queued emails across institutions under PostgreSQL and PgBouncer» |
| NOT-R02.3 | `tests/Unit/Notifications/Domain/AnnouncementAndPreferencesTest.php` › «validates announcement audiences and email preference rules by category»; `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R02.4 | `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses»; `tests/Unit/Notifications/Application/AutomaticTriggersTest.php` › «triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance»; `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards» |
| NOT-R02.5 | `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses» |
| NOT-R03.1 | `tests/Unit/Notifications/Application/AutomaticTriggersTest.php` › «triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance»; `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards» |
| NOT-R03.2 | `tests/Unit/Notifications/Application/AutomaticTriggersTest.php` › «triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance»; `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards» |
| NOT-R03.3 | `tests/Feature/Notifications/Infrastructure/NotificationRepositoriesTest.php` › «persists notifications, preferences, summons and announcements with bulk insert, 7-day cooldown, check constraints and RLS»; `tests/Unit/Notifications/Application/AutomaticTriggersTest.php` › «triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance»; `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards» |
| NOT-R03.4 | `tests/Unit/Notifications/Application/AutomaticTriggersTest.php` › «triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance»; `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards» |
| NOT-R03.5 | `tests/Architecture/LayersTest.php` › «the modules Notifications builds on never depend on it»; `tests/Feature/Notifications/AutomaticTriggersIntegrationTest.php` › «dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards» |
| NOT-R04.1 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R04.2 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states» |
| NOT-R04.3 | `tests/Unit/Notifications/Domain/NotificationScopePolicyTest.php` › «enforces role and grade scope for summons, guardian responses and announcements»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Feature/Notifications/NotificationsPermissionsHttpTest.php` › «enforces permissions, role scope, rate limits, menu entries and inactive institution blocks» |
| NOT-R04.4 | `tests/Feature/Notifications/Infrastructure/NotificationSourceQueriesTest.php` › «resolves active members by role and legal guardian contacts without health data»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail» |
| NOT-R04.5 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R05.1 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R05.2 | `tests/Unit/Notifications/Domain/NotificationScopePolicyTest.php` › «enforces role and grade scope for summons, guardian responses and announcements»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail» |
| NOT-R05.3 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R05.4 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail» |
| NOT-R05.5 | `tests/Unit/Notifications/Domain/SummonsTest.php` › «enforces summons lifecycle transitions, future dates and immutable final states»; `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R06.1 | `tests/Unit/Notifications/Domain/AnnouncementAndPreferencesTest.php` › «validates announcement audiences and email preference rules by category»; `tests/Unit/Notifications/Application/SendAnnouncementTest.php` › «sends immutable announcements within role scope, deduplicates recipients and tracks read counts»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R06.2 | `tests/Unit/Notifications/Domain/NotificationScopePolicyTest.php` › «enforces role and grade scope for summons, guardian responses and announcements»; `tests/Unit/Notifications/Application/SendAnnouncementTest.php` › «sends immutable announcements within role scope, deduplicates recipients and tracks read counts»; `tests/Feature/Notifications/NotificationsPermissionsHttpTest.php` › «enforces permissions, role scope, rate limits, menu entries and inactive institution blocks» |
| NOT-R06.3 | `tests/Unit/Notifications/Application/SendAnnouncementTest.php` › «sends immutable announcements within role scope, deduplicates recipients and tracks read counts»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R06.4 | `tests/Unit/Notifications/Domain/AnnouncementAndPreferencesTest.php` › «validates announcement audiences and email preference rules by category»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R06.5 | `tests/Unit/Notifications/Application/InboxAndPreferencesTest.php` › «lists user inbox, enforces ownership, deduplicates recipients and honors email preferences»; `tests/Unit/Notifications/Application/SendAnnouncementTest.php` › «sends immutable announcements within role scope, deduplicates recipients and tracks read counts» |
| NOT-R07.1 | `tests/Feature/Notifications/Infrastructure/GrantNotificationPermissionsMigrationTest.php` › «grants crear-citaciones and enviar-comunicados to existing institutions and rolls back cleanly»; `tests/Feature/Notifications/NotificationsPermissionsHttpTest.php` › «enforces permissions, role scope, rate limits, menu entries and inactive institution blocks» |
| NOT-R07.2 | `tests/Feature/Workspace/NavigationRouteParityTest.php` › «an entry shows exactly when its screen opens»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R07.3 | `tests/Unit/Notifications/Application/SummonsHandlersTest.php` › «runs full summons lifecycle across staff scope and guardian responses with audit trail»; `tests/Unit/Notifications/Application/SendAnnouncementTest.php` › «sends immutable announcements within role scope, deduplicates recipients and tracks read counts»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-R07.4 | `tests/Feature/Notifications/Infrastructure/NotificationRepositoriesTest.php` › «persists notifications, preferences, summons and announcements with bulk insert, 7-day cooldown, check constraints and RLS»; `tests/Isolation/NotificationsIsolationTest.php` › «isolates notifications, preferences, summons, announcements and queued emails across institutions under PostgreSQL and PgBouncer» |
| NOT-R07.5 | `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses»; `tests/Isolation/NotificationsIsolationTest.php` › «isolates notifications, preferences, summons, announcements and queued emails across institutions under PostgreSQL and PgBouncer» |
| NOT-R07.6 | `tests/Feature/Notifications/NotificationsPermissionsHttpTest.php` › «enforces permissions, role scope, rate limits, menu entries and inactive institution blocks»; `tests/Isolation/NotificationsIsolationTest.php` › «isolates notifications, preferences, summons, announcements and queued emails across institutions under PostgreSQL and PgBouncer» |
| NOT-NF01 | `tests/Feature/Notifications/NotificationsPermissionsHttpTest.php` › «enforces permissions, role scope, rate limits, menu entries and inactive institution blocks» |
| NOT-NF02 | `tests/Feature/Notifications/NotificationsPerformanceTest.php` › «meets inbox latency and 200-recipient bulk announcement performance budgets» |
| NOT-NF03 | `tests/Feature/Notifications/Infrastructure/NotificationSourceQueriesTest.php` › «resolves active members by role and legal guardian contacts without health data»; `tests/Feature/Notifications/Infrastructure/QueuedEmailDeliveryTest.php` › «queues tenant-scoped notification emails after commit, discards inactive institutions and never attaches PDFs or logs email addresses»; `tests/Feature/Notifications/NotificationsHttpTest.php` › «runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail» |
| NOT-NF04 | `tests/Browser/NotificationsTest.php` › «renders inbox, summons and announcements without axe accessibility violations at desktop and 360px» |
