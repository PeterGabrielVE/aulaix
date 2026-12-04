---
spec: 021-ia-asistentes
estado: implementada
fecha: 2026-12-02
aprobada: 2026-12-02
requisitos: requirements.md
adr: ../adr/0018-seudonimizacion-ia-cuotas-y-servicio-desacoplado.md
---

# Diseño — Plataforma de IA, seudonimización, cuotas y asistentes docentes

## Resumen

Evoluciona el módulo `Ai` (`src/Ai/`) y el microservicio desacoplado
`docker/ai-service` para incorporar seudonimización efímera obligatoria
(`Pseudonymizer` + `PseudonymizedPrompt`), control de habilitación y cuota
mensual por plantel (política en `Tenancy` + registro de consumo sin PII bajo
RLS en `ai_usage_logs`), gobierno desde `Platform` con TOTP reciente, y cuatro
asistentes *human-in-the-loop* (informes/observaciones de Inicial y Primaria,
planes de evaluación de Media General con suma exacta `100 %`, comunicados y
citaciones, y resumen pedagógico de riesgo por sección). Sigue [ADR 0018](../adr/0018-seudonimizacion-ia-cuotas-y-servicio-desacoplado.md).

## Módulo y capas

```
src/Ai/
├── Domain/
│   ├── AiDisabledForInstitution.php          (DomainException -> 422)
│   ├── AiFeature.php                         (enum: descriptive_report, evaluation_plan, announcement_draft, summons_draft, section_risk_summary)
│   ├── AiPolicy.php                          (VO: enabled, monthlyQuota, periodMonth)
│   ├── AiQuotaExceeded.php                   (DomainException -> 422)
│   ├── AiScopePolicy.php                     (reglas de alcance por rol/sección/grado/materia/permiso)
│   ├── AiServiceUnavailable.php              (DomainException -> 503)
│   ├── AiUsageEntry.php                      (VO inmutable de consumo sin PII)
│   ├── AiUsageStatus.php                     (enum: completed, failed, blocked)
│   ├── EvaluationPlanSuggestion.php          (VO que valida suma exacta = 100,00 % en 2..8 actividades)
│   ├── PseudonymMap.php                      (mapa efímero en memoria; nunca serializado ni persistido)
│   ├── PseudonymizedPrompt.php               (VO sellado; única entrada aceptada por AiPromptGateway)
│   └── Pseudonymizer.php                     (servicio de dominio puro: seal + restore)
├── Application/
│   ├── AIServiceClient.php                   (contrato health() existente, preservado)
│   ├── Port/
│   │   ├── AiAccess.php                      (permisos + roles + secciones guiadas/materias/grados coordinados)
│   │   ├── AiAcademicContextPort.php         (lee contexto sin salud de Students/Enrollment/Evaluation/Attendance/Structure/Calendar)
│   │   ├── AiPolicyPort.php                  (lee ai_enabled y ai_monthly_quota del plantel abierto vía Tenancy)
│   │   ├── AiPromptGateway.php               (generate(PseudonymizedPrompt): AiGenerationResult)
│   │   └── AiUsageRepository.php             (record, countCompletedInMonth, summaryForMonth)
│   ├── DTO/
│   │   ├── AiGenerationResult.php
│   │   ├── AiUsageSummaryView.php
│   │   ├── AiWorkspaceView.php
│   │   ├── AnnouncementDraftView.php
│   │   ├── DescriptiveReportDraftView.php
│   │   ├── EvaluationPlanDraftView.php
│   │   ├── SectionRiskSummaryView.php
│   │   └── SummonsDraftView.php
│   ├── Workspace/
│   │   └── ShowAiWorkspaceQuery.php          (datos de pantalla /asistente-ia según permisos y alcance)
│   ├── Assistants/
│   │   ├── AiExecutionGuard.php              (orquesta política, cuota, seudonimización, llamada y registro de consumo)
│   │   ├── DraftDescriptiveReportCommand.php / DraftDescriptiveReportHandler.php
│   │   ├── SuggestEvaluationPlanCommand.php / SuggestEvaluationPlanHandler.php
│   │   ├── DraftAnnouncementCommand.php / DraftAnnouncementHandler.php
│   │   ├── DraftSummonsCommand.php / DraftSummonsHandler.php
│   │   └── SummarizeSectionRiskCommand.php / SummarizeSectionRiskHandler.php
│   └── Usage/
│       └── InstitutionAiUsageQuery.php       (agregado mensual protegido con PlatformReadScope para Platform)
└── Infrastructure/
    ├── AiServiceProvider.php
    ├── GateAiAccess.php
    ├── HttpAIServiceClient.php               (implementa AIServiceClient + AiPromptGateway)
    ├── SchoolAiAcademicContextAdapter.php    (compone queries públicas Application de módulos dueños, A-06)
    ├── TenancyAiPolicyAdapter.php            (lee Tenancy\Application\AiPolicy\InstitutionAiPolicyQuery)
    └── Persistence/
        └── EloquentAiUsageRepository.php     (tabla RLS ai_usage_logs)
```

