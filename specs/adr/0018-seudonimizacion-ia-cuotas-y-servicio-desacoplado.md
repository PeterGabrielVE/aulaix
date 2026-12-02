---
adr: 0018
título: Seudonimización efímera tipada en el borde de Ai, política de cuota en Tenancy con consumo RLS y microservicio ai-service intercambiable
estado: aceptada
fecha: 2026-12-02
spec: 021-ia-asistentes
---

# ADR 0018 — Seudonimización efímera tipada en el borde de `Ai`, política de cuota en `Tenancy` con consumo RLS y microservicio `ai-service` intercambiable

## Contexto

[SPEC-021](../021-ia-asistentes/requirements.md) evoluciona el módulo `Ai` y el
microservicio `docker/ai-service` (esbozados en `SPEC-000`) para entregar
seudonimización de menores (`F2-09`), control de cuotas por plantel (`F2-10`),
asistentes docentes y de comunicaciones (`F2-11` – `F2-13`) y resumen
pedagógico de riesgo por sección (`F2-14`).

Tres decisiones arquitectónicas tienen alternativas reales con impacto
permanente sobre privacidad, aislamiento multi-tenant y mantenibilidad:

1. **Cómo garantizar técnicamente que nunca salga PII de menores hacia el
   proveedor LLM (`F2-09`, `EST-NF02`)** en lugar de depender de que cada caso
   de uso «recuerde» limpiar cadenas.
2. **Dónde almacenar la habilitación/cuota mensual de IA de cada plantel y su
   consumo (`F2-10`)** respetando `ADR 0010` (`Platform` solo realiza lecturas
   acotadas en `SET TRANSACTION READ ONLY` sobre tablas RLS del plantel) y
   `S-01` (toda tabla con datos del plantel lleva RLS).
3. **Cómo integrar el proveedor LLM (Google Gemini)** sin acoplar el monolito
   Laravel a un SDK externo ni romper la degradación elegante y las pruebas
   determinísticas.

## Decisión

### 1. Seudonimización efímera impuesta por el sistema de tipos (`PseudonymizedPrompt`)

- `AulaX\Ai\Domain\Pseudonymizer` (PHP puro, `A-02`) recibe las entidades
  conocidas del contexto (nombres/apellidos, cédulas, cédulas escolares,
  correos, teléfonos, direcciones de estudiantes y representantes — **jamás**
  datos médicos) y construye un `PseudonymMap` exclusivamente en memoria con
  duración de una petición.
- `Pseudonymizer::seal()` aplica dos pasadas antes de producir un
  `PseudonymizedPrompt` (value object con constructor privado/interno):
  1. Sustitución insensible a mayúsculas/tildes de toda cadena personal del
     mapa por tokens neutros (`[ESTUDIANTE_1]`, `[REPRESENTANTE_1]`, `[ID_1]`).
  2. Sanitización por patrones sobre texto libre del usuario: cédulas
     venezolanas (`[VE]-?\d{6,9}`), cédulas escolares de 11 dígitos, correos
     electrónicos y teléfonos venezolanos (`[DATO_PROTEGIDO]`).
- El puerto `AiPromptGateway::generate(PseudonymizedPrompt $prompt)` **no
  acepta cadenas crudas**: ningún caso de uso ni adaptador puede invocar al
  microservicio de IA sin pasar por `Pseudonymizer::seal()`.
- Tras recibir el borrador, `Pseudonymizer::restore()` restituye únicamente los
  marcadores de nombres del mapa en memoria y descarta el mapa al finalizar la
  petición; nunca se persiste ni se escribe en logs (`AIA-NF03`).

### 2. Política de IA en `institutions` (`Tenancy`) + registro de consumo en `ai_usage_logs` (RLS)

- `institutions` incorpora dos columnas con restricciones de integridad:
  - `ai_enabled boolean NOT NULL DEFAULT true`
  - `ai_monthly_quota integer NOT NULL DEFAULT 500` con
    `CHECK (ai_monthly_quota >= 0 AND ai_monthly_quota <= 100000)`.
