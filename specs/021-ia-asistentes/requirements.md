---
spec: 021-ia-asistentes
prefijo: AIA
estado: implementada
fecha: 2026-12-02
aprobada: 2026-12-02
backlog: F2-08, F2-09, F2-10, F2-11, F2-12, F2-13, F2-14
módulo: Ai (evolución del puerto base creado en SPEC-000)
depende-de: 000-fundaciones-hexagonales, 005-auditoria, 007-anio-escolar, 008-estructura-academica, 009-estudiantes, 010-inscripcion, 011-evaluacion, 013-layout-menu, 014-superadministracion, 015-rls-transaccion, 018-asistencia, 019-notificaciones
la-usan: IA analítica avanzada y consultas en lenguaje natural (Fase 3, F3-02 – F3-08)
---

# Requisitos — Plataforma de IA, seudonimización, cuotas y asistentes docentes

## Contexto

Con el núcleo académico, asistencia, comunicaciones y portal del representante
ya operativos en la Fase 1 y la primera mitad de la Fase 2, docentes,
coordinadores y directivos invierten una parte importante de su jornada en tareas
repetitivas de redacción y análisis: redactar decenas de informes descriptivos
por lapso en Inicial y observaciones de literales en Primaria, estructurar
planes de evaluación ponderados en Media General, redactar comunicados y
citaciones formales para las familias, e identificar rápidamente patrones de
riesgo académico y de inasistencia en una sección.

El backlog de la Fase 2 (**F2-08 – F2-14**) incorpora la capa base de
inteligencia artificial de AulaX con tres principios no negociables desde el
primer día:

1. **Privacidad de menores por diseño (`F2-09`, `EST-NF02`):** ningún nombre,
   cédula, teléfono, correo, dirección ni dato médico de estudiantes o
   representantes sale jamás hacia un proveedor externo de IA.
2. **Control humano obligatorio (*human-in-the-loop*):** la IA solo produce
   borradores y resúmenes sugeridos; nunca guarda notas, literales, informes ni
   envía comunicados sin revisión y confirmación explícita de una persona
   autorizada.
3. **Gobierno, cuotas y resiliencia (`F2-10`):** cada plantel tiene habilitación
   y cuota mensual controlada, auditoría de consumo sin datos personales, y
   degradación elegante si el servicio de IA no está disponible, sin bloquear
   jamás la operación escolar.

## Alcance

- **Incluye:**
  - **Seudonimización obligatoria (`F2-09`):** reemplazo automático de
    identificadores personales de estudiantes y representantes (nombres,
    cédulas, cédulas escolares, teléfonos, correos y direcciones) antes de salir
    del plantel, exclusión absoluta de datos médicos y restauración en memoria
    al presentar el borrador al usuario autorizado.
  - **Cuotas y registro de consumo (`F2-10`):** habilitación de IA y cuota
    mensual configurable por plantel, verificación previa al consumo, registro
    de uso aislado por plantel (sin PII ni contenido médico) y resumen mensual
    visible para la dirección del plantel y para los operadores de plataforma.
  - **Asistente de informes descriptivos y observaciones (`F2-11`):** borrador
    pedagógico editable para informes de Educación Inicial y observaciones de
    literales de Educación Primaria.
  - **Asistente de planes de evaluación (`F2-12`):** propuesta estructurada de
    actividades ponderadas (suma exacta `100 %`) para materias de Educación
    Media General.
  - **Asistente de redacción institucional (`F2-13`):** borradores formales en
    español venezolano para comunicados institucionales y detalles de citaciones
    a representantes.
  - **Analítica pedagógica de sección (`F2-14`):** resumen asistido de riesgo
    académico y de asistencia (`< 75 %`) por sección y lapso a partir de
    indicadores estadísticos agregados y seudonimizados.
  - **Permisos, navegación y degradación elegante (`F2-08`):** permiso
    `usar-asistente-ia`, espacio dedicado «Asistente IA» accesible desde el menú
    lateral y accesos directos contextuales desde Evaluación y Comunicaciones.
- **Excluye:**
  - Consultas libres en lenguaje natural sobre la base de datos (`F3-06`, Fase 3).
  - Generación automática de exámenes/guías descargables o corrección automática
    de pruebas (`F3-02` – `F3-05`, Fase 3).
  - Predicción individual de deserción o alertas automáticas sin intervención
    humana (`F3-07`, Fase 3).
  - Uso del asistente por cuentas de `Representante` o `Estudiante` (fuera de
    alcance en Fase 2).
  - Facturación o cobro adicional por exceso de cuota (`Billing`, `F2-15` –
    `F2-18` / planes SaaS).

