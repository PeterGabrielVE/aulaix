---
spec: 022-pagos
estado: implementada
fecha: 2026-12-03
aprobada: 2026-12-03
requisitos: requirements.md
adr: ../adr/0019-contabilidad-entera-conciliacion-y-recibos-de-pagos.md
---

# Diseño — Pagos, aranceles, conciliación y morosidad (`Billing`)

## Resumen

Crea el módulo `Billing` (`src/Billing/`) para planteles `privada` y
`subvencionada` (`INS-R02`), con dominio monetario en céntimos enteros
(`USD`/`VES`), gestión de conceptos, becas, cargos, pagos en caja y reportados
por representantes, conciliación con bloqueo transaccional, recibos internos en
PDF numerados e inmutables, panel de morosidad y recordatorios vía
`Notifications` (`SPEC-019`). Sigue [ADR 0019](../adr/0019-contabilidad-entera-conciliacion-y-recibos-de-pagos.md).

## Módulo y capas

```text
src/Billing/
├── Domain/
│   ├── MoneyUsd.php                    VO entero en céntimos de USD (>= 0)
│   ├── MoneyVes.php                    VO entero en céntimos de VES (>= 0)
│   ├── Currency.php                    Enum: USD, VES
│   ├── ExchangeRate.php                VO tasa entera escalada × 10 000 + conversión VES → USD half-up
│   ├── PaymentMethod.php               Enum: efectivo_usd, efectivo_ves, transferencia, pago_movil, zelle, punto_venta, otro
│   ├── FeeConceptType.php              Enum: inscripcion, mensualidad, otro
│   ├── ChargeStatus.php                Enum: pending, partial, paid, waived, voided
│   ├── PaymentStatus.php               Enum: pending_verification, approved, rejected, voided
│   ├── DiscountType.php                Enum: percentage, fixed_usd
│   ├── BillingSettings.php             Entidad: tasa de referencia, instrucciones bancarias, next_receipt_number
│   ├── FeeConcept.php                  Agregado: concepto por año escolar, monto USD, alcance, día de vencimiento
│   ├── StudentDiscount.php             Agregado: beca/descuento por estudiante y año escolar
│   ├── Charge.php                      Agregado: cuenta por cobrar con applyPayment(), revertPayment(), void(), isOverdue()
│   ├── Payment.php                     Agregado: pago con allocations, approve(), reject(), void()
│   ├── PaymentAllocation.php           VO: (chargeId, amountUsdCents)
│   ├── PaymentReceipt.php              Entidad inmutable: correlativo, sha256, pdfPath, status (valid|voided)
│   ├── BillingPolicy.php               Servicio de dominio: permisos y activación por tipo de plantel
│   └── Exception/
│       ├── BillingNotEnabledForInstitution.php   (404)
│       ├── OverpaymentRejected.php               (422)
│       ├── ChargeCannotBeVoided.php              (422)
│       ├── PaymentAlreadyResolved.php            (409)
│       └── InvalidReceiptEvidence.php            (422)
├── Application/
│   ├── Port/
│   │   ├── BillingAccess.php                     Permisos gestionar-pagos / ver-pagos + tipo de plantel
│   │   ├── BillingSettingsRepository.php         Lectura, guardado y reserva bloqueada de correlativo
│   │   ├── FeeConceptRepository.php              Persistencia y consulta de conceptos
│   │   ├── StudentDiscountRepository.php         Persistencia y búsqueda de becas aplicables
│   │   ├── ChargeRepository.php                  Persistencia, bloqueo FOR UPDATE por IDs, detección de duplicados
│   │   ├── PaymentRepository.php                 Persistencia, bloqueo FOR UPDATE, listado de conciliación
│   │   ├── ReceiptRepository.php                 Persistencia y búsqueda de recibos
│   │   ├── BillingFileStorage.php                Almacenamiento privado de comprobantes y recibos PDF
│   │   ├── ReceiptPdfRenderer.php                Renderizado de recibo PDF inmutable
│   │   ├── BillingSchoolContextPort.php          Años escolares, estudiantes inscritos, vínculo familiar y perfil del plantel
│   │   └── BillingNotifierPort.php               Despacho de notificaciones y recordatorios vía Notifications
│   ├── DTO/
│   │   ├── BillingDashboardView.php
│   │   ├── StudentAccountView.php
│   │   ├── ChargeGenerationResult.php
│   │   ├── DownloadedBillingFile.php
│   │   └── ReminderDispatchResult.php
│   ├── Settings/
│   │   ├── UpdateBillingSettingsCommand.php + UpdateBillingSettingsHandler.php
│   ├── Concepts/
│   │   ├── CreateFeeConceptCommand.php + CreateFeeConceptHandler.php
│   │   ├── UpdateFeeConceptCommand.php + UpdateFeeConceptHandler.php
│   │   └── ToggleFeeConceptCommand.php + ToggleFeeConceptHandler.php
│   ├── Discounts/
│   │   ├── UpsertStudentDiscountCommand.php + UpsertStudentDiscountHandler.php
│   │   └── RevokeStudentDiscountCommand.php + RevokeStudentDiscountHandler.php
│   ├── Charges/
│   │   ├── GenerateChargesCommand.php + GenerateChargesHandler.php
│   │   └── VoidChargeCommand.php + VoidChargeHandler.php
│   ├── Payments/
│   │   ├── RecordDirectPaymentCommand.php + RecordDirectPaymentHandler.php
│   │   ├── ReportGuardianPaymentCommand.php + ReportGuardianPaymentHandler.php
│   │   ├── ApprovePaymentCommand.php + ApprovePaymentHandler.php
│   │   ├── RejectPaymentCommand.php + RejectPaymentHandler.php
│   │   ├── VoidPaymentCommand.php + VoidPaymentHandler.php
│   │   ├── ReceiptIssuer.php                     Servicio de aplicación: correlativo + PDF + persistencia inmutable
│   │   ├── DownloadReceiptQuery.php
│   │   └── DownloadEvidenceQuery.php
│   ├── Portal/
│   │   └── ShowGuardianStudentBillingQuery.php
│   └── Dashboard/
│       ├── ShowBillingDashboardQuery.php
│       ├── ShowStudentAccountQuery.php
│       └── SendPaymentRemindersCommand.php + SendPaymentRemindersHandler.php
└── Infrastructure/
    ├── BillingServiceProvider.php
    ├── GateBillingAccess.php
    ├── SchoolBillingContextAdapter.php           Compone Tenancy, AcademicCalendar, AcademicStructure, Enrollment y Students
    ├── NotificationsBillingAdapter.php           Usa DispatchNotificationService (NotificationCategory::Billing)
    ├── PrivateDiskBillingFileStorage.php         Storage::disk(config('tenancy.files_disk')) + validación magic bytes
    ├── DomPdfReceiptRenderer.php                 Renderiza resources/views/billing/receipt.blade.php
    └── Persistence/
        ├── EloquentBillingSettingsRepository.php
        ├── EloquentFeeConceptRepository.php
        ├── EloquentStudentDiscountRepository.php
        ├── EloquentChargeRepository.php
        ├── EloquentPaymentRepository.php
        └── EloquentReceiptRepository.php
```