Extensiones mínimas en módulos existentes (solo en `Application`, respetando `A-06` y dirección unidireccional):
- **`IdentityAccess`:** permiso `usar-asistente-ia` en `Permission` y `BaseRole` (`Administrador`, `Director`, `Coordinador`, `Docente`); migración para planteles existentes.
- **`Tenancy`:** columnas `ai_enabled` / `ai_monthly_quota` en `institutions`; `InstitutionAiPolicyQuery` (para `Ai`) y `SetInstitutionAiPolicyHandler` (solo para `Platform`, blindado en `LayersTest`).
- **`Platform`:** `SetInstitutionAiPolicyHandler` (SuperAdmin + TOTP reciente + auditoría en `platform_audit_logs`) y enriquecimiento de `ShowInstitutionUsageQuery` con la política y consumo mensual de IA.
- **`Workspace`:** `MenuEntry::AiAssistant` (`ai_assistant`, grupo `Academic`, `usar-asistente-ia`) y registro en `MenuCatalog`.
- **`Students`:** `StudentAiBasicFactsQuery` (solo `id`, `givenNames`, `familyNames`, `identification` y nombres de representantes — **jamás** datos médicos, `EST-NF02`).
- **`Evaluation`:** `SectionEvaluationStatsQuery` (métricas agregadas anónimas por sección/lapso/año, sin nombres ni IDs de estudiantes).
- **`Attendance`:** `sectionRiskStats(int $schoolYearId, int $sectionId, ?int $term)` en `StudentAttendancePortalQuery` (conteos agregados sin nombres ni IDs).

## Modelo de dominio

| Elemento | Tipo | Invariantes / responsabilidad |
|----------|------|-------------------------------|
| `Pseudonymizer` | Servicio de dominio | Sustituye nombres, cédulas, cédulas escolares, teléfonos, correos y direcciones conocidas + patrones regex en texto libre por marcadores efímeros; restaura solo nombres conocidos en memoria (`AIA-R01.1`, `R01.2`, `R01.4`). |
| `PseudonymizedPrompt` | Value Object | Único tipo aceptado por `AiPromptGateway`. Encapsula `feature`, `systemInstruction`, `userPrompt` y `maxOutputChars` ya sellados por `Pseudonymizer`. |
| `PseudonymMap` | Value Object | Mapa efímero de sustituciones de una petición; no implementa `JsonSerializable` ni serialización a BD. |
| `AiPolicy` | Value Object | `enabled`, `monthlyQuota` (`0..100000`), `periodMonth` (`YYYY-MM`); valida disponibilidad y cuota (`assertCanConsume(int $used)`). |
| `AiScopePolicy` | Servicio de dominio | Reglas puras de autorización por rol/permiso: `usar-asistente-ia` obligatorio; alcance de estudiante/sección/materia para Docente y Coordinador; `enviar-comunicados` para comunicados; `crear-citaciones` para citaciones (`AIA-R05`, `R07`). |
| `EvaluationPlanSuggestion` | Value Object | Valida `2..8` actividades, nombres no vacíos y pesos en centésimas cuya suma es **exactamente `10 000` (`100,00 %`)**, normalizando redondeos si el LLM devuelve porcentajes aproximados o rechazando si la estructura es inválida (`AIA-R04.2`). |
| `AiFeature` | Enum | `descriptive_report`, `evaluation_plan`, `announcement_draft`, `summons_draft`, `section_risk_summary`. |
| `AiUsageEntry` | Value Object | Registro inmutable sin PII (`accountId`, `feature`, `periodMonth`, `status`, `provider`, `model`, `inputTokens`, `outputTokens`, `latencyMs`, `createdAt`). |