## Decisiones de producto incorporadas (2026-12-02)

| Pregunta | Decisión aprobada |
|----------|-------------------|
| Q1 — Roles con `usar-asistente-ia` por defecto | Otorgar `usar-asistente-ia` por defecto a `Administrador`, `Director`, `Coordinador` y `Docente` (nunca a `Representante` ni `Estudiante`), con alcance acotado a sus propias materias, secciones o grados. |
| Q2 — Cuota mensual base y gobierno | Cuota base de `500` solicitudes exitosas/mes por plantel con IA habilitada por defecto, ajustable por SuperAdmin de plataforma con TOTP reciente en `/planteles/{id}`, visible en solo lectura para `Administrador` y `Director`, y sin descontar cuota ante errores técnicos del proveedor. |
| Q3 — Proveedor LLM en `docker/ai-service` | Configurar Google Gemini (`GEMINI_API_KEY` vía entorno en `ai-service`) detrás de una interfaz de proveedor intercambiable, devolviendo error controlado si no hay clave configurada y usando adaptadores determinísticos en pruebas. |
| Q4 — Retención de borradores generados | Borradores efímeros en pantalla (edición/copia manual por el usuario) y registro de consumo exclusivamente con metadatos sin texto generado ni PII. |

## Glosario

| Término | Significado |
|---------|-------------|
| Seudonimización | Sustitución reversible solo en memoria (durante la petición) de nombres, apellidos, cédulas, teléfonos, correos y direcciones de personas por marcadores neutros (`[ESTUDIANTE_1]`, `[REPRESENTANTE_1]`, `[DATO_PROTEGIDO]`) antes de enviar cualquier texto o contexto al servicio de IA. |
| Borrador asistido | Texto o propuesta estructurada generada por IA y presentada al usuario autorizado para su revisión, edición o descarte manual; nunca modifica registros del plantel por sí sola. |
| Cuota mensual de IA | Límite máximo de solicitudes exitosas al servicio de IA que un plantel puede consumir dentro de un mes calendario (`YYYY-MM`). |
| Registro de consumo de IA | Entrada aislada por plantel que contabiliza fecha, actor, tipo de asistente, resultado, latencia y unidades consumidas, sin almacenar textos personales ni datos médicos. |

## Requisitos

### AIA-R01 — Seudonimización obligatoria y cero fuga de datos de menores (`F2-09`)

**Historia:** Como Director y representante, quiero garantía técnica de que
ningún nombre, cédula, contacto ni dato médico de un menor sale hacia un
proveedor de IA.

**Criterios de aceptación (EARS):**

- **AIA-R01.1** — Antes de enviar cualquier solicitud al servicio de IA, el
  sistema deberá reemplazar todos los nombres, apellidos, cédulas de identidad,
  cédulas escolares, correos, teléfonos y direcciones de los estudiantes y
  representantes involucrados por marcadores seudonimizados efímeros.
- **AIA-R01.2** — Antes de enviar cualquier texto libre ingresado por el usuario
  al servicio de IA, el sistema deberá detectar y enmascarar patrones de datos
  personales (cédulas `V-`/`E-`, cédulas escolares de 11 dígitos, correos
  electrónicos y teléfonos) sustituyéndolos por marcadores neutros.
- **AIA-R01.3** — El sistema no deberá incluir jamás datos médicos (`allergies`,
  `medical_conditions`, `disability`) en el contexto enviado al servicio de IA,
  aunque el usuario tenga permiso para verlos en la ficha del estudiante.
- **AIA-R01.4** — Cuando el servicio de IA devuelve un borrador con marcadores
  seudonimizados conocidos de la petición en curso, el sistema deberá restaurar
  los nombres correspondientes en memoria antes de mostrar el resultado al
  usuario autorizado, sin persistir el mapa de seudonimización ni escribir PII
  en logs.

### AIA-R02 — Habilitación, cuotas mensuales y control de consumo por plantel (`F2-10`)

**Historia:** Como operador de plataforma y Director de plantel, quiero
controlar si la IA está habilitada en cada plantel, limitar su consumo mensual y
ver cuánto se ha utilizado.

**Criterios de aceptación (EARS):**

- **AIA-R02.1** — El sistema deberá mantener para cada plantel un indicador de
  habilitación de IA y una cuota mensual de solicitudes (con un valor base por
  defecto configurable), contabilizando el consumo por mes calendario en el
  plantel abierto.
