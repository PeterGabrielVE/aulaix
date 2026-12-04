---
spec: 022-pagos
estado: implementando
fecha: 2026-12-03
aprobada: 2026-12-03
diseño: design.md
adr: ../adr/0019-contabilidad-entera-conciliacion-y-recibos-de-pagos.md
---

# Tareas — Pagos, aranceles, conciliación y morosidad (`Billing`)

Reglas:

- Una tarea = un cambio pequeño, revisable y que deja la suite en verde.
- Cada tarea cita los criterios que cubre y el test que la verifica.
- Orden de dentro hacia fuera: dominio → aplicación → migraciones/adaptadores → HTTP/seguridad/rendimiento/arquitectura → UI/accesibilidad/aislamiento/cierre.
- TDD (Q-02): primero el test en rojo.
- Marca `[x]` al terminar y añade el test a la matriz de `requirements.md`.

---

## PR A — Dominio puro, casos de uso, migraciones y adaptadores de infraestructura

- [x] **T-01** — Capa de dominio pura en `src/Billing/Domain/`:
  `MoneyUsd`, `MoneyVes`, `Currency`, `ExchangeRate`, `PaymentMethod`,
  `FeeConceptType`, `ChargeStatus`, `PaymentStatus`, `DiscountType`,
  `BillingSettings`, `FeeConcept`, `StudentDiscount`, `Charge`, `Payment`,
  `PaymentAllocation`, `PaymentReceipt`, `BillingPolicy` y las 5 excepciones
  (`BillingNotEnabledForInstitution`, `OverpaymentRejected`,
  `ChargeCannotBeVoided`, `PaymentAlreadyResolved`, `InvalidReceiptEvidence`).
  - Criterios: PAG-R01.1, PAG-R01.3, PAG-R02.1, PAG-R02.2, PAG-R03.2,
    PAG-R03.3, PAG-R03.4, PAG-R04.1, PAG-R04.2, PAG-R05.5, PAG-R06.1,
    PAG-R06.3, PAG-NF01
  - Tests:
    - `tests/Unit/Billing/Domain/MoneyAndExchangeRateTest.php` › «operates USD and VES in integer cents and converts with deterministic half-up rounding»
    - `tests/Unit/Billing/Domain/ChargeAndDiscountTest.php` › «applies scholarships without negative balances and enforces charge payment and void invariants»
    - `tests/Unit/Billing/Domain/PaymentLifecycleTest.php` › «validates allocations, currency rates, approval/rejection/void transitions and billing policy»
  - Hecho cuando: todas las invariantes pasan sin Laravel ni `float` y
    `LayersTest` confirma que `Billing\Domain` es PHP puro.

- [x] **T-02** — Puertos, DTOs y casos de uso en `src/Billing/Application/`:
  todos los puertos de `Port/`, DTOs, `ReceiptIssuer`, los 16 casos de uso
  (configuración, conceptos, becas, cargos, pagos en caja, reporte de
  representante, conciliación aprobar/rechazar, anulación, descargas,
  estado de cuenta del portal, panel de morosidad y recordatorios) con fixture
  en memoria `tests/Fixtures/Billing/FakeBillingWorld.php`.
  - Criterios: PAG-R01.1, PAG-R01.3, PAG-R02.1 – R02.3, PAG-R03.1 – R03.4,
    PAG-R04.1 – R04.3, PAG-R05.1 – R05.5, PAG-R06.1 – R06.3, PAG-R07.1 – R07.2,
    PAG-NF01, PAG-NF03
  - Test: `tests/Unit/Billing/Application/BillingUseCasesTest.php` › «executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory»
  - Hecho cuando: todos los casos de uso pasan en memoria validando saldos,
    auditoría y notificaciones sin base de datos.