## Casos de uso (Application)

| Caso de uso | Entrada | Salida | Criterios |
|-------------|---------|--------|-----------|
| `ShowAiWorkspaceQuery` | `accountId` | `AiWorkspaceView` | AIA-R02.4, R07.1, R07.2, R07.4 |
| `DraftDescriptiveReportHandler` | `DraftDescriptiveReportCommand` | `DescriptiveReportDraftView` | AIA-R01.1–R01.4, R02.2–R02.3, R03.1–R03.3, R07.3, R08.1 |
| `SuggestEvaluationPlanHandler` | `SuggestEvaluationPlanCommand` | `EvaluationPlanDraftView` | AIA-R01.2, R02.2–R02.3, R04.1–R04.2, R07.3, R08.1 |
| `DraftAnnouncementHandler` | `DraftAnnouncementCommand` | `AnnouncementDraftView` | AIA-R01.2, R02.2–R02.3, R05.1, R07.2, R08.1 |
| `DraftSummonsHandler` | `DraftSummonsCommand` | `SummonsDraftView` | AIA-R01.2, R02.2–R02.3, R05.2, R07.2, R08.1 |
| `SummarizeSectionRiskHandler` | `SummarizeSectionRiskCommand` | `SectionRiskSummaryView` | AIA-R01.1, R01.3, R02.2–R02.3, R06.1–R06.2, R07.3, R08.1 |
| `InstitutionAiUsageQuery` | `periodMonth` (bajo `PlatformReadScope`) | `AiUsageSummaryView` | AIA-R02.4, R02.5 |
| `Platform\...\SetInstitutionAiPolicyHandler` | `institutionId`, `enabled`, `monthlyQuota` | `void` | AIA-R02.1, R02.5 |

## Puertos y adaptadores

| Puerto (interfaz) | Capa | Adaptador | Notas |
|-------------------|------|-----------|-------|
| `AIServiceClient` | `Ai\Application` | `HttpAIServiceClient` | Preserva `health()` (SPEC-000). |
| `AiPromptGateway` | `Ai\Application\Port` | `HttpAIServiceClient` | Llama a `POST /v1/generate` en `docker/ai-service` con `PseudonymizedPrompt`. |
| `AiUsageRepository` | `Ai\Application\Port` | `EloquentAiUsageRepository` | Persiste y agrega sobre `ai_usage_logs` (RLS). |
| `AiPolicyPort` | `Ai\Application\Port` | `TenancyAiPolicyAdapter` | Lee `Tenancy\Application\AiPolicy\InstitutionAiPolicyQuery`. |
| `AiAccess` | `Ai\Application\Port` | `GateAiAccess` | Lee permisos/roles + alcance en `AcademicStructure\Application`. |
| `AiAcademicContextPort` | `Ai\Application\Port` | `SchoolAiAcademicContextAdapter` | Compone `Students`, `Enrollment`, `AcademicCalendar`, `AcademicStructure`, `Evaluation` y `Attendance` (`A-06`, cero datos médicos). |

## Adaptadores de entrada (`app/`)