- **AIA-R02.2** — Si la IA está deshabilitada para el plantel abierto o si el
  plantel ya alcanzó su cuota mensual del mes en curso, entonces el sistema
  deberá rechazar la solicitud antes de contactar al proveedor externo e
  informar claramente el motivo al usuario.
- **AIA-R02.3** — Cuando una solicitud de IA se ejecuta, el sistema deberá
  registrar su consumo en el historial del plantel (actor, tipo de asistente,
  estado `completada` o `error`, latencia y unidades/tokens) sin almacenar PII
  de estudiantes, textos de entrada ni datos médicos; únicamente las solicitudes
  exitosas deberán descontarse de la cuota mensual.
- **AIA-R02.4** — El sistema deberá permitir a `Administrador` y `Director`
  consultar en el plantel el consumo del mes actual frente a la cuota asignada y
  el desglose por tipo de asistente.
- **AIA-R02.5** — El sistema deberá permitir a un operador de plataforma con
  confirmación TOTP reciente (`Platform`, `SPEC-014` / `SPEC-017`) habilitar o
  deshabilitar la IA y ajustar la cuota mensual de un plantel, registrando el
  cambio en la bitácora de plataforma.

### AIA-R03 — Borrador asistido de informes descriptivos y observaciones (`F2-11`)

**Historia:** Como Docente guía de Inicial o Primaria, quiero obtener un
borrador pedagógico editable para los informes descriptivos y observaciones de
mis estudiantes, manteniendo siempre la decisión final sobre lo que se guarda.

**Criterios de aceptación (EARS):**

- **AIA-R03.1** — Cuando un usuario autorizado solicita un borrador de informe
  descriptivo (Inicial) o de observación de literal (Primaria) para un
  estudiante inscrito en una sección dentro de su alcance, indicando período,
  literal (si es Primaria) y notas pedagógicas opcionales (fortalezas y áreas a
  reforzar), el sistema deberá generar un borrador en español claro adaptado al
  nivel educativo sin exceder el límite de 5 000 caracteres (`EVA-R04`).
- **AIA-R03.2** — El sistema deberá incluir en el contexto enviado al servicio
  de IA únicamente datos pedagógicos seudonimizados del estudiante (nivel,
  grado, lapso, literal si aplica, resumen cuantitativo de asistencia y puntos
  clave indicados por el docente), sin datos médicos ni identificadores reales.
- **AIA-R03.3** — El sistema deberá presentar el borrador claramente etiquetado
  como sugerencia generada por IA para revisión humana y no deberá guardar ni
  alterar automáticamente ningún literal ni informe descriptivo en `Evaluation`.

### AIA-R04 — Sugerencia asistida de plan de evaluación (`F2-12`)

**Historia:** Como Docente de Media General, quiero recibir una propuesta inicial
de actividades evaluativas que sumen exactamente 100 % para agilizar la
planificación de cada lapso.

**Criterios de aceptación (EARS):**

- **AIA-R04.1** — Cuando un usuario autorizado solicita una sugerencia de plan
  de evaluación para una materia y sección de Media General dentro de su
  alcance, indicando lapso, contenidos o competencias a evaluar y cantidad de
  actividades deseada (entre `2` y `8`), el sistema deberá devolver una lista
  editable de actividades con nombre, descripción breve y ponderación
  porcentual.
- **AIA-R04.2** — El sistema deberá garantizar que las ponderaciones devueltas en
  la propuesta sean positivas y sumen exactamente `100 %` (coherente con
  `EVA-R01`), sin guardar ni sobrescribir el plan real de la sección hasta que
  el docente lo confirme explícitamente en Evaluación.

### AIA-R05 — Borrador asistido de comunicados y citaciones (`F2-13`)

**Historia:** Como Director, Coordinador o Docente con permiso de comunicaciones,
quiero generar borradores respetuosos y claros para comunicados institucionales
y citaciones a representantes, ahorrando tiempo de redacción.

**Criterios de aceptación (EARS):**

- **AIA-R05.1** — Cuando un usuario con permiso `enviar-comunicados` solicita un
  borrador de comunicado indicando tema/propósito, audiencia objetivo y tono
  (informativo, recordatorio o urgente), el sistema deberá devolver un título
  (hasta `150` caracteres) y un cuerpo editable en texto plano (hasta `2 000`
  caracteres, coherente con `NOT-R06`).
