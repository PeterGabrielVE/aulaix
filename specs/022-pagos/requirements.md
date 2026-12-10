---
spec: 022-pagos
prefijo: PAG
estado: implementada
fecha: 2026-12-03
aprobada: 2026-12-03
backlog: F2-15, F2-16, F2-17, F2-18
módulo: Billing (nuevo)
depende-de: 000-fundaciones-hexagonales, 004-identidad-global, 005-auditoria, 006-institucion, 007-anio-escolar, 008-estructura-academica, 009-estudiantes, 010-inscripcion, 013-layout-menu, 015-rls-transaccion, 019-notificaciones, 020-portal-representante
la-usan: Facturación fiscal SENIAT, pasarelas de pago online y contabilidad avanzada (Fase 3, F3-01 – F3-03)
---

# Requisitos — Pagos, aranceles, conciliación y morosidad (`Billing`)

## Contexto

Los planteles privados y subvencionados en Venezuela administran durante todo el
año escolar inscripciones, mensualidades, conceptos extraordinarios, becas,
pagos parciales y pagos mixtos en divisas (`USD`) y bolívares (`VES`) a tasa de
cambio del día (BCV). Sin un módulo integrado, la administración depende de hojas
de cálculo desconectadas, recibe capturas de transferencias y Pago Móvil por
mensajería sin trazabilidad, tarda horas en conciliar comprobantes y carece de
visibilidad oportuna sobre la morosidad por grado o sección.

El backlog de la Fase 2 (**F2-15 – F2-18**) incorpora el módulo `Billing` con
cuatro principios fundamentales:

1. **Coherencia con el tipo de plantel (`SPEC-006 INS-R02`):** el módulo solo se
   activa en planteles `privada` y `subvencionada`; permanece oculto y bloqueado
   en planteles `pública`.
2. **Realidad multimoneda venezolana con exactitud aritmética:** los aranceles y
   saldos se expresan en `USD` como moneda de referencia y se aceptan pagos en
   `USD` o `VES` registrando la tasa de cambio aplicada de forma inmutable,
   siempre en aritmética entera (céntimos) sin punto flotante.
3. **Trazabilidad e inmutabilidad contable:** los representantes pueden
   consultar su estado de cuenta y reportar pagos con comprobante desde el
   Portal (`SPEC-020`), pero solo el personal autorizado concilia, aprueba,
   rechaza o anula operaciones, generando recibos internos en PDF numerados e
   inmutables y dejando registro completo en la bitácora del plantel (`SPEC-005`).
4. **Cumplimiento educativo (LOE / MPPE):** la morosidad habilita reportes y
   recordatorios formales de cobranza, pero **jamás** bloquea la carga o
   consulta de calificaciones, la asistencia ni la emisión o descarga de boletas
   y constancias escolares.

## Alcance

- **Incluye:**
  - Activación automática del módulo solo para planteles `privada` y
    `subvencionada`, permisos `gestionar-pagos` y `ver-pagos`, y entrada
    «Pagos» en el menú lateral (`SPEC-013`).
  - Configuración de cobranza del plantel: tasa de cambio de referencia
    (`VES / USD`) y datos bancarios / Pago Móvil institucionales.
  - Gestión de conceptos de cobro por año escolar (inscripción, mensualidad,
    otros), alcance por plantel/nivel/grado y becas/descuentos por estudiante.
  - Generación masiva o individual de cargos (cuentas por cobrar) con
    prevención de duplicados y anulación auditada.
  - Registro directo de pagos en caja (totales y abonos parciales, `USD` o
    `VES` con tasa registrada) y prevención de sobrepagos bajo concurrencia.
  - Estado de cuenta en el Portal del Representante (`SPEC-020`), reporte de
    pagos con comprobante privado (`PNG`/`JPEG`/`WEBP`/`PDF`, `<= 5 MB`) en
    estado `pendiente_verificacion`, y flujo de aprobación/rechazo por
    Administración.
  - Numeración correlativa y generación de recibos internos de pago en PDF
    inmutables (con logo, RIF, desglose y leyenda explícita de documento no
    fiscal) y anulación auditada que revierte los abonos.
  - Panel de cobranza y morosidad con indicadores, filtros y envío de
    recordatorios de pago a través de `Notifications` (`SPEC-019`).