Módulos existentes con cambios mínimos y acotados (`A-06`):
- `IdentityAccess`: añade `Permission::ManageBilling` (`gestionar-pagos`) y `Permission::ViewBilling` (`ver-pagos`) en `BaseRole` (`Administrador`: ambos; `Director`: `ver-pagos`; nunca `Representante` ni `Estudiante`) + migración reversible para planteles existentes.
- `Workspace`: añade `public bool $billingEnabled = false` a `Capabilities` (alimentado en `GateViewerCapabilities` vía `InstitutionSettingsQuery`), `MenuEntry::Billing = 'billing'` en `MenuGroup::Institution`, y entrada en `MenuCatalog`.
- `Notifications`: añade `NotificationCategory::Billing = 'billing'` + migración reversible del `CHECK` en `notifications` y actualización de `NotificationPreferences`.
- `GuardianPortal` (solo UI `Show.vue` y prop booleano `billingEnabled` desde `InstitutionSettingsQuery`): enlaza al estado de cuenta del estudiante cuando el plantel es `privada`/`subvencionada`, sin importar `Billing`.

## Modelo de dominio

| Elemento | Tipo | Invariantes / responsabilidad |
|----------|------|-------------------------------|
| `MoneyUsd` / `MoneyVes` | Value Object | Enteros en céntimos (`>= 0`); `add`, `subtract` (lanza excepción si queda `< 0`), formateo visual sin `float`. |
| `ExchangeRate` | Value Object | Entero escalado `× 10 000` (`> 0`); convierte céntimos `VES → USD` con redondeo entero determinista *half-up*. |
| `BillingSettings` | Entidad | Mantiene tasa de referencia opcional, instrucciones bancarias/Pago Móvil (`<= 2 000` chars) y correlativo `nextReceiptNumber >= 1`. |
| `FeeConcept` | Agregado | Nombre no vacío (`<= 120`), monto USD `> 0`, alcance válido (`all`, niveles o grados), `dueDay` en `1..28` para mensualidades; protege cargos históricos al desactivar o editar. |
| `StudentDiscount` | Agregado | Porcentaje `1..100` o monto fijo USD `> 0`; calcula descuento acotado a `[0, baseAmountCents]` (nunca saldo negativo). |
| `Charge` | Agregado | `netAmount = baseAmount - discountAmount >= 0`; si `netAmount == 0` nace `waived`; `remaining() = netAmount - paidAmount`; `applyPayment()` rechaza sobrepago y transiciona `pending → partial → paid`; `revertPayment()` recalcula estado; `void()` exige `paidAmount === 0` y motivo no vacío. |
| `Payment` | Agregado | Exige `>= 1` asignación positiva cuya suma iguale exactamente `usdEquivalentCents`; exige tasa `> 0` si `currency === VES`; exige referencia si el método no es efectivo; transiciones válidas: `pending_verification → approved|rejected`, `approved → voided` (con motivo). |
| `PaymentReceipt` | Entidad | Inmutable tras emisión salvo estado `valid → voided` (con motivo y fecha); número formateado `REC-NNNNNN`, huella `SHA-256` y ruta privada. |
| `BillingPolicy` | Servicio de dominio | `isInstitutionEligible(?string $type)` (`privada` o `subvencionada`); aserciones de `canView()` y `canManage()`. |