- **AIA-R05.2** — Cuando un usuario con permiso `crear-citaciones` solicita un
  borrador de motivo/detalle para una citación indicando la categoría
  (`académica`, `asistencia`, `conducta`, `administrativa` u `otra`) y puntos
  clave, el sistema deberá devolver un borrador editable en texto plano (hasta
  `500` caracteres, coherente con `NOT-R05`) sin enviar ni crear la citación
  automáticamente.

### AIA-R06 — Resumen pedagógico de riesgo por sección (`F2-14`)

**Historia:** Como Director, Coordinador o Docente guía, quiero obtener un
resumen analítico del rendimiento y la asistencia de una sección para priorizar
acciones de acompañamiento pedagógico.

**Criterios de aceptación (EARS):**

- **AIA-R06.1** — Cuando un usuario autorizado solicita el resumen pedagógico de
  una sección dentro de su alcance para un año escolar y lapso, el sistema
  deberá agregar únicamente métricas estadísticas sin nombres ni cédulas (total
  de estudiantes, distribución de notas o literales, materias con mayor índice
  de reprobación en Media General y conteo/porcentaje de estudiantes con
  asistencia `< 75 %`) antes de invocar al servicio de IA.
- **AIA-R06.2** — El sistema deberá devolver un diagnóstico resumido y
  recomendaciones pedagógicas concretas basadas exclusivamente en esas métricas
  agregadas, indicando explícitamente cuando la sección aún no tiene registros
  suficientes para analizar.

### AIA-R07 — Permisos, alcance por rol y navegación

**Historia:** Como Administrador del plantel, quiero controlar quién accede a
los asistentes de IA y asegurar que cada persona solo analice sus propias
secciones, grados y materias.

**Criterios de aceptación (EARS):**

- **AIA-R07.1** — El sistema deberá definir el permiso `usar-asistente-ia`,
  asignarlo por defecto a los roles base `Administrador`, `Director`,
  `Coordinador` y `Docente` (también en planteles existentes) y nunca a
  `Representante` ni `Estudiante`.
- **AIA-R07.2** — Si un usuario sin el permiso `usar-asistente-ia` intenta
  acceder al espacio o a cualquier acción de IA, entonces el sistema deberá
  rechazarlo con `403`.
- **AIA-R07.3** — Todo asistente contextualizado a un estudiante, sección o
  materia deberá exigir que el usuario tenga alcance real sobre ese recurso
  (Docente solo en sus secciones guiadas o materias asignadas; Coordinador solo
  en sus grados coordinados; Administrador y Director en todo el plantel); si
  solicita un recurso fuera de su alcance, el sistema deberá responder `403` o
  `404`.
- **AIA-R07.4** — El sistema deberá mostrar la entrada «Asistente IA» en el menú
  lateral del plantel (`SPEC-013`, grupo «Académico») exactamente a quien tenga
  `usar-asistente-ia` (`NAV-R03.3`).

### AIA-R08 — Resiliencia, aislamiento multi-tenant y bitácora

**Historia:** Como equipo de ingeniería y operador de plataforma, quiero que los
fallos del proveedor de IA no afecten al resto de AulaX y que el consumo y las
peticiones respeten el aislamiento estricto entre planteles.

**Criterios de aceptación (EARS):**

- **AIA-R08.1** — Si el servicio externo de IA está inaccesible, agota el tiempo
  de espera o devuelve una respuesta inválida, entonces el sistema deberá
  responder de forma controlada con un mensaje claro al usuario sin producir
  error `500`, sin descontar cuota mensual y sin afectar ninguna operación
  académica o administrativa de AulaX.
- **AIA-R08.2** — Todas las tablas de configuración y consumo de IA del plantel
  deberán estar protegidas con Row Level Security (`S-01`, `S-02`), garantizando
  aislamiento total entre planteles tanto en PostgreSQL directo como en
  PgBouncer.
- **AIA-R08.3** — Mientras un plantel esté inactivo (`RSP-R08`), todas las rutas
  y acciones de IA deberán quedar bloqueadas (`404`).

## Requisitos no funcionales

- **AIA-NF01** — **Rate limiting (`S-06`):** cada cuenta autenticada podrá
  realizar un máximo de `10` peticiones por minuto a los endpoints de generación
  de IA (clave combinada por plantel y usuario), independientemente de la cuota
  mensual del plantel.