- **Rutas de plantel** (`routes/web.php`, grupo `tenant` + `auth`, `active`, `verified` + `permission:usar-asistente-ia`):
  - `GET /asistente-ia` → `AiAssistantController::index` (`ai.index`)
  - Con `throttle:ai-generate` (`10/min` por plantel + cuenta, `AIA-NF01`):
    - `POST /asistente-ia/informe-descriptivo` → `AiAssistantController::descriptiveReport` (`ai.descriptive-report`)
    - `POST /asistente-ia/plan-evaluacion` → `AiAssistantController::evaluationPlan` (`ai.evaluation-plan`)
    - `POST /asistente-ia/comunicado` → `AiAssistantController::announcementDraft` (`ai.announcement-draft`)
    - `POST /asistente-ia/citacion` → `AiAssistantController::summonsDraft` (`ai.summons-draft`)
    - `POST /asistente-ia/resumen-seccion` → `AiAssistantController::sectionRiskSummary` (`ai.section-risk-summary`)
- **Ruta de plataforma** (`routes/web.php`, grupo `admin.APP_DOMAIN` + `platform`, `platform.super`, `platform.recent-totp`):
  - `PUT /planteles/{institution}/ia` → `Platform\InstitutionController::aiPolicy` (`platform.institutions.ai`)
- `AiAssistantController` se registra en `MIGRATED_CONTROLLERS` en `tests/Architecture/LayersTest.php`.
- **Microservicio `docker/ai-service` (FastAPI):**
  - `GET /health` (existente)
  - `POST /v1/generate` (recibe `{feature, system_instruction, prompt, max_output_chars, response_format}`, valida `X-Internal-Secret` si `AI_SERVICE_SHARED_SECRET` está definido, delega en `LLMProvider` -> `GeminiProvider` con `GEMINI_API_KEY` y devuelve `{text, provider, model, input_tokens, output_tokens}`).

## Datos

1. **Migración `2026_12_02_000001_add_ai_permission_to_existing_institutions.php`:**
   - Crea `usar-asistente-ia` y lo asigna a `Administrador`, `Director`, `Coordinador` y `Docente` en todos los planteles existentes (reversible en `down()`).
2. **Migración `2026_12_02_000002_add_ai_policy_to_institutions_and_create_ai_usage_logs_table.php`:**
   - Añade a `institutions`:
     - `ai_enabled boolean NOT NULL DEFAULT true`
     - `ai_monthly_quota integer NOT NULL DEFAULT 500`
     - `CHECK (ai_monthly_quota >= 0 AND ai_monthly_quota <= 100000)`
   - Crea tabla tenant-scoped `ai_usage_logs`:
     - `id`, `belongsToInstitution(index: false)` (`S-01`)
     - `account_id` (`foreignId('users')->restrictOnDelete()`)
     - `feature` (`string(40)`, `CHECK` contra los 5 valores de `AiFeature`)
     - `period_month` (`char(7)`, `CHECK (period_month ~ '^[0-9]{4}-[0-9]{2}$')`)
     - `status` (`string(16)`, `CHECK (status IN ('completed', 'failed', 'blocked'))`)
     - `provider` (`string(40)`)
     - `model` (`string(80)->nullable()`)
     - `input_tokens` (`unsignedInteger->default(0)`)
     - `output_tokens` (`unsignedInteger->default(0)`)
     - `latency_ms` (`unsignedInteger->default(0)`)
     - `created_at` (`timestamp`)
     - Índices:
       - `(institution_id, period_month, status)` — verificación de cuota mensual `< 5 ms`
       - `(institution_id, period_month, feature)` — resumen por funcionalidad
       - `(institution_id, created_at)` — orden cronológico
     - `RowLevelSecurity::enable('ai_usage_logs')` (`S-01`).

## Patrones aplicados

