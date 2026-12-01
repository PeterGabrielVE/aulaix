---
adr: 0017
título: Disparadores por puntos de extensión, bandeja en bloque con enfriamiento indexado y correo asíncrono multi-tenant
estado: aceptada
fecha: 2026-11-30
spec: 019-notificaciones
---

# ADR 0017 — Disparadores por puntos de extensión, bandeja en bloque con enfriamiento indexado y correo asíncrono multi-tenant

## Contexto

[SPEC-019](../019-notificaciones/requirements.md) crea el módulo
`Notifications` para notificaciones internas en bandeja, correo electrónico
asíncrono con preferencias, citaciones a representantes (`F2-06`) y
comunicados masivos del plantel (`F2-05`). Tres fuerzas arquitectónicas
tienen alternativas reales con impacto duradero:

1. Cómo conectar los disparadores automáticos desde `AcademicCalendar`,
   `Attendance` y `Documents` sin romper la dirección de dependencias
   (`A-06`).
2. Cómo implementar el período de enfriamiento de 7 días para alertas de
   inasistencia `< 75 %` (`NOT-R03.3`) y el envío masivo a 200+ destinatarios
   sin consultas N+1 (`NOT-NF02`).
3. Cómo despachar correos en segundo plano respetando el aislamiento
   multi-tenant por transacción (`RLT-R03.2`), el bloqueo de planteles
   inactivos (`RSP-R08.5`) y la extensibilidad futura a WhatsApp (`F6-06`).

## Decisión

### 1. Puntos de extensión tipados en los módulos emisores (ADR 0012)

Siguiendo el mismo mecanismo ya establecido en `Enrollment` y `Evaluation`,
cada módulo emisor define una interfaz mínima de extensión en su propia capa
`Application\Port\` con un contenedor de colección cuya implementación por
defecto está vacía:

- `AcademicCalendar\Application\Port\TermTransitionHook` (invocado en
  `CloseTermHandler` y `ReopenTermHandler`);
- `Attendance\Application\Port\AttendanceRecordedHook` (invocado en
  `RecordAttendanceSessionHandler`);
- `Documents\Application\Port\ReportCardIssuedHook` (invocado en
  `IssueTermReportHandler`, `IssueFinalReportHandler` e
  `IssueSectionBatchHandler`).

Únicamente `NotificationsServiceProvider` etiqueta sus hooks sobre esos
puntos de extensión. `LayersTest.php` blindará que ningún módulo base importe
`Notifications` y que solo `NotificationsServiceProvider` use
`Notifications\Application\Hooks`.

### 2. Una tabla `notifications` con inserción en bloque y `dedup_key` indexada

Las notificaciones internas de cualquier origen (automáticas, citaciones o
comunicados) viven en `notifications` (con RLS) con:

- `(institution_id, recipient_account_id, read_at, created_at)` para que el
  contador de no leídas de la barra superior y la bandeja paginada se
  resuelvan en `< 10 ms` (`NOT-NF02`);
- `(institution_id, source_type, source_id, read_at)` para calcular el
  conteo de lecturas de cada comunicado en una sola consulta agregada;
- `(institution_id, dedup_key, created_at)` para verificar el enfriamiento
  de 7 días (`attendance_risk:{schoolYearId}:{term}:{studentId}`) en una
  consulta puntual sin tablas auxiliares adicionales;
- inserción masiva (`DB::table('notifications')->insert($rows)`) para
  comunicados a 200+ destinatarios en una sola sentencia SQL (`NOT-NF02`).

### 3. Puerto `NotificationMailDispatcher` sobre `InstitutionJob` + `RunInInstitution` + `afterCommit()`

El dominio y la aplicación de `Notifications` nunca llaman directamente a
`Mail::send()` ni `Queue::push()`. Hablan con el puerto de salida
`NotificationDeliveryChannel` (con implementación `QueuedEmailChannel` en
`Infrastructure`), preparado para admitir futuros canales (p. ej.
`WhatsAppChannel` en `F6-06`) sin tocar los casos de uso.

Cada correo se despacha como `DeliverNotificationEmailJob` implementando
`AulaX\Tenancy\Application\InstitutionJob` con:

- `->afterCommit()` (garantizando `RLT-R03.2`: ningún correo sale si la
  transacción hace rollback);
- middleware `RunInInstitution` (SPEC-015 / SPEC-017: fija el plantel solo
  para la transacción del trabajo y lo descarta sin reintentar ni enviar si
  el plantel pasó a `inactive`, `RSP-R08.5`);
- `$tries = 3` y `$backoff = [30, 120, 300]` para fallos transitorios;
- registro de fallos definitivos solo con `institution_id`, `category` y
  `recipient_account_id` (nunca direcciones de correo ni cuerpos, `S-07`).

## Alternativas descartadas

| Tema | Alternativa descartada | Motivo |
|------|------------------------|--------|
| Disparadores | Eventos globales de Laravel (`Event::listen`) sin contratos | Oculta el acoplamiento entre módulos, dificulta el testing unitario sin framework (`Q-01`) y elude la comprobación de dependencias de `LayersTest`. |
| Enfriamiento 7 días | Tabla separada `attendance_risk_alerts` | Duplica el almacenamiento de algo que ya consta en `notifications` con su timestamp exacto; el índice compuesto `(institution_id, dedup_key, created_at)` resuelve la consulta en milisegundos con menos superficie RLS. |
| Despacho de correos | Enviar correo síncrono dentro de la petición HTTP | Bloquea el pase de lista o el envío de un comunicado a 200 personas por latencia SMTP y rompe `NOT-NF02`. |
| Despacho de correos | Usar la tabla estándar `notifications` polimórfica de Laravel | Rompe `A-02`/`A-04` (acopla el dominio a `Illuminate\Notifications`), carece de `belongsToInstitution()` + RLS (`S-01`) y de soporte para `source_type`/`dedup_key` explícitos. |

## Consecuencias

- **Positivas:** cero dependencias circulares, trazabilidad total de
  lecturas, cero N+1 en comunicados masivos, aislamiento multi-tenant
  verificable en cola y camino directo para sumar WhatsApp en `F6-06`.
- **Costes asumidos:** se añaden 3 interfaces de extensión muy pequeñas (1
  método cada una) en `AcademicCalendar`, `Attendance` y `Documents`, con
  valores por defecto vacíos para mantener compatibilidad total con los
  tests existentes.