- [x] **T-03** — Migraciones reversibles de permisos, categoría de notificación
  y las 7 tablas RLS de `Billing`:
  - `IdentityAccess`: `Permission::ManageBilling` (`gestionar-pagos`) y
    `Permission::ViewBilling` (`ver-pagos`) en `BaseRole` (`Administrador`:
    ambos; `Director`: `ver-pagos`) + migración reversible para planteles
    existentes;
  - `Notifications`: `NotificationCategory::Billing = 'billing'` + actualización
    en `NotificationPreferences` + migración reversible del `CHECK` en
    `notifications`;
  - `Billing`: migración de `billing_settings`, `billing_fee_concepts`,
    `billing_student_discounts`, `billing_charges` (con índice único parcial
    `WHERE status <> 'voided'` e índices de morosidad), `billing_payments`,
    `billing_payment_allocations` y `billing_receipts`, todas con
    `belongsToInstitution()` + `RowLevelSecurity::enable()`.
  - Criterios: PAG-R01.2, PAG-R03.1, PAG-R06.1, PAG-R08.1, PAG-NF01, PAG-NF03
  - Tests:
    - `tests/Feature/Billing/Infrastructure/GrantBillingPermissionsMigrationTest.php` › «grants billing permissions to existing institutions, enables billing notification category and rolls back cleanly»
    - `tests/Feature/TenantTableTest.php` › «every table with an institution_id column enforces Row Level Security»
  - Hecho cuando: migraciones `up`/`down` y `TenantTableTest` pasan en
    PostgreSQL real sin romper pruebas existentes.

- [x] **T-04** — Adaptadores de `src/Billing/Infrastructure/`, plantilla Blade
  del recibo PDF y registro del módulo:
  - `Eloquent*Repository` (6 repositorios con `FOR UPDATE` ordenado en cargos,
    pagos y `billing_settings`);
  - `PrivateDiskBillingFileStorage` (disco privado + validación estricta de
    magic bytes `PNG`/`JPEG`/`WEBP`/`PDF`, `<= 5 MB`);
  - `DomPdfReceiptRenderer` + `resources/views/billing/receipt.blade.php`
    (logo, RIF, desglose, moneda/tasa y leyenda obligatoria no fiscal);
  - `GateBillingAccess`, `SchoolBillingContextAdapter`,
    `NotificationsBillingAdapter` (con `dedupKey` diario para enfriamiento 24 h)
    y `BillingServiceProvider`.
  - Criterios: PAG-R02.3, PAG-R04.3, PAG-R05.2, PAG-R06.1, PAG-R07.2, PAG-R08.1,
    PAG-NF02
  - Test: `tests/Feature/Billing/Infrastructure/BillingInfrastructureTest.php` › «persists billing aggregates under RLS, validates evidence magic bytes and renders immutable non-fiscal receipt PDFs»
  - Hecho cuando: los repositorios, almacenamiento privado y generación PDF
    pasan en PostgreSQL real.

---

## PR B — `Workspace`, adaptador HTTP, seguridad, rendimiento y arquitectura

- [ ] **T-05** — Menú en `Workspace`, middleware `EnsureBillingEnabled`,
  rate limiters, controladores y rutas:
  - `Workspace`: `Capabilities::$billingEnabled` alimentado desde
    `InstitutionSettingsQuery` en `GateViewerCapabilities`, `MenuEntry::Billing`
    en `MenuGroup::Institution` y `MenuCatalog`;
  - `App\Http\Middleware\EnsureBillingEnabled` (alias `billing.enabled` en
    `bootstrap/app.php`, `404` en planteles `pública`);
  - rate limiters `billing-reports` (`10/min`) y `billing-downloads` (`30/min`)
    en `AppServiceProvider`;
  - `App\Http\Controllers\BillingController`,
    `App\Http\Controllers\GuardianBillingController` y rutas en `routes/web.php`.
  - Criterios: PAG-R01.1, PAG-R01.3, PAG-R01.4, PAG-NF02
  - Tests:
    - `tests/Unit/Workspace/Domain/CapabilitiesTest.php` › «shows each entry to whoever meets its condition»
    - `tests/Feature/Workspace/NavigationRouteParityTest.php` › «an entry shows exactly when its screen opens»
  - Hecho cuando: paridad de menú/rutas pasa en planteles `privada`,
    `subvencionada` y `pública` para los 6 roles base.

- [ ] **T-06** — Pruebas HTTP de extremo a extremo de `Billing` y no bloqueo
  académico LOE/MPPE:
  - `tests/Feature/Billing/BillingHttpTest.php`: configuración de tasa y datos
    bancarios, conceptos y protección de cargos emitidos, becas (incl. 100 %
    exonerado), emisión masiva sin duplicados, re-emisión tras anulación,
    pagos directos `USD`/`VES` parciales y totales, estado de cuenta y reporte
    con comprobante desde el Portal del Representante, aprobación y rechazo con
    `409` ante doble resolución, descarga del recibo PDF con cabeceras seguras,
    anulación auditada que revierte saldos, panel de morosidad y recordatorios
    con enfriamiento `24 h`, y verificación explícita de que la morosidad nunca
    bloquea calificaciones, asistencia ni descarga de boletas (`PAG-R07.3`).
  - Criterios: PAG-R02.1 – R02.3, PAG-R03.1 – R03.4, PAG-R04.1 – R04.3,
    PAG-R05.1 – R05.5, PAG-R06.1 – R06.3, PAG-R07.1 – R07.3, PAG-NF01, PAG-NF03
  - Test: `tests/Feature/Billing/BillingHttpTest.php` › «runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics»
  - Hecho cuando: todos los flujos funcionales y auditoría pasan en verde.