- **AIA-NF02** — **Arquitectura desacoplada y proveedor intercambiable (`A-06`,
  `SPEC-000`):** toda invocación al modelo de lenguaje ocurre exclusivamente a
  través de puertos de `src/Ai/Application/` y el microservicio desacoplado
  (`docker/ai-service`), con secretos cargados solo por entorno (`S-07`), nunca
  mediante llamadas HTTP directas desde controladores ni otros módulos.
- **AIA-NF03** — **Privacidad y trazabilidad limpia (`S-07`, `EST-NF02`):** ni
  los logs de aplicación, ni la tabla de consumo de IA, ni la bitácora contienen
  nombres de estudiantes, cédulas, correos, teléfonos, texto médico ni prompts
  con datos personales.
- **AIA-NF04** — **Accesibilidad móvil-primero (`Q-05`):** la pantalla
  «Asistente IA» y sus pestañas/formularios deberán pasar `axe-core` (WCAG 2.1
  AA) sin violaciones críticas ni serias en `1280 px` y `360 px` sin
  desbordamiento horizontal.

## Fuera de alcance y preguntas abiertas

No quedan preguntas bloqueantes abiertas tras las decisiones de producto
confirmadas el 2026-12-02.

## Matriz de trazabilidad

| Criterio | Test(s) |
|----------|---------|
| AIA-R01.1 | `tests/Unit/Ai/Domain/PseudonymizerTest.php` › «pseudonymizes known entities and free-text PII patterns and restores only authorized names in memory», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R01.2 | `tests/Unit/Ai/Domain/PseudonymizerTest.php` › «pseudonymizes known entities and free-text PII patterns and restores only authorized names in memory», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R01.3 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R01.4 | `tests/Unit/Ai/Domain/PseudonymizerTest.php` › «pseudonymizes known entities and free-text PII patterns and restores only authorized names in memory», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R02.1 | `tests/Unit/Ai/Domain/AiPolicyAndScopeTest.php` › «enforces monthly quota, enablement and role/section/subject/grade scope rules», `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota», `tests/Feature/Ai/PlatformAiPolicyTest.php` › «allows SuperAdmin with recent TOTP to update institution AI policy and audits the change» |
| AIA-R02.2 | `tests/Unit/Ai/Domain/AiPolicyAndScopeTest.php` › «enforces monthly quota, enablement and role/section/subject/grade scope rules», `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R02.3 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R02.4 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R02.5 | `tests/Feature/Ai/PlatformAiPolicyTest.php` › «allows SuperAdmin with recent TOTP to update institution AI policy and audits the change» |
| AIA-R03.1 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R03.2 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R03.3 | `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R04.1 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R04.2 | `tests/Unit/Ai/Domain/EvaluationPlanSuggestionTest.php` › «validates 2 to 8 activities summing to exactly 100 percent», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R05.1 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R05.2 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R06.1 | `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R06.2 | `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data», `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records» |
| AIA-R07.1 | `tests/Feature/Ai/Infrastructure/GrantAiPermissionMigrationTest.php` › «grants usar-asistente-ia to staff roles in existing institutions and rolls back cleanly» |
| AIA-R07.2 | `tests/Unit/Ai/Domain/AiPolicyAndScopeTest.php` › «enforces monthly quota, enablement and role/section/subject/grade scope rules», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R07.3 | `tests/Unit/Ai/Domain/AiPolicyAndScopeTest.php` › «enforces monthly quota, enablement and role/section/subject/grade scope rules», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R07.4 | `tests/Unit/Workspace/Domain/CapabilitiesTest.php` › «shows each entry to whoever meets its condition», `tests/Feature/Workspace/NavigationRouteParityTest.php` › «an entry shows exactly when its screen opens» |
| AIA-R08.1 | `tests/Feature/Ai/Infrastructure/HttpAIServiceClientTest.php` › «sends pseudonymized prompts over HTTP with internal secret and degrades gracefully on failures», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-R08.2 | `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota», `tests/Isolation/AiIsolationTest.php` › «isolates AI monthly quotas and usage logs across institutions under PostgreSQL and PgBouncer» |
| AIA-R08.3 | `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-NF01 | `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-NF02 | `tests/Architecture/LayersTest.php` › «the modules Ai builds on never depend on it», `tests/Feature/Ai/Infrastructure/HttpAIServiceClientTest.php` › «sends pseudonymized prompts over HTTP with internal secret and degrades gracefully on failures» |
| AIA-NF03 | `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota», `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions» |
| AIA-NF04 | `tests/Browser/AiAssistantTest.php` › «renders AI assistant workspace without axe accessibility violations at desktop and 360px» |