## Casos de uso (Application)

| Caso de uso | Entrada | Salida | Criterios |
|-------------|---------|--------|-----------|
| `UpdateBillingSettingsHandler` | `UpdateBillingSettingsCommand` | `void` | PAG-R01.1, R01.3, R02.3, NF01, NF03 |
| `CreateFeeConceptHandler` | `CreateFeeConceptCommand` | `int` (conceptId) | PAG-R01.1, R01.3, R02.1, NF01 |
| `UpdateFeeConceptHandler` / `ToggleFeeConceptHandler` | `UpdateFeeConceptCommand` / `ToggleFeeConceptCommand` | `void` | PAG-R01.3, R02.2 |
| `UpsertStudentDiscountHandler` / `RevokeStudentDiscountHandler` | `UpsertStudentDiscountCommand` / `RevokeStudentDiscountCommand` | `int` / `void` | PAG-R01.3, R03.2, NF01, NF03 |
| `GenerateChargesHandler` | `GenerateChargesCommand` | `ChargeGenerationResult` | PAG-R01.3, R03.1, R03.2, NF01 |
| `VoidChargeHandler` | `VoidChargeCommand` | `void` | PAG-R01.3, R03.3, R03.4, NF03 |
| `RecordDirectPaymentHandler` | `RecordDirectPaymentCommand` | `int` (paymentId) | PAG-R01.3, R04.1, R04.2, R04.3, R06.1, NF01, NF03 |
| `ReportGuardianPaymentHandler` | `ReportGuardianPaymentCommand` | `int` (paymentId) | PAG-R01.1, R05.1, R05.2, NF01, NF02 |
| `ApprovePaymentHandler` | `ApprovePaymentCommand` | `int` (receiptId) | PAG-R01.3, R04.3, R05.3, R05.5, R06.1, NF01, NF03 |
| `RejectPaymentHandler` | `RejectPaymentCommand` | `void` | PAG-R01.3, R05.4, R05.5, NF03 |
| `VoidPaymentHandler` | `VoidPaymentCommand` | `void` | PAG-R01.3, R06.3, NF03 |
| `DownloadReceiptQuery` | `(accountId, paymentId)` | `DownloadedBillingFile` | PAG-R06.2, R08.2, NF02 |
| `DownloadEvidenceQuery` | `(accountId, paymentId)` | `DownloadedBillingFile` | PAG-R05.2, R06.2, R08.2, NF02 |
| `ShowGuardianStudentBillingQuery` | `(guardianAccountId, studentId, ?yearId)` | `StudentAccountView` | PAG-R01.1, R05.1, R07.3 |
| `ShowBillingDashboardQuery` / `ShowStudentAccountQuery` | `(accountId, filters)` | `BillingDashboardView` / `StudentAccountView` | PAG-R01.1, R01.3, R07.1, NF04 |
| `SendPaymentRemindersHandler` | `SendPaymentRemindersCommand` | `ReminderDispatchResult` | PAG-R01.3, R07.2, R07.3 |