- [ ] **T-07** — Suite de seguridad y prueba de rendimiento (`< 500 ms` p95):
  - `tests/Feature/Billing/BillingSecurityTest.php`: plantel `pública` (`404`
    en todas las rutas y menú oculto), `Director` solo lectura (`403` en
    mutaciones), `Docente`/`Representante`/`Estudiante` (`403` en rutas
    administrativas), IDOR de representante (`404` en consultas, reportes y
    descargas de otro estudiante), archivo falsificado (`422`), rate limits
    `billing-reports` (`10/min` → `429`) y `billing-downloads` (`30/min` →
    `429`), y plantel inactivo (`404`).
  - `tests/Feature/Billing/BillingPerformanceTest.php` (`--group=perf`): panel
    de morosidad con 500 estudiantes y 5 000 cargos + emisión de recibo PDF en
    `< 500 ms`.
  - Criterios: PAG-R01.1, PAG-R01.3, PAG-R05.1, PAG-R05.2, PAG-R06.2,
    PAG-R08.2, PAG-NF02, PAG-NF04
  - Tests:
    - `tests/Feature/Billing/BillingSecurityTest.php` › «enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions»
    - `tests/Feature/Billing/BillingPerformanceTest.php` › «renders billing dashboard for 500 students with 5000 charges and generates a receipt PDF under 500ms»
  - Hecho cuando: ambos tests pasan en PostgreSQL real.

- [ ] **T-08** — Blindaje arquitectónico en `tests/Architecture/LayersTest.php`:
  - `BillingController` y `GuardianBillingController` en `MIGRATED_CONTROLLERS`;
  - regla `the modules Billing builds on never depend on it`;
  - verificación de que `Billing\Domain` es PHP puro sin Laravel/Eloquent.
  - Criterios: PAG-R01.1, PAG-NF01
  - Test: `tests/Architecture/LayersTest.php` › «the modules Billing builds on never depend on it»
  - Hecho cuando: toda la suite de `LayersTest` pasa en verde.

---

## PR C — UI Inertia, accesibilidad `axe-core`, aislamiento RLS/concurrencia y cierre documental

- [ ] **T-09** — Pantallas Inertia de Pagos y enlace en el Portal del
  Representante:
  - `resources/js/Pages/Billing/Index.vue`: resumen de cobranza, pestañas
    accesibles por teclado (Morosidad y cuentas, Conciliación pendiente,
    Conceptos y generación de cargos, Configuración de tasa y cuentas),
    acciones condicionales a `canManage` y cero `v-html`;
  - `resources/js/Pages/Billing/StudentAccount.vue`: estado de cuenta del
    estudiante, becas, registro de pago en caja (`USD`/`VES`), descarga de
    recibos/comprobantes y anulación con motivo;
  - `resources/js/Pages/Billing/GuardianAccount.vue`: estado de cuenta del
    representado, instrucciones bancarias del plantel, descarga de recibos
    aprobados y formulario para reportar pago con comprobante;
  - `resources/js/Pages/GuardianPortal/Show.vue`: enlace «Estado de cuenta y
    pagos» visible únicamente cuando el plantel es `privada`/`subvencionada`;
  - compilación limpia con `npm run build` y aserción estricta `->component(...)`
    en `BillingHttpTest`.
  - Criterios: PAG-R02.3, PAG-R05.1, PAG-R05.2, PAG-R07.1, PAG-NF05
  - Test: `tests/Browser/BillingTest.php` › «renders billing dashboard, student account and guardian billing portal without axe accessibility violations at desktop and 360px»
  - Hecho cuando: `npm run build` compila limpio y todas las pantallas cargan sin
    errores.

