---
adr: 0019
título: Contabilidad entera multimoneda, conciliación con bloqueo de filas y recibos PDF inmutables en Billing
estado: aceptada
fecha: 2026-12-03
spec: 022-pagos
---

# ADR 0019 — Contabilidad entera multimoneda, conciliación con bloqueo de filas y recibos PDF inmutables en `Billing`

## Contexto

`SPEC-022` incorpora el módulo `Billing` (`F2-15` – `F2-18`) para planteles
privados y subvencionados en Venezuela. El dominio presenta cuatro desafíos
arquitectónicos con impacto directo en integridad contable, seguridad multi-tenant
(`ADR 0011`) y desacoplamiento modular (`A-06`):

1. **Multimoneda (`USD` / `VES`) y exactitud:** los cargos se expresan en USD,
   pero los pagos se reciben en USD o en bolívares (`VES`) a la tasa BCV/del día.
   Los errores de redondeo de punto flotante provocarían diferencias de céntimos
   que impiden cuadrar cargos o cierran cuentas con saldo residual.
2. **Concurrencia en abonos y correlativo de recibos:** dos cajeros (o una
   aprobación en paralelo a un pago en caja) sobre los mismos cargos podrían
   aprobar un sobrepago; a su vez, dos pagos aprobados simultáneamente en el
   mismo plantel podrían colisionar en el número correlativo de recibo.
3. **Recibos PDF inmutables y comprobantes privados:** los recibos de pago son
   documentos financieros internos (no documentos escolares oficiales con QR de
   `SPEC-012`), y los comprobantes subidos por representantes son archivos no
   confiables (`S-09`).
4. **Activación condicional por tipo de plantel sin dependencias inversas:**
   `Workspace` debe ocultar «Pagos» en planteles `pública` (`PAG-R01.1`,
   `NAV-R03.3`) y `GuardianPortal` debe convivir con el estado de cuenta sin
   introducir dependencias circulares hacia `Billing`.

## Decisión

### 1. Aritmética entera estricta (`MoneyUsd`, `MoneyVes`, `ExchangeRate`)

- Todos los importes monetarios se almacenan como enteros (`bigint` en
  PostgreSQL) expresados en **céntimos** (`100 = 1.00 USD` o `1.00 VES`).
- Las tasas de cambio `VES / USD` se almacenan como enteros `bigint` con escala
  fija `× 10 000` (4 decimales exactos; p. ej. `46.2500 VES/USD` = `462500`).
- La conversión `VES → USD` en `ExchangeRate::vesToUsdCents(int $vesCents): int`
  se calcula con aritmética entera determinista *half-up*:
  `intdiv(($vesCents * 10000) + intdiv($rateScaled, 2), $rateScaled)` (usando
  `bcdiv`/`bcadd` cuando el producto pueda acercarse al límite de 64 bits), sin
  usar `float` en ningún cálculo de dominio.
- Cada pago aprobado o reportado persiste de forma inmutable:
  `currency` (`USD` | `VES`), `original_amount_cents`, `exchange_rate_scaled`
  (nulo en USD, obligatorio y positivo en VES) y `usd_equivalent_cents`. La suma
  de `billing_payment_allocations.amount_usd_cents` debe ser **exactamente
  igual** a `billing_payments.usd_equivalent_cents`.

### 2. Bloqueo determinístico de filas en cargos y contador correlativo por plantel

- Dentro de la transacción única por petición de `ResolveTenant` (`ADR 0011`),
  toda operación que modifica saldos de cargos (`RecordDirectPaymentHandler`,
  `ApprovePaymentHandler`, `VoidPaymentHandler`, `VoidChargeHandler`) bloquea
  las filas involucradas de `billing_charges` con `SELECT ... FOR UPDATE`
  **ordenadas ascendentemente por `id`** para eliminar *deadlocks* y garantizar
  que nunca se aplique un sobrepago concurrente (`PAG-R04.3`, `PAG-R05.5`).
- En `ApprovePaymentHandler` y `RejectPaymentHandler`, la fila de
  `billing_payments` también se bloquea con `SELECT ... FOR UPDATE` y se valida
  que su estado sea `pending_verification`; si ya fue resuelta, se lanza
  `Conflict` (`409`).
- Cada plantel tiene una única fila en `billing_settings` (protegida por RLS,
  creada bajo demanda con `INSERT ... ON CONFLICT DO NOTHING`) que mantiene
  `next_receipt_number integer NOT NULL DEFAULT 1`. Al aprobar un pago, se
  bloquea la fila de `billing_settings` con `SELECT ... FOR UPDATE`, se asigna
  `receipt_number = next_receipt_number`, se incrementa `next_receipt_number` y
  se respalda con un índice `UNIQUE (institution_id, receipt_number)` en
  `billing_receipts`. El formato legible se deriva determinísticamente
  (`REC-000001`).

### 3. Almacenamiento privado y renderizado PDF propios de `Billing`