## Puertos y adaptadores

| Puerto (interfaz) | Capa | Adaptador | Notas |
|-------------------|------|-----------|-------|
| `BillingAccess` | Application | `GateBillingAccess` | Lee Gate (`gestionar-pagos`, `ver-pagos`) + `InstitutionSettingsQuery`. |
| `BillingSettingsRepository`, `FeeConceptRepository`, `StudentDiscountRepository`, `ChargeRepository`, `PaymentRepository`, `ReceiptRepository` | Application | `Eloquent*Repository` | Operan sobre tablas RLS de `Billing` con `FOR UPDATE` en operaciones críticas. |
| `BillingFileStorage` | Application | `PrivateDiskBillingFileStorage` | Disco privado `tenancy.files_disk`; valida magic bytes (`PNG`/`JPEG`/`WEBP`/`PDF`, `<= 5 MB`) antes de persistir. |
| `ReceiptPdfRenderer` | Application | `DomPdfReceiptRenderer` | Genera PDF inmutable desde Blade con logo/RIF y leyenda no fiscal. |
| `BillingSchoolContextPort` | Application | `SchoolBillingContextAdapter` | Compone `InstitutionProfileQuery`, `InstitutionAssetsQuery`, `SchoolYearLookup`, `SectionsOfYearQuery`, `SectionEnrollmentsOnDateQuery` y consultas de `Students`. |
| `BillingNotifierPort` | Application | `NotificationsBillingAdapter` | Llama a `DispatchNotificationService` con `NotificationCategory::Billing` y `dedupKey` diario para recordatorios (`24 h`). |

## Adaptadores de entrada (`app/`)

- Middleware alias `billing.enabled` → `App\Http\Middleware\EnsureBillingEnabled` (responde `404` si el plantel es `pública` o sin tipo elegible).
- Rate limiters en `AppServiceProvider`:
  - `billing-reports`: `10/min` por plantel + cuenta (`PAG-NF02`).
  - `billing-downloads`: `30/min` por plantel + cuenta (`PAG-NF02`).