| Patrón | Fuerza que resuelve (C-05) |
|--------|----------------------------|
| Value Object sellado (`PseudonymizedPrompt`) | Impone por tipos que ningún prompt llegue a `AiPromptGateway` sin seudonimización previa (`F2-09`). |
| Service de dominio puro (`Pseudonymizer`, `AiScopePolicy`) | Mantiene reglas críticas de privacidad y autorización testables sin Laravel (`A-02`, `Q-01`). |
| Guard / Template de ejecución (`AiExecutionGuard`) | Centraliza en un solo lugar la verificación de habilitación, cuota mensual, seudonimización, manejo de fallos y registro de consumo sin duplicación. |
| Adapter + Strategy (`LLMProvider` en `ai-service`, `AiPromptGateway` en Laravel) | Evita vendor lock-in con Gemini y permite pruebas 100 % determinísticas sin red (`AIA-NF02`). |
| CQRS ligero (`SectionEvaluationStatsQuery`, `EloquentAiUsageRepository`) | Agrega métricas anónimas en consultas SQL directas sin hidratar agregados ni exponer identidades (`A-08`). |

## Modelo de amenazas (STRIDE)

| Amenaza | Vector | Mitigación | Verificado por |
|---------|--------|------------|----------------|
| **S**poofing | Invocación directa a `docker/ai-service` desde red interna sin autorización | `ai-service` no expone puerto público en producción y exige `X-Internal-Secret` en tiempo constante cuando `AI_SERVICE_SHARED_SECRET` está configurado; rutas Laravel exigen sesión verificada y membresía activa. | `HttpAIServiceClientTest`, `AiSecurityTest` |
| **T**ampering | Prompt injection en texto del docente o salida manipulada del LLM que intenta modificar notas o producir ponderaciones ≠ 100 % | *Human-in-the-loop* estricto (ningún handler de `Ai` escribe en `Evaluation`/`Notifications`), `EvaluationPlanSuggestion` valida invariante de suma exacta `100 %` y límites de longitud (`5000`/`2000`/`500`), y la UI renderiza texto plano sin `v-html`. | `EvaluationPlanSuggestionTest`, `AiAssistantsUseCasesTest` |
| **R**epudiation | Consumo no rastreado o cambios de cuota/habilitación sin registro | Toda ejecución registra `account_id`, `feature`, `status` y `created_at` en `ai_usage_logs`; cambios de política desde `Platform` exigen TOTP reciente y quedan en `platform_audit_logs`. | `AiAssistantsUseCasesTest`, `PlatformAiPolicyTest` |
| **I**nformation disclosure | Fuga de nombres, cédulas, teléfonos, correos o datos médicos de menores hacia el LLM, logs o `ai_usage_logs`; lectura cruzada de estudiantes/secciones fuera de alcance o de otro plantel | `Pseudonymizer` + `PseudonymizedPrompt` obligatorio; `StudentAiBasicFactsQuery` nunca lee columnas de salud; `SectionEvaluationStatsQuery` y `sectionRiskStats` devuelven solo totales anónimos; `AiScopePolicy` valida alcance; `ai_usage_logs` tiene RLS (`S-01`) y cero columnas de texto/PII. | `PseudonymizerTest`, `AiSecurityTest`, `AiIsolationTest` |
| **D**enial of service | Abuso de llamadas costosas al LLM, agotamiento de cuota o caída/latencia del microservicio | Rate limit `10/min` por plantel + cuenta (`throttle:ai-generate`), cuota mensual por plantel, timeout estricto HTTP y degradación elegante (`AiServiceUnavailable` sin `500` ni cobro de cuota). | `AiSecurityTest`, `HttpAIServiceClientTest` |
| **E**levation of privilege | Representante/Estudiante usando IA, Docente accediendo a secciones ajenas o personal del plantel modificando su propia cuota | Permiso `usar-asistente-ia` en ruta y caso de uso (`S-04`), `AiScopePolicy` por sección/grado/materia, `SetInstitutionAiPolicyHandler` restringido por `LayersTest` solo a `Platform` + SuperAdmin + TOTP reciente. | `AiSecurityTest`, `PlatformAiPolicyTest`, `LayersTest` |

## Errores