- **Excluye:**
  - Facturación fiscal oficial SENIAT / imprenta digital autorizada (`F3-01`,
    Fase 3).
  - Integración directa con pasarelas de pago online automáticas (API bancaria
    de Pago Móvil, Stripe, Zelle automatizado; `F3-02`, Fase 3).
  - Contabilidad general, libros de IVA, nómina de personal o cuentas por pagar
    (`F3-03` y Fase 5).
  - Intereses de mora automáticos compuestos o bloqueo académico por morosidad.

## Decisiones de producto incorporadas (2026-12-03)

| Pregunta | Decisión aprobada |
|----------|-------------------|
| Q1 — Tipos de plantel habilitados | Habilitado en planteles `privada` y `subvencionada`; oculto y bloqueado (`404`) en planteles `pública`. |
| Q2 — Moneda y tasa de cambio | Cargos y saldos de referencia en `USD`, aceptando pagos en `USD` o `VES` con tasa de cambio registrada en el pago (guardando moneda original, monto original en céntimos, tasa aplicada y equivalente exacto en céntimos de USD). |
| Q3 — Portal del Representante (`SPEC-020`) | El representante vinculado consulta el estado de cuenta de cada representado, descarga recibos aprobados y reporta pagos con referencia y comprobante en estado `pendiente_verificacion` hasta que Administración los apruebe o rechace con motivo. |
| Q4 — Abonos, becas y recibos PDF | Incluye abonos parciales, becas/descuentos porcentuales o fijos por estudiante y recibo de pago interno en PDF numerado e inmutable (sin valor de factura fiscal SENIAT). |
| Q5 — Permisos y efecto de la morosidad | Permisos `gestionar-pagos` (`Administrador` por defecto, delegable) y `ver-pagos` (`Administrador` y `Director`); la morosidad genera reportes y recordatorios pero nunca bloquea notas, asistencia ni documentos académicos. |

## Glosario

| Término | Significado |
|---------|-------------|
| Concepto de cobro | Definición arancelaria de un año escolar (ej. «Inscripción», «Mensualidad», «Seguro escolar») con tipo, monto de referencia en USD y alcance (plantel, niveles o grados). |
| Beca / descuento | Reducción porcentual (`1 %` – `100 %`) o de monto fijo en USD configurada para un estudiante en un año escolar, aplicada al emitir nuevos cargos. |
| Cargo | Cuenta por cobrar asignada a un estudiante por un concepto y período específico, con monto base, descuento aplicado, monto neto, monto abonado, fecha de vencimiento y estado (`pendiente`, `parcial`, `pagado`, `exonerado` o `anulado`). |
| Pago | Transacción monetaria registrada en caja o reportada por un representante, en `USD` o `VES` con tasa registrada, vinculada a uno o varios cargos mediante asignaciones de monto. |
| Conciliación | Revisión por personal con `gestionar-pagos` de un pago reportado (`pendiente_verificacion`) para aprobarlo (aplicando abonos y emitiendo recibo) o rechazarlo con motivo. |
| Recibo interno de pago | Documento PDF inmutable con numeración correlativa única por plantel y leyenda explícita de «Recibo interno de pago — no constituye factura fiscal». |
| Cargo vencido (mora) | Cargo en estado `pendiente` o `parcial` cuya fecha de vencimiento es anterior a la fecha actual del plantel. |

## Requisitos

### PAG-R01 — Activación por tipo de plantel, permisos y navegación (`F2-15`)

**Historia:** Como Administrador de un plantel privado o subvencionado, quiero
que el módulo de Pagos esté disponible únicamente en planteles que cobran
aranceles y controlado por permisos específicos.

**Criterios de aceptación (EARS):**