- Rutas de plantel (`middleware: ['auth', 'active', 'billing.enabled']`):
  - **Administración (`BillingController`):**
    - `GET /pagos` (`billing.index`) → `ShowBillingDashboardQuery` (requiere `ver-pagos` o `gestionar-pagos`).
    - `GET /pagos/estudiantes/{student}` (`billing.students.show`) → `ShowStudentAccountQuery`.
    - `PUT /pagos/configuracion` (`billing.settings.update`) → `UpdateBillingSettingsHandler` (`permission:gestionar-pagos`).
    - `POST /pagos/conceptos` (`billing.concepts.store`) → `CreateFeeConceptHandler`.
    - `PUT /pagos/conceptos/{concept}` (`billing.concepts.update`) → `UpdateFeeConceptHandler`.
    - `POST /pagos/conceptos/{concept}/estado` (`billing.concepts.toggle`) → `ToggleFeeConceptHandler`.
    - `POST /pagos/becas` (`billing.discounts.store`) → `UpsertStudentDiscountHandler`.
    - `DELETE /pagos/becas/{discount}` (`billing.discounts.destroy`) → `RevokeStudentDiscountHandler`.
    - `POST /pagos/cargos/generar` (`billing.charges.generate`) → `GenerateChargesHandler`.
    - `POST /pagos/cargos/{charge}/anular` (`billing.charges.void`) → `VoidChargeHandler`.
    - `POST /pagos/pagos` (`billing.payments.store`) → `RecordDirectPaymentHandler`.
    - `POST /pagos/pagos/{payment}/aprobar` (`billing.payments.approve`) → `ApprovePaymentHandler`.
    - `POST /pagos/pagos/{payment}/rechazar` (`billing.payments.reject`) → `RejectPaymentHandler`.
    - `POST /pagos/pagos/{payment}/anular` (`billing.payments.void`) → `VoidPaymentHandler`.
    - `POST /pagos/recordatorios` (`billing.reminders.send`) → `SendPaymentRemindersHandler`.
  - **Descargas privadas (`BillingController`, `throttle:billing-downloads`):**
    - `GET /pagos/recibos/{payment}` (`billing.receipts.download`) → `DownloadReceiptQuery`.
    - `GET /pagos/comprobantes/{payment}` (`billing.evidence.download`) → `DownloadEvidenceQuery`.
  - **Portal del Representante (`GuardianBillingController`):**
    - `GET /mis-representados/{student}/pagos` (`guardian.billing.show`) → `ShowGuardianStudentBillingQuery`.
    - `POST /mis-representados/{student}/pagos` (`guardian.billing.report`, `throttle:billing-reports`) → `ReportGuardianPaymentHandler`.

## Datos

Todas las tablas de `Billing` usan `$table->belongsToInstitution()` + `RowLevelSecurity::enable('...')` (`S-01`, `S-02`):

1. **`billing_settings`** (1 fila por plantel, `UNIQUE (institution_id)`):
   - `exchange_rate_scaled bigint NULL CHECK (exchange_rate_scaled > 0)`
   - `exchange_rate_updated_at timestamp NULL`
   - `payment_instructions text NULL`
   - `next_receipt_number integer NOT NULL DEFAULT 1 CHECK (next_receipt_number >= 1)`
   - `updated_by foreignId NULL -> users`
2. **`billing_fee_concepts`**:
   - `school_year_id foreignId -> school_years`
   - `name varchar(120) NOT NULL`, `UNIQUE (institution_id, school_year_id, name)`
   - `type varchar(20) NOT NULL CHECK (type IN ('inscripcion','mensualidad','otro'))`
   - `amount_usd_cents bigint NOT NULL CHECK (amount_usd_cents > 0)`
   - `scope_type varchar(20) NOT NULL CHECK (scope_type IN ('all','levels','grades'))`
   - `scope_values jsonb NOT NULL DEFAULT '[]'`
   - `due_day smallint NULL CHECK (due_day BETWEEN 1 AND 28)`
   - `active boolean NOT NULL DEFAULT true`
3. **`billing_student_discounts`**:
   - `school_year_id foreignId -> school_years`, `student_id foreignId -> students`
   - `concept_id foreignId NULL -> billing_fee_concepts` (null = aplica a todos)
   - `discount_type varchar(20) NOT NULL CHECK (discount_type IN ('percentage','fixed_usd'))`
   - `value bigint NOT NULL CHECK (value > 0)` (porcentaje `1..100` o céntimos USD)
   - `reason varchar(255) NOT NULL`, `active boolean NOT NULL DEFAULT true`, `created_by foreignId -> users`
4. **`billing_charges`**:
   - `school_year_id foreignId -> school_years`, `student_id foreignId -> students`, `concept_id foreignId -> billing_fee_concepts`
   - `period_key varchar(40) NOT NULL`, `description varchar(160) NOT NULL`, `due_date date NOT NULL`
   - `base_amount_usd_cents bigint NOT NULL CHECK (base_amount_usd_cents > 0)`
   - `discount_amount_usd_cents bigint NOT NULL DEFAULT 0 CHECK (discount_amount_usd_cents >= 0 AND discount_amount_usd_cents <= base_amount_usd_cents)`
   - `net_amount_usd_cents bigint NOT NULL CHECK (net_amount_usd_cents >= 0)`
   - `paid_amount_usd_cents bigint NOT NULL DEFAULT 0 CHECK (paid_amount_usd_cents >= 0 AND paid_amount_usd_cents <= net_amount_usd_cents)`
   - `status varchar(20) NOT NULL CHECK (status IN ('pending','partial','paid','waived','voided'))`
   - `voided_at timestamp NULL`, `voided_by foreignId NULL`, `void_reason varchar(255) NULL`
   - **Índice único parcial:** `UNIQUE (institution_id, student_id, concept_id, period_key) WHERE status <> 'voided'` (evita duplicados sin impedir re-emisión tras anular un cargo erróneo!).
   - Índices compuestos para panel de morosidad (`PAG-NF04`): `(institution_id, school_year_id, status, due_date)` y `(institution_id, student_id, school_year_id)`.