- `Billing` define sus propios puertos `BillingFileStorage` y
  `ReceiptPdfRenderer` (adaptados con `Storage::disk(config('tenancy.files_disk'))`
  y `barryvdh/laravel-dompdf`, siguiendo `ADR 0015`), sin acoplarse al módulo
  `Documents` (`A-06`).
- Los comprobantes subidos por representantes (`PAG-R05.2`, `PAG-NF02`) se
  validan en `ReceiptEvidenceValidator` inspeccionando los **magic bytes**
  reales de `PNG`, `JPEG`, `WEBP` o `PDF` (`<= 5 MB`), se guardan con UUID
  aleatorio bajo `institutions/{institution_id}/billing/evidence/{uuid}.{ext}` y
  solo se sirven mediante controlador autorizado con
  `Cache-Control: private, no-store` y `X-Content-Type-Options: nosniff`.
- Los recibos PDF inmutables se guardan bajo
  `institutions/{institution_id}/billing/receipts/{uuid}.pdf` junto con su
  `pdf_sha256` y `pdf_bytes`, incluyendo siempre la leyenda obligatoria
  *«Recibo interno de pago — no constituye factura fiscal»*.

### 4. Activación por tipo de plantel sin dependencias inversas y categoría `billing` en `Notifications`

- Un middleware dedicado `EnsureBillingEnabled` consulta
  `Tenancy\Application\InstitutionSettings\InstitutionSettingsQuery` y responde
  `404` en cualquier ruta de `Billing` cuando el tipo del plantel es `publica`
  (o aún no es `privada`/`subvencionada`).
- `Workspace\Domain\Capabilities` recibe `public bool $billingEnabled = false`
  calculado en `GateViewerCapabilities` desde `InstitutionSettingsQuery` (sin
  que `Workspace` importe nada de `Billing`), de modo que `MenuEntry::Billing`
  se muestra exactamente cuando `$capabilities->billingEnabled && ($capabilities->has('ver-pagos') || $capabilities->has('gestionar-pagos'))` (`NAV-R03.3`).
- Para el Portal del Representante (`PAG-R05`), `Billing` expone sus propias
  rutas bajo `/mis-representados/{student}/pagos` (verificando el vínculo
  familiar mediante `Students\Application\Guardians` / `RepresentedStudentsQuery`
  y el tipo de plantel mediante `EnsureBillingEnabled`), y la pantalla del
  portal muestra el enlace/acceso «Estado de cuenta y pagos» condicionado al
  flag `billingEnabled` compartido por el plantel — manteniendo a
  `GuardianPortal` libre de dependencias hacia `Billing` (`A-06`).
- Se añade `NotificationCategory::Billing = 'billing'` en `Notifications`
  (con migración reversible del `CHECK` en `notifications`) y el enfriamiento de
  `24 h` para recordatorios de cobranza (`PAG-R07.2`) se apoya en el `dedup_key`
  indexado (`billing_reminder:{studentId}:{YYYY-MM-DD}`) existente en
  `notifications` (`ADR 0017`).

## Alternativas consideradas

| Decisión | Alternativa descartada | Motivo del descarte |
|----------|------------------------|---------------------|
| Aritmética entera en céntimos (`bigint`) | Columnas `DECIMAL` operadas con `float` en PHP | Los `float` en PHP acumulan errores binarios (`0.1 + 0.2 != 0.3`) y violan `PAG-NF01`. |
| Contador correlativo en `billing_settings FOR UPDATE` | Secuencia PostgreSQL `CREATE SEQUENCE` compartida | Compartir una secuencia entre planteles filtra volumen de transacciones de otros tenants y deja saltos confusos; crear una secuencia por plantel vía DDL complica migraciones y RLS. |
| Puertos de PDF/archivos propios en `Billing` | Reutilizar `issued_documents` de `Documents` | `Documents` modela documentos oficiales escolares con QR público y verificación externa (`SPEC-012`); un recibo interno de pago es financiero, privado y no tiene verificación pública por QR. |
| Middleware `EnsureBillingEnabled` + flag `billingEnabled` en `Capabilities` | Que `Workspace` y `GuardianPortal` consulten `Billing` | Violaría `A-06` y las reglas de `LayersTest` (los módulos base no dependen de módulos superiores). |

## Consecuencias

- **Positivas:** cero pérdida de precisión monetaria; protección determinista
  contra sobrepagos y choques de correlativos incluso bajo PgBouncer en modo
  transacción; cero dependencias circulares en `LayersTest`; comprobantes y
  recibos completamente aislados por plantel bajo disco privado + RLS.
- **Compromisos aceptados:** el bloqueo de `billing_settings FOR UPDATE`
  serializa aprobaciones de pagos *del mismo plantel* durante pocos
  milisegundos mientras se asigna el correlativo (el renderizado PDF con DomPDF
  se realiza con el recibo preparado antes o dentro de la misma transacción;
  medido en `< 500 ms` p95 por `PAG-NF04`, sin afectar otros planteles).