- **PAG-R01.1** — El sistema deberá habilitar el módulo de Pagos únicamente en
  planteles cuyo tipo sea `privada` o `subvencionada` (`INS-R02`); mientras el
  plantel sea `pública`, la entrada de menú deberá permanecer oculta y todas las
  rutas y acciones de Pagos deberán responder `404`.
- **PAG-R01.2** — El sistema deberá definir los permisos `gestionar-pagos`
  (asignado por defecto a `Administrador`, delegable a otros miembros activos) y
  `ver-pagos` (asignado por defecto a `Administrador` y `Director`), también en
  planteles existentes, y nunca a `Representante` ni `Estudiante`.
- **PAG-R01.3** — Si un usuario sin `ver-pagos` ni `gestionar-pagos` intenta
  acceder a las pantallas administrativas de Pagos, o sin `gestionar-pagos`
  intenta crear conceptos, generar cargos, registrar/conciliar/anular pagos o
  enviar recordatorios, entonces el sistema deberá rechazarlo con `403`.
- **PAG-R01.4** — El sistema deberá mostrar la entrada «Pagos» en el menú
  lateral del plantel (`SPEC-013`, grupo «Plantel») exactamente cuando el
  plantel sea `privada` o `subvencionada` y la persona tenga `ver-pagos` o
  `gestionar-pagos` (`NAV-R03.3`).

### PAG-R02 — Conceptos de cobro y configuración de cobranza (`F2-15`)

**Historia:** Como Administrador, quiero definir los conceptos de cobro de cada
año escolar, la tasa de cambio de referencia y los datos bancarios del plantel
para estandarizar la cobranza.

**Criterios de aceptación (EARS):**

- **PAG-R02.1** — Cuando un usuario con `gestionar-pagos` crea un concepto de
  cobro para un año escolar, el sistema deberá exigir un nombre único dentro de
  ese año escolar, tipo (`inscripcion`, `mensualidad` u `otro`), monto de
  referencia positivo en USD (hasta 2 decimales), alcance (todo el plantel o
  niveles/grados específicos) y día de vencimiento (`1` – `28`) cuando el tipo
  es `mensualidad`.
- **PAG-R02.2** — El sistema deberá permitir editar o desactivar un concepto de
  cobro; si el concepto ya tiene cargos generados, entonces el sistema no deberá
  eliminarlo ni modificar los importes de los cargos ya emitidos.
- **PAG-R02.3** — El sistema deberá permitir configurar en el plantel la tasa de
  cambio de referencia vigente (`VES` por `1 USD`, valor positivo con hasta 4
  decimales) y las instrucciones/cuentas bancarias o Pago Móvil institucionales
  que se muestran a los representantes, registrando el cambio de tasa en la
  bitácora del plantel (`SPEC-005`).

### PAG-R03 — Generación de cargos, becas/descuentos y anulación (`F2-15`, `F2-16`)

**Historia:** Como Administrador, quiero emitir cargos mensuales o de inscripción
de forma masiva o individual aplicando automáticamente las becas vigentes, y
poder anular cargos emitidos por error con auditoría.

**Criterios de aceptación (EARS):**

- **PAG-R03.1** — Cuando un usuario con `gestionar-pagos` genera cargos para un
  concepto activo (en lote para los estudiantes con inscripción activa dentro
  del alcance del concepto en el año escolar, o de forma individual para un
  estudiante), indicando código de período (ej. `2026-10` o `inscripcion`) y
  fecha de vencimiento, el sistema deberá emitir un cargo por cada estudiante
  sin duplicar cargos vigentes (no anulados) para la misma combinación de
  estudiante, concepto y período.
- **PAG-R03.2** — El sistema deberá permitir registrar, editar o revocar becas o
  descuentos por estudiante y año escolar (porcentuales de `1 %` a `100 %` o
  monto fijo positivo en USD, para un concepto específico o para todos los
  conceptos), aplicando el descuento automáticamente al generar nuevos cargos
  sin producir montos negativos; cuando el descuento cubre el `100 %` del monto
  base, el cargo deberá nacer en estado `exonerado` con saldo `0`.