5. **`billing_payments`**:
   - `student_id foreignId -> students`, `school_year_id foreignId -> school_years`
   - `source varchar(20) NOT NULL CHECK (source IN ('cashier','guardian_portal'))`
   - `status varchar(30) NOT NULL CHECK (status IN ('pending_verification','approved','rejected','voided'))`
   - `method varchar(20) NOT NULL CHECK (method IN ('efectivo_usd','efectivo_ves','transferencia','pago_movil','zelle','punto_venta','otro'))`
   - `currency varchar(3) NOT NULL CHECK (currency IN ('USD','VES'))`
   - `original_amount_cents bigint NOT NULL CHECK (original_amount_cents > 0)`
   - `exchange_rate_scaled bigint NULL CHECK (exchange_rate_scaled > 0)`
   - `usd_equivalent_cents bigint NOT NULL CHECK (usd_equivalent_cents > 0)`
   - `reference varchar(120) NULL`, `paid_on date NOT NULL`, `notes varchar(500) NULL`
   - `evidence_path varchar(255) NULL`, `evidence_mime varchar(60) NULL`, `evidence_bytes integer NULL`
   - `submitted_by foreignId -> users`, `reviewed_by foreignId NULL`, `reviewed_at timestamp NULL`, `rejection_reason varchar(255) NULL`
   - `voided_by foreignId NULL`, `voided_at timestamp NULL`, `void_reason varchar(255) NULL`
   - Índices: `(institution_id, school_year_id, status)` y `(institution_id, student_id, status)`.
6. **`billing_payment_allocations`**:
   - `payment_id foreignId -> billing_payments`, `charge_id foreignId -> billing_charges`
   - `amount_usd_cents bigint NOT NULL CHECK (amount_usd_cents > 0)`
   - `UNIQUE (institution_id, payment_id, charge_id)`.
7. **`billing_receipts`**:
   - `payment_id foreignId -> billing_payments` (`UNIQUE (institution_id, payment_id)`)
   - `receipt_number integer NOT NULL CHECK (receipt_number >= 1)` (`UNIQUE (institution_id, receipt_number)`)
   - `formatted_number varchar(20) NOT NULL` (`REC-000001`)
   - `status varchar(20) NOT NULL CHECK (status IN ('valid','voided'))`
   - `pdf_path varchar(255) NOT NULL`, `pdf_sha256 char(64) NOT NULL`, `pdf_bytes integer NOT NULL CHECK (pdf_bytes > 0)`
   - `issued_by foreignId -> users`, `issued_at timestamp NOT NULL`, `voided_at timestamp NULL`, `void_reason varchar(255) NULL`.

Migración adicional reversible:
- Permisos `gestionar-pagos` y `ver-pagos` en planteles existentes (`IdentityAccess`).
- Extensión de `notifications_category_check` para incluir `'billing'` (`Notifications`).

## Patrones aplicados

| Patrón | Fuerza que resuelve (C-05) |
|--------|----------------------------|
| Value Objects monetarios enteros (`MoneyUsd`, `MoneyVes`, `ExchangeRate`) | Garantiza exactitud contable al céntimo sin errores de coma flotante (`PAG-NF01`). |
| Pesimistic Locking ordenado (`SELECT ... FOR UPDATE ORDER BY id`) | Impide sobrepagos y *deadlocks* ante pagos o conciliaciones concurrentes (`PAG-R04.3`, `PAG-R05.5`). |
| Contador correlativo por plantel en fila bloqueada (`billing_settings FOR UPDATE`) | Asigna números de recibo correlativos únicos por plantel sin secuencias globales ni colisiones (`PAG-R06.1`). |
| Composición por puertos (`BillingSchoolContextPort`, `BillingNotifierPort`) | Desacopla `Billing` de `Students`, `Enrollment`, `Tenancy` y `Notifications` y habilita pruebas unitarias puras en memoria (`A-06`). |
| Validación de magic bytes + disco privado (`PrivateDiskBillingFileStorage`) | Bloquea archivos falsificados y evita exposición directa de comprobantes y recibos (`S-09`, `PAG-NF02`). |