- **Gobierno desde `Platform` (coherente con `ADR 0010`):**
  `Tenancy\Application\Administration\SetInstitutionAiPolicyHandler` actualiza
  estas columnas bajo `InstitutionStatusLock::exclusive()` (igual que
  `SetInstitutionStatusHandler`), invocado únicamente por
  `Platform\Application\Institutions\SetInstitutionAiPolicyHandler` tras exigir
  SuperAdmin con TOTP reciente (`PlatformAccess::superAdminWithRecentTotp`) y
  registrando el cambio en `platform_audit_logs`. De este modo `Platform` sigue
  sin activar ni escribir en ninguna tabla RLS del plantel.
- **Consumo en `ai_usage_logs` (RLS, `S-01`):**
  Cada ejecución del asistente registra una fila en `ai_usage_logs`
  (`belongsToInstitution()` + `RowLevelSecurity::enable('ai_usage_logs')`) con
  `account_id`, `feature`, `period_month` (`YYYY-MM`), `status` (`completed`,
  `failed`, `blocked`), `provider`, `model`, `input_tokens`, `output_tokens`,
  `latency_ms` y `created_at` — **sin columnas de prompt, respuesta ni PII**.
  El índice `(institution_id, period_month, status)` permite verificar la cuota
  mensual (contando solo `status = 'completed'`) en `< 5 ms`.
- **Lectura agregada desde `Platform` (`ADR 0010` V2):**
  `Ai\Application\Usage\InstitutionAiUsageQuery` (protegido con
  `PlatformReadScope::assertActive`) expone únicamente totales mensuales hacia
  `Platform\Infrastructure` a través de `TenantScopedReader`.

### 3. Contrato HTTP interno hacia `docker/ai-service` con proveedor intercambiable

- `docker/ai-service` (FastAPI) expone `POST /v1/generate` (además del actual
  `GET /health`) protegido opcionalmente por secreto compartido
  (`AI_SERVICE_SHARED_SECRET` en cabecera `X-Internal-Secret` con comparación en
  tiempo constante).
- Dentro de `ai-service`, una interfaz `LLMProvider` encapsula el proveedor
  concreto: `GeminiProvider` llama a la API de Google Gemini usando
  `GEMINI_API_KEY` y `GEMINI_MODEL` (por defecto `gemini-2.5-flash`) únicamente
  desde variables de entorno (`S-07`). Si falta la clave o falla el proveedor,
  devuelve `503` estructurado.
- En Laravel, `HttpAIServiceClient` implementa `AIServiceClient` (preservando
  `health()`) y `AiPromptGateway`, traduciendo cualquier error de transporte,
  timeout o respuesta malformada a `AiServiceUnavailable` sin descontar cuota ni
  propagar errores `500`.

## Alternativas descartadas

| Tema | Alternativa descartada | Motivo |
|------|------------------------|--------|
| Seudonimización | Llamar a un helper suelto `sanitize($text)` en cada controlador | Fácil de olvidar en futuros casos de uso; envolver el envío en el tipo `PseudonymizedPrompt` impone el control en tiempo de compilación/análisis. |
| Seudonimización | Delegar la seudonimización dentro de `docker/ai-service` | La PII saldría del monolito por la red interna y los logs HTTP/reverse proxy podrían capturarla; debe quedar seudonimizada antes de salir de `src/Ai/Domain`. |
| Política de cuota | Guardar `ai_enabled`/`ai_monthly_quota` en una tabla RLS por plantel | Obligaría a `Platform` a abrir transacciones de escritura en tablas RLS de un plantel, violando `ADR 0010` (`TenantScopedReader` es estrictamente `SET TRANSACTION READ ONLY`). |
| Proveedor LLM | Invocar el SDK de Gemini directamente desde PHP en el monolito | Rompe el desacoplamiento decidido en `SPEC-000` (`docker/ai-service`), mezcla dependencias de proveedores IA en Laravel y complica evolucionar a embeddings/analítica en Python en Fase 3. |

## Consecuencias

- **Positivas:** garantía estructural de cero PII hacia proveedores externos,
  compatibilidad total con `ADR 0010` y `ADR 0011`, degradación elegante sin
  impacto en el núcleo escolar, y pruebas 100 % determinísticas sin red ni
  claves externas en CI.
- **Costes asumidos:** una tabla RLS nueva (`ai_usage_logs`), dos columnas en
  `institutions` y un endpoint JSON `POST /v1/generate` en `docker/ai-service`.