- **PAG-R03.3** — Cuando un usuario con `gestionar-pagos` anula un cargo sin
  pagos aprobados vigentes indicando un motivo obligatorio, el sistema deberá
  marcarlo como `anulado`, excluirlo del saldo adeudado y registrar la anulación
  en la bitácora del plantel, sin borrar la fila físicamente.
- **PAG-R03.4** — Si se intenta anular un cargo que tiene pagos aprobados
  vigentes, entonces el sistema deberá rechazar la anulación indicando que
  primero deben anularse los pagos asociados.

### PAG-R04 — Registro de pagos directos, abonos parciales y multimoneda (`F2-16`)

**Historia:** Como Administrador o cajero autorizado, quiero registrar pagos
totales o abonos parciales en USD o bolívares con la tasa aplicada, garantizando
que nunca se cobre de más por doble registro o concurrencia.

**Criterios de aceptación (EARS):**

- **PAG-R04.1** — Cuando un usuario con `gestionar-pagos` registra un pago en
  caja para uno o varios cargos pendientes/parciales de un estudiante indicando
  método (`efectivo_usd`, `efectivo_ves`, `transferencia`, `pago_movil`,
  `zelle`, `punto_venta`, `otro`), moneda (`USD` o `VES`), monto pagado
  positivo, tasa de cambio positiva (obligatoria cuando la moneda es `VES`),
  referencia (obligatoria en métodos no en efectivo) y fecha de pago, el sistema
  deberá calcular y almacenar de forma inmutable la moneda original, el monto
  original en céntimos, la tasa aplicada y el equivalente exacto en céntimos de
  USD.
- **PAG-R04.2** — Si el monto equivalente en USD del pago (o alguna de sus
  asignaciones por cargo) excede el saldo pendiente de los cargos seleccionados,
  entonces el sistema deberá rechazar la operación sin aplicar cambios
  parciales.
- **PAG-R04.3** — Cuando un pago queda aprobado en caja, el sistema deberá
  actualizar el monto abonado y el estado de cada cargo afectado (`pendiente` →
  `parcial` si queda saldo > 0, o `pagado` si saldo = 0) dentro de la misma
  transacción con bloqueo de fila sobre los cargos para prevenir sobrepagos
  concurrentes, y registrar el evento en la bitácora del plantel.

### PAG-R05 — Estado de cuenta en el Portal del Representante y conciliación (`F2-16`, `SPEC-020`)

**Historia:** Como Representante, quiero consultar los cargos y pagos de mis
representados y reportar pagos con su comprobante desde el Portal para que el
plantel los verifique y emita mi recibo.

**Criterios de aceptación (EARS):**

- **PAG-R05.1** — Donde el plantel sea `privada` o `subvencionada`, cuando un
  representante vinculado (`EST-R08.2`) abre el estado de cuenta de su
  representado en el Portal, el sistema deberá mostrar únicamente los cargos,
  abonos, saldo pendiente, datos bancarios del plantel y pagos (pendientes,
  aprobados o rechazados) de ese estudiante; si intenta consultar o operar sobre
  un estudiante fuera de su vínculo, el sistema deberá responder `404`.
- **PAG-R05.2** — Cuando un representante vinculado reporta un pago para uno o
  más cargos pendientes/parciales de su representado indicando método, moneda
  (`USD` o `VES`), monto, tasa aplicada (si es `VES`), referencia, fecha de pago
  y comprobante opcional (`PNG`, `JPEG`, `WEBP` o `PDF` de hasta `5 MB`), el
  sistema deberá registrar el pago en estado `pendiente_verificacion` sin
  descontar todavía los saldos de los cargos, almacenar el comprobante en disco
  privado del plantel y notificar a los usuarios con `gestionar-pagos`
  (`SPEC-019`).
- **PAG-R05.3** — Cuando un usuario con `gestionar-pagos` aprueba un pago en
  estado `pendiente_verificacion`, el sistema deberá verificar bajo bloqueo
  transaccional que los cargos conservan saldo suficiente, aplicar los abonos,
  generar el recibo PDF inmutable, registrar la aprobación en la bitácora del
  plantel y notificar al representante.