## Modelo de amenazas (STRIDE)

| Amenaza | Vector | Mitigación | Verificado por |
|---------|--------|------------|----------------|
| **S**poofing | Representante intenta reportar pago o descargar recibo/comprobante de un estudiante ajeno (IDOR). | `ShowGuardianStudentBillingQuery`, `ReportGuardianPaymentHandler`, `DownloadReceiptQuery` y `DownloadEvidenceQuery` validan vínculo familiar real (`EST-R08.2`) devolviendo `404` homogéneo. | `tests/Feature/Billing/BillingSecurityTest.php` |
| **T**ampering | Doble aprobación concurrente o pago en caja simultáneo buscando sobrepasar el saldo del cargo, o manipulación de tasa/monto en el cliente. | `FOR UPDATE` sobre cargos y pago; validación de suma exacta de asignaciones y recálculo server-side en céntimos enteros; `409` si ya fue resuelto. | `tests/Isolation/BillingConcurrencyTest.php`, `tests/Feature/Billing/BillingSecurityTest.php` |
| **R**epudiation | Anulación o aprobación de pagos/cargos, cambios de tasa o becas sin rastro de autoría. | `AuditTrail` registra cada operación financiera sensible dentro de la misma transacción; nunca hay borrado físico. | `tests/Feature/Billing/BillingHttpTest.php` |
| **I**nformation disclosure | Fuga de cargos/recibos entre planteles en PgBouncer o acceso a archivos subidos sin autorización / MIME spoofing. | RLS `FORCE` en las 7 tablas (`S-01`), disco privado fuera de `public/`, magic bytes check, `Cache-Control: private, no-store` y `X-Content-Type-Options: nosniff`. | `tests/Isolation/BillingIsolationTest.php`, `tests/Feature/Billing/BillingSecurityTest.php` |
| **D**enial of service | Spam de reportes de pagos o descargas masivas de recibos, o consultas lentas con 5 000 cargos. | Rate limiters `billing-reports` (`10/min`) y `billing-downloads` (`30/min`), límite `5 MB` en comprobantes, índices compuestos en `billing_charges` y consulta agregada en SQL (`< 500 ms` p95). | `tests/Feature/Billing/BillingSecurityTest.php`, `tests/Feature/Billing/BillingPerformanceTest.php` |
| **E**levation of privilege | Usuario de plantel `pública`, `Director` solo lectura (`ver-pagos`), `Docente`, `Representante` o `Estudiante` intenta gestionar pagos o acceder al panel administrativo. | Middleware `EnsureBillingEnabled` (`404` en `pública`), middleware `permission:gestionar-pagos` + verificación en dominio `BillingPolicy` (`403`). | `tests/Feature/Billing/BillingSecurityTest.php`, `tests/Feature/Workspace/NavigationRouteParityTest.php` |

## Errores

| Excepción de dominio | HTTP | Mensaje al usuario |
|----------------------|------|--------------------|
| `BillingNotEnabledForInstitution` (hereda `NotFound`) | 404 | Recurso no disponible para este tipo de plantel. |
| `OverpaymentRejected` (hereda `BusinessRuleViolation`) | 422 | El monto asignado excede el saldo pendiente del cargo seleccionado. |
| `ChargeCannotBeVoided` (hereda `BusinessRuleViolation`) | 422 | No puedes anular un cargo con pagos aprobados vigentes; anula primero sus pagos. |
| `InvalidReceiptEvidence` (hereda `BusinessRuleViolation`) | 422 | El comprobante debe ser una imagen PNG, JPEG, WEBP o un archivo PDF válido de hasta 5 MB. |
| `PaymentAlreadyResolved` (hereda `Conflict`) | 409 | Este pago ya fue conciliado previamente. |
| `AuthorizationDenied` | 403 | No tienes permiso para realizar esta acción en Pagos. |
| `NotFound` | 404 | No encontrado. |