- [ ] **T-10** — Prueba de accesibilidad en navegador real (`axe-core`):
  - `tests/Browser/BillingTest.php`: recorre `/pagos`,
    `/pagos/estudiantes/{student}` y `/mis-representados/{student}/pagos` en
    `1280 px` y `360 px` verificando `assertNoAccessibilityIssues(3)` y cero
    desbordamiento horizontal.
  - Criterios: PAG-NF05
  - Test: `tests/Browser/BillingTest.php` › «renders billing dashboard, student account and guardian billing portal without axe accessibility violations at desktop and 360px»
  - Hecho cuando: Playwright + `axe-core` pasan en verde en ambos anchos.

- [ ] **T-11** — Aislamiento RLS multi-plantel (PostgreSQL + PgBouncer):
  - añadir las 7 tablas `billing_*` (en orden hijo→padre) a
    `tests/IsolationTestCase.php::TENANT_TABLES`;
  - `tests/Isolation/BillingIsolationTest.php`: dos planteles con conceptos,
    becas, cargos, pagos y recibos propios verificando aislamiento total y
    correlativos independientes (`REC-000001` en cada plantel) en PostgreSQL
    directo y bajo `phpunit.pgbouncer.xml`.
  - Criterios: PAG-R06.1, PAG-R08.1
  - Test: `tests/Isolation/BillingIsolationTest.php` › «isolates billing records, files and receipt sequences across institutions under PostgreSQL and PgBouncer»
  - Hecho cuando: toda la suite `--group=rls` pasa en PostgreSQL directo y
    PgBouncer.

- [ ] **T-12** — Concurrencia real en PostgreSQL (sobrepagos y correlativos):
  - `tests/Isolation/BillingConcurrencyTest.php`: dos conexiones reales en
    paralelo contra PostgreSQL verificando que el bloqueo `FOR UPDATE` impide
    sobrepagos simultáneos sobre un mismo cargo y asigna correlativos de recibo
    estrictamente distintos sin colisión.
  - Criterios: PAG-R04.3, PAG-R05.5, PAG-R06.1
  - Test: `tests/Isolation/BillingConcurrencyTest.php` › «prevents concurrent overpayments and assigns unique sequential receipt numbers under row locking»
  - Hecho cuando: el test pasa en PostgreSQL directo y bajo PgBouncer.

- [ ] **T-13** — Cierre documental, trazabilidad 32/32 y `/security-review`
  (`S-12`):
  - enmiendas cruzadas en `specs/002-identidad-acceso/requirements.md`
    (`gestionar-pagos`, `ver-pagos`), `specs/013-layout-menu/requirements.md`
    («Pagos» en `NAV-R03`), `specs/019-notificaciones/requirements.md`
    (categoría `billing`) y `specs/020-portal-representante/requirements.md`
    (enlace a estado de cuenta en planteles privados/subvencionados);
  - matriz de trazabilidad **32/32** en `specs/022-pagos/requirements.md`;
  - `/security-review` (`S-12`) documentado en `specs/roadmap.md`;
  - `estado: implementada` en `requirements.md`, `design.md`, `tasks.md`,
    `specs/README.md` y `specs/roadmap.md`.
  - Criterios: todos (`PAG-R01.1` – `PAG-R08.2`, `PAG-NF01` – `PAG-NF05`)
  - Test: `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php`
  - Hecho cuando: `SpecsTest` valida las 32/32 trazas y el checklist final está
    completo.

---

## Verificación final

- [ ] Suites de `Billing`, `Workspace`, `IdentityAccess`, `Notifications`, `GuardianPortal`, `Evaluation`, `Attendance` y `Documents` en verde.
- [ ] Suite completa `--group=rls` en verde en PostgreSQL directo y bajo PgBouncer (`phpunit.pgbouncer.xml`).
- [ ] Prueba de rendimiento `--group=perf` (`BillingPerformanceTest`) `< 500 ms` en verde.
- [ ] Prueba de navegador `tests/Browser/BillingTest.php` (`axe-core` 1280 px y 360 px) en verde.
- [ ] `tests/Architecture/SpecsTest.php`, `tests/Architecture/LayersTest.php` y `tests/Feature/TenantTableTest.php` en verde.
- [ ] `vendor/bin/pint --format agent` sin cambios pendientes y `npm run build` en verde.
- [ ] Matriz de trazabilidad completa (32/32 criterios).
- [ ] `/security-review` ejecutado y sin hallazgos críticos/altos/medios abiertos (S-12).
- [ ] `estado: implementada` actualizado en `requirements.md`, `design.md`, `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