- **PAG-R05.4** — Cuando un usuario con `gestionar-pagos` rechaza un pago en
  estado `pendiente_verificacion` indicando un motivo obligatorio, el sistema
  deberá marcarlo como `rechazado` sin alterar los saldos, registrar el rechazo
  en la bitácora del plantel y notificar el motivo al representante.
- **PAG-R05.5** — Si se intenta aprobar o rechazar un pago que ya no está en
  estado `pendiente_verificacion`, entonces el sistema deberá rechazar la acción
  con conflicto (`409`) sin duplicar abonos ni recibos.

### PAG-R06 — Recibos de pago numerados e inmutables y anulación auditada (`F2-17`)

**Historia:** Como Representante y Administrador, quiero recibir un comprobante
PDF numerado e inmutable por cada pago aprobado, y poder anular un pago
registrado por error revirtiendo los saldos con trazabilidad completa.

**Criterios de aceptación (EARS):**

- **PAG-R06.1** — Cuando un pago queda aprobado (en caja o por conciliación), el
  sistema deberá asignarle un número de recibo correlativo único dentro del
  plantel (seguro bajo concurrencia) y generar un recibo interno en PDF
  inmutable almacenado en disco privado con su huella `SHA-256`, incluyendo
  logo, nombre y RIF del plantel (si están configurados), número de recibo,
  datos del estudiante, detalle de cargos abonados, moneda/monto/tasa aplicada y
  la leyenda explícita «Recibo interno de pago — no constituye factura fiscal».
- **PAG-R06.2** — El sistema deberá permitir descargar el recibo PDF únicamente
  a miembros activos del plantel con `ver-pagos`/`gestionar-pagos` y a los
  representantes vinculados del estudiante correspondiente, sirviéndolo con
  cabeceras seguras (`Cache-Control: private, no-store`,
  `X-Content-Type-Options: nosniff`) y devolviendo `403` o `404` a cualquier
  tercero no autorizado.
- **PAG-R06.3** — Cuando un usuario con `gestionar-pagos` anula un pago aprobado
  indicando un motivo obligatorio, el sistema deberá marcar el pago y su recibo
  como `anulado`, revertir exactamente los montos abonados en los cargos
  asociados (recalculando sus estados `pagado` → `parcial` / `pendiente`),
  conservar los registros sin borrado físico, registrar la anulación en la
  bitácora del plantel y notificar al representante.

### PAG-R07 — Panel de morosidad, estadísticas y recordatorios (`F2-18`)

**Historia:** Como Administrador y Director, quiero consultar el resumen de
cobranza y los estudiantes con pagos vencidos, y enviar recordatorios formales
sin afectar jamás los derechos académicos del estudiante.

**Criterios de aceptación (EARS):**

- **PAG-R07.1** — El sistema deberá mostrar a usuarios con `ver-pagos` o
  `gestionar-pagos` un resumen de cobranza para el año escolar seleccionado con
  totales emitidos, cobrados, pendientes y vencidos en USD, conteo de pagos por
  conciliar, y un listado filtrable por estado (`al_dia`, `pendiente`,
  `moroso`), grado/sección y búsqueda por estudiante con días de mora.
- **PAG-R07.2** — Cuando un usuario con `gestionar-pagos` envía recordatorios de
  pago (individual o en lote para morosos/sección), el sistema deberá despachar
  la notificación interna y por correo a los representantes vinculados mediante
  `Notifications` (`SPEC-019`), aplicando un enfriamiento mínimo de `24 horas`
  por estudiante para evitar duplicados el mismo día.
- **PAG-R07.3** — La existencia de cargos pendientes o vencidos (morosidad) no
  deberá bloquear ni restringir en ningún caso la carga o consulta de
  calificaciones, la asistencia ni la emisión o descarga de boletas y
  constancias escolares (cumplimiento LOE/MPPE).

### PAG-R08 — Aislamiento multi-tenant y planteles inactivos (`S-01`, `S-02`, `RSP-R08`)