## Estrategia de pruebas

- **Dominio (unit, PHP puro):** `MoneyAndExchangeRateTest`, `ChargeAndDiscountTest`, `PaymentLifecycleTest` (aritmética entera `USD`/`VES`, becas 1–100 %, sobrepagos, transiciones y anulaciones).
- **Aplicación (unit, en memoria con `tests/Fixtures/Billing/FakeBillingWorld.php`):** `BillingUseCasesTest` cubriendo los 16 casos de uso (conceptos, becas, cargos masivos sin duplicados, pagos en caja, reportes y conciliación, recibos, anulación, recordatorios y permisos).
- **Infraestructura (integración, PostgreSQL real):** `GrantBillingPermissionsMigrationTest` (`up`/`down`), `BillingRepositoriesTest` (RLS, índice único parcial tras anulación, `ReceiptPdfRenderer` + `PrivateDiskBillingFileStorage` con magic bytes).
- **Feature (HTTP + seguridad + rendimiento):**
  - `BillingHttpTest`: ciclo completo de administración + portal del representante + recibo PDF + anulación + recordatorios + verificación explícita de que la morosidad no bloquea notas, asistencia ni documentos (`PAG-R07.3`).
  - `BillingSecurityTest`: plantel `pública` `404`, `Director` solo lectura (`403` en mutaciones), `Docente`/`Representante`/`Estudiante` `403`, IDOR `404`, archivo falsificado `422`, rate limits `429`, plantel inactivo `404`.
  - `BillingPerformanceTest` (`--group=perf`): panel de morosidad con 500 estudiantes y 5 000 cargos + emisión de recibo PDF `< 500 ms`.
- **Aislamiento y concurrencia (`--group=rls` en PostgreSQL y PgBouncer):**
  - `BillingIsolationTest`: aislamiento total entre dos planteles en las 7 tablas y correlativos independientes (`REC-000001` en cada plantel).
  - `BillingConcurrencyTest`: dos sesiones concurrentes intentando aprobar/cobrar sobre el mismo cargo sin sobrepago y correlativos únicos sin colisión.
- **Navegador (`axe-core` WCAG 2.1 AA):** `tests/Browser/BillingTest.php` recorriendo `/pagos` y `/mis-representados/{student}/pagos` a `1280 px` y `360 px` sin violaciones ni desbordamiento horizontal.
- **Arquitectura (`LayersTest` + `SpecsTest`):** `BillingController` y `GuardianBillingController` en `MIGRATED_CONTROLLERS`, `Billing\Domain` puro, regla de no dependencia inversa hacia `Billing`, y matriz de trazabilidad 32/32.

## Decisiones y alternativas

Ver [ADR 0019](../adr/0019-contabilidad-entera-conciliacion-y-recibos-de-pagos.md) para el análisis completo de alternativas sobre aritmética entera, bloqueos y correlativos, almacenamiento de recibos/comprobantes y desacoplamiento con `Workspace` y `GuardianPortal`.

## Riesgos y plan de rollback

- **Migraciones reversibles:** las migraciones crean 7 tablas nuevas independientes (`billing_*`), añaden 2 permisos nuevos (`gestionar-pagos`, `ver-pagos`) y amplían el `CHECK` de `notifications.category` para aceptar `'billing'`. En `down()`, se eliminan las 7 tablas en orden hijo→padre, se revocan los permisos añadidos y se restaura el `CHECK` anterior de `notifications` (eliminando antes las notificaciones de categoría `'billing'` si se revierte en desarrollo).
- **Aislamiento de fallo:** si falla la generación de PDF en `DomPdfReceiptRenderer`, la transacción revierte atómicamente el correlativo y la aprobación del pago, evitando estados inconsistentes sin recibo.
- **Impacto cero en planteles públicos:** el middleware `EnsureBillingEnabled` y `Capabilities::$billingEnabled` garantizan que los planteles `pública` no ven ninguna entrada ni ruta nueva.