| Excepción de dominio | HTTP | Mensaje al usuario |
|----------------------|------|--------------------|
| `AiDisabledForInstitution` | 422 | «El asistente de IA no está habilitado para este plantel.» |
| `AiQuotaExceeded` | 422 | «El plantel alcanzó su cuota mensual del asistente de IA. Consulta con la dirección o soporte.» |
| `AiServiceUnavailable` | 503 | «El asistente de IA no está disponible en este momento. Puedes continuar trabajando con normalidad e intentarlo más tarde.» |
| `AuthorizationDenied` | 403 | «No tienes permiso para realizar esta acción.» |
| `NotFound` | 404 | «El recurso solicitado no existe.» |

## Estrategia de pruebas

- **Dominio (unit, sin Laravel):** `PseudonymizerTest` (nombres compuestos, tildes, cédulas `V`/`E`, cédulas escolares de 11 dígitos, correos, teléfonos, restauración en memoria), `AiPolicyAndScopeTest` (habilitación, cuota, alcance por rol/sección/grado/materia) y `EvaluationPlanSuggestionTest` (suma exacta `100 %`, 2–8 actividades, rechazo de inválidos).
- **Aplicación (unit, en memoria):** `AiAssistantsUseCasesTest` (los 5 asistentes, verificación de que `FakeAiPromptGateway` jamás recibe PII ni datos médicos, descuento de cuota solo en `completed`, degradación ante `AiServiceUnavailable` sin descontar cuota, y resumen mensual).
- **Infraestructura (integración, PostgreSQL real):** `AiInfrastructureTest` (`EloquentAiUsageRepository`, `SchoolAiAcademicContextAdapter`, `SectionEvaluationStatsQuery`, `HttpAIServiceClient` con `Http::fake()`, y migración del permiso `usar-asistente-ia`).
- **Feature (HTTP + Seguridad + Plataforma):** `AiAssistantHttpTest` (flujo completo de los 5 asistentes y pantalla `/asistente-ia`), `AiSecurityTest` (permisos, Representante/Estudiante `403`, Docente/Coordinador fuera de alcance `403`/`404`, cero fuga de PII/salud, rate limit `10/min` `429`, cuota agotada `422`, fallo del servicio `503` sin descontar cuota, plantel inactivo `404`), y `PlatformAiPolicyTest` (SuperAdmin + TOTP reciente actualiza `ai_enabled`/`ai_monthly_quota` y audita).
- **Aislamiento RLS (`--group=rls`, PostgreSQL + PgBouncer):** `tests/Isolation/AiIsolationTest.php` (dos planteles con cuotas y consumos independientes).
- **Navegador (`axe-core`, 1280 px y 360 px):** `tests/Browser/AiAssistantTest.php` (`AIA-NF04`).
- **Arquitectura (`LayersTest` y `SpecsTest`):** los módulos fuente no dependen de `Ai`; solo `Platform` llama a `SetInstitutionAiPolicyHandler`; `InstitutionAiUsageQuery` solo se usa desde `Platform\Infrastructure`; `AiAssistantController` en `MIGRATED_CONTROLLERS`; 29/29 trazas en `SpecsTest`.

## Decisiones y alternativas

Ver [ADR 0018](../adr/0018-seudonimizacion-ia-cuotas-y-servicio-desacoplado.md).

## Riesgos y plan de rollback

- **Riesgo 1 — Fuga accidental de PII escrita por el docente:** mitigado por la doble capa de `Pseudonymizer` (entidades conocidas + regex de cédulas/correos/teléfonos) y tests adversariales en `PseudonymizerTest`.
- **Riesgo 2 — Indisponibilidad o latencia de Gemini / `ai-service`:** mitigado por timeouts acotados, captura de excepciones hacia `AiServiceUnavailable` (`503` controlado), cero escritura automática y cero impacto en Evaluación/Asistencia/Comunicaciones.
- **Rollback:** las dos migraciones implementan `down()` completo (eliminan `ai_usage_logs`, columnas de `institutions` y permiso `usar-asistente-ia`), y se puede apagar la funcionalidad inmediatamente por plantel poniendo `ai_enabled = false` desde `Platform` sin redesplegar.