**Historia:** Como operador de plataforma y Director, quiero garantía de que
ningún dato financiero, comprobante ni recibo de un plantel es visible ni
accesible desde otro plantel o cuando el plantel está inactivo.

**Criterios de aceptación (EARS):**

- **PAG-R08.1** — Todas las tablas propias de `Billing` deberán estar protegidas
  con Row Level Security (`S-01`, `S-02`), garantizando aislamiento estricto de
  conceptos, becas, cargos, pagos, comprobantes y numeración de recibos entre
  planteles tanto en PostgreSQL directo como en PgBouncer en modo transacción.
- **PAG-R08.2** — Mientras un plantel esté inactivo (`RSP-R08`), todas las
  rutas, acciones de cobranza y descargas de recibos o comprobantes de `Billing`
  deberán responder `404`.

## Requisitos no funcionales

- **PAG-NF01** — **Aritmética monetaria exacta:** todos los montos en `USD` y
  `VES` se almacenan y calculan exclusivamente en enteros de céntimos (y tasas
  de cambio con escala fija entera `× 10 000`), prohibiendo aritmética de punto
  flotante en cálculos de saldos, descuentos o conversiones.
- **PAG-NF02** — **Seguridad de archivos y rate limiting (`S-06`, `S-09`,
  `S-10`):** los comprobantes subidos por representantes se validan por firma de
  bytes real (`PNG`/`JPEG`/`WEBP`/`PDF`, `<= 5 MB`), se guardan con nombre
  aleatorio en disco privado del plantel y se sirven con
  `X-Content-Type-Options: nosniff`; el reporte de pagos se limita a `10/min` y
  las descargas de recibos/comprobantes a `30/min` por cuenta y plantel.
- **PAG-NF03** — **Inmutabilidad y bitácora financiera (`SPEC-005`):** ningún
  pago aprobado, recibo emitido ni cargo con historial se borra físicamente; los
  cambios de tasa de referencia, becas, anulaciones de cargos y pagos, y
  aprobaciones/rechazos de pagos quedan registrados en la bitácora del plantel.
- **PAG-NF04** — **Rendimiento (`Q-04`):** la consulta del panel de cobranza y
  morosidad (con 500 estudiantes y 5 000 cargos) y la emisión de un recibo PDF
  individual deberán ejecutarse en `< 500 ms` p95.
- **PAG-NF05** — **Accesibilidad móvil-primero (`Q-05`):** las pantallas de
  Pagos (gestión administrativa y vista financiera del Portal del Representante)
  deberán pasar `axe-core` (WCAG 2.1 AA) sin violaciones críticas ni serias en
  `1280 px` y `360 px` sin desbordamiento horizontal.

## Fuera de alcance y preguntas abiertas

No quedan preguntas bloqueantes abiertas tras las decisiones de producto
confirmadas el 2026-12-03. Quedan explícitamente para Fase 3 (`F3-01` – `F3-03`)
la facturación fiscal SENIAT, las pasarelas automáticas de pago online y la
contabilidad avanzada.

## Matriz de trazabilidad

| Criterio | Test(s) |
|----------|---------|
| PAG-R01.1 | `tests/Unit/Billing/Domain/PaymentLifecycleTest.php` › «validates allocations, currency rates, approval/rejection/void transitions and billing policy», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-R01.2 | `tests/Feature/Billing/Infrastructure/GrantBillingPermissionsMigrationTest.php` › «grants billing permissions to existing institutions, enables billing notification category and rolls back cleanly» |
| PAG-R01.3 | `tests/Unit/Billing/Domain/PaymentLifecycleTest.php` › «validates allocations, currency rates, approval/rejection/void transitions and billing policy», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-R01.4 | `tests/Unit/Workspace/Domain/CapabilitiesTest.php` › «shows each entry to whoever meets its condition», `tests/Feature/Workspace/NavigationRouteParityTest.php` › «an entry shows exactly when its screen opens», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-R02.1 | `tests/Unit/Billing/Domain/ChargeAndDiscountTest.php` › «applies scholarships without negative balances and enforces charge payment and void invariants», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R02.2 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R02.3 | `tests/Feature/Billing/Infrastructure/BillingInfrastructureTest.php` › «persists billing aggregates under RLS, validates evidence magic bytes and renders immutable non-fiscal receipt PDFs», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R03.1 | `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R03.2 | `tests/Unit/Billing/Domain/ChargeAndDiscountTest.php` › «applies scholarships without negative balances and enforces charge payment and void invariants», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R03.3 | `tests/Unit/Billing/Domain/ChargeAndDiscountTest.php` › «applies scholarships without negative balances and enforces charge payment and void invariants», `tests/Feature/Billing/Infrastructure/BillingInfrastructureTest.php` › «persists billing aggregates under RLS, validates evidence magic bytes and renders immutable non-fiscal receipt PDFs» |
| PAG-R03.4 | `tests/Unit/Billing/Domain/ChargeAndDiscountTest.php` › «applies scholarships without negative balances and enforces charge payment and void invariants», `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory» |
| PAG-R04.1 | `tests/Unit/Billing/Domain/MoneyAndExchangeRateTest.php` › «operates USD and VES in integer cents and converts with deterministic half-up rounding», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R04.2 | `tests/Unit/Billing/Domain/ChargeAndDiscountTest.php` › «applies scholarships without negative balances and enforces charge payment and void invariants», `tests/Unit/Billing/Domain/PaymentLifecycleTest.php` › «validates allocations, currency rates, approval/rejection/void transitions and billing policy» |
| PAG-R04.3 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics», `tests/Isolation/BillingConcurrencyTest.php` › «prevents concurrent overpayments and assigns unique sequential receipt numbers under row locking» |
| PAG-R05.1 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-R05.2 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-R05.3 | `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R05.4 | `tests/Unit/Billing/Domain/PaymentLifecycleTest.php` › «validates allocations, currency rates, approval/rejection/void transitions and billing policy», `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory» |
| PAG-R05.5 | `tests/Unit/Billing/Domain/PaymentLifecycleTest.php` › «validates allocations, currency rates, approval/rejection/void transitions and billing policy», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R06.1 | `tests/Feature/Billing/Infrastructure/BillingInfrastructureTest.php` › «persists billing aggregates under RLS, validates evidence magic bytes and renders immutable non-fiscal receipt PDFs», `tests/Isolation/BillingIsolationTest.php` › «isolates billing records, files and receipt sequences across institutions under PostgreSQL and PgBouncer», `tests/Isolation/BillingConcurrencyTest.php` › «prevents concurrent overpayments and assigns unique sequential receipt numbers under row locking» |
| PAG-R06.2 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-R06.3 | `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R07.1 | `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R07.2 | `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory», `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R07.3 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-R08.1 | `tests/Feature/TenantTableTest.php` › «every table with an institution_id column enforces Row Level Security», `tests/Isolation/BillingIsolationTest.php` › «isolates billing records, files and receipt sequences across institutions under PostgreSQL and PgBouncer» |
| PAG-R08.2 | `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-NF01 | `tests/Unit/Billing/Domain/MoneyAndExchangeRateTest.php` › «operates USD and VES in integer cents and converts with deterministic half-up rounding», `tests/Architecture/LayersTest.php` › «the modules Billing builds on never depend on it» |
| PAG-NF02 | `tests/Feature/Billing/Infrastructure/BillingInfrastructureTest.php` › «persists billing aggregates under RLS, validates evidence magic bytes and renders immutable non-fiscal receipt PDFs», `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions» |
| PAG-NF03 | `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics» |
| PAG-NF04 | `tests/Feature/Billing/BillingPerformanceTest.php` › «renders billing dashboard for 500 students with 5000 charges and generates a receipt PDF under 500ms» |
| PAG-NF05 | `tests/Browser/BillingTest.php` › «renders billing dashboard, student account and guardian billing portal without axe accessibility violations at desktop and 360px» |
