---
spec: 021-ia-asistentes
estado: implementando
fecha: 2026-12-02
aprobada: 2026-12-02
diseño: design.md
adr: ../adr/0018-seudonimizacion-ia-cuotas-y-servicio-desacoplado.md
---

# Tareas — Plataforma de IA, seudonimización, cuotas y asistentes docentes

Reglas:

- Una tarea = un cambio pequeño, revisable y que deja la suite en verde.
- Cada tarea cita los criterios que cubre y el test que la verifica.
- Orden de dentro hacia fuera: dominio → aplicación → migraciones/consultas/adaptadores → HTTP/UI/aislamiento/cierre.
- TDD (Q-02): primero el test en rojo.
- Marca `[x]` al terminar y añade el test a la matriz de `requirements.md`.

---

## PR A — Dominio puro, casos de uso, migraciones, adaptadores y microservicio `ai-service`

- [x] **T-01** — Capa de dominio pura en `src/Ai/Domain/`:
  `Pseudonymizer`, `PseudonymMap`, `PseudonymizedPrompt`, `AiPolicy`,
  `AiScopePolicy`, `EvaluationPlanSuggestion`, `AiFeature`, `AiUsageEntry`,
  `AiUsageStatus`, y excepciones `AiDisabledForInstitution`, `AiQuotaExceeded`
  y `AiServiceUnavailable`.
  - Criterios: AIA-R01.1, AIA-R01.2, AIA-R01.3, AIA-R01.4, AIA-R02.1,
    AIA-R02.2, AIA-R04.2, AIA-R07.2, AIA-R07.3
  - Tests:
    - `tests/Unit/Ai/Domain/PseudonymizerTest.php` › «pseudonymizes known entities and free-text PII patterns and restores only authorized names in memory»
    - `tests/Unit/Ai/Domain/AiPolicyAndScopeTest.php` › «enforces monthly quota, enablement and role/section/subject/grade scope rules»
    - `tests/Unit/Ai/Domain/EvaluationPlanSuggestionTest.php` › «validates 2 to 8 activities summing to exactly 100 percent»
  - Hecho cuando: todas las invariantes pasan sin Laravel y `LayersTest`
    confirma que `Ai\Domain` es PHP puro.

- [x] **T-02** — Puertos, DTOs y casos de uso en `src/Ai/Application/`:
  `AiAccess`, `AiAcademicContextPort`, `AiPolicyPort`, `AiPromptGateway`,
  `AiUsageRepository`, `AiExecutionGuard`, `ShowAiWorkspaceQuery`,
  `DraftDescriptiveReportHandler`, `SuggestEvaluationPlanHandler`,
  `DraftAnnouncementHandler`, `DraftSummonsHandler`,
  `SummarizeSectionRiskHandler` e `InstitutionAiUsageQuery` (protegido por
  `PlatformReadScope`), con fixtures PSR-4 en `tests/Fixtures/Ai/`.
  - Criterios: AIA-R01.1 – R01.4, AIA-R02.2 – R02.4, AIA-R03.1 – R03.3,
    AIA-R04.1, AIA-R04.2, AIA-R05.1, AIA-R05.2, AIA-R06.1, AIA-R06.2,
    AIA-R07.2, AIA-R07.3, AIA-R08.1, AIA-NF03
  - Test: `tests/Unit/Ai/Application/AiAssistantsUseCasesTest.php` › «runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data»
  - Hecho cuando: los cinco asistentes y la consulta agregada pasan en memoria
    verificando que `FakeAiPromptGateway` nunca recibe PII ni datos médicos y
    que los fallos no descuentan cuota.

- [x] **T-03** — Migraciones, permiso `usar-asistente-ia` y consultas públicas
  en módulos dueños (`A-06`):
  - `IdentityAccess`: `Permission::UseAiAssistant` (`usar-asistente-ia`) en
    `Administrador`, `Director`, `Coordinador` y `Docente` (nunca
    `Representante` ni `Estudiante`) + migración reversible para planteles
    existentes;
  - `Tenancy` + `Ai`: migración de `ai_enabled` / `ai_monthly_quota` en
    `institutions` y tabla RLS `ai_usage_logs` (`belongsToInstitution()` +
    `RowLevelSecurity::enable('ai_usage_logs')`);
  - consultas públicas en `Application`:
    `Tenancy\Application\AiPolicy\InstitutionAiPolicyQuery`,
    `Tenancy\Application\Administration\SetInstitutionAiPolicyHandler`,
    `Students\Application\Ai\StudentAiBasicFactsQuery` (sin salud),
    `Evaluation\Application\Analytics\SectionEvaluationStatsQuery` (agregados
    anónimos) y `StudentAttendancePortalQuery::sectionRiskStats()` (anónimo).
  - Criterios: AIA-R01.3, AIA-R02.1, AIA-R02.3, AIA-R02.5, AIA-R06.1,
    AIA-R07.1, AIA-R08.2, AIA-NF03
  - Tests:
    - `tests/Feature/Ai/Infrastructure/GrantAiPermissionMigrationTest.php` › «grants usar-asistente-ia to staff roles in existing institutions and rolls back cleanly»
    - `tests/Feature/Ai/Infrastructure/AiInfrastructureTest.php` › «persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota»
  - Hecho cuando: migraciones `up`/`down` y `TenantTableTest` pasan en
    PostgreSQL real sin romper ningún test existente.

- [x] **T-04** — Adaptadores de `src/Ai/Infrastructure/`, mapeo de excepciones
  en `bootstrap/app.php` y microservicio `docker/ai-service`:
  - `EloquentAiUsageRepository`, `TenancyAiPolicyAdapter`, `GateAiAccess`,
    `SchoolAiAcademicContextAdapter`, `HttpAIServiceClient` (preserva
    `health()` e implementa `AiPromptGateway`), `AiServiceProvider`;
  - mapeo de `AiDisabledForInstitution` (`422`), `AiQuotaExceeded` (`422`) y
    `AiServiceUnavailable` (`503`) en `bootstrap/app.php`;
  - endpoint `POST /v1/generate` en `docker/ai-service/main.py` con
    `LLMProvider` -> `GeminiProvider` (`GEMINI_API_KEY`, `GEMINI_MODEL`,
    `X-Internal-Secret` opcional).
  - Criterios: AIA-R08.1, AIA-NF02
  - Test: `tests/Feature/Ai/Infrastructure/HttpAIServiceClientTest.php` › «sends pseudonymized prompts over HTTP with internal secret and degrades gracefully on failures»
  - Hecho cuando: `AIServiceClientTest` (regresión SPEC-000) y
    `HttpAIServiceClientTest` pasan en verde y `docker/ai-service/main.py`
    valida sintaxis limpia.

---

## PR B — Gobierno en `Platform`, menú en `Workspace`, adaptador HTTP, seguridad y arquitectura

- [ ] **T-05** — Gobierno de política de IA desde `Platform` (`SPEC-014` /
  `SPEC-017`, `ADR 0010`):
  - `Platform\Application\Institutions\SetInstitutionAiPolicyHandler`
    (SuperAdmin + TOTP reciente + auditoría en `platform_audit_logs`);
  - enriquecimiento de `ShowInstitutionUsageQuery` con política y uso mensual
    de IA (vía `TenantScopedReader` + `InstitutionAiUsageQuery`);
  - ruta `PUT /planteles/{institution}/ia` (`platform.institutions.ai`) en
    `Platform\InstitutionController` y formulario en
    `resources/js/Pages/Platform/Institution.vue`.
  - Criterios: AIA-R02.1, AIA-R02.5
  - Test: `tests/Feature/Ai/PlatformAiPolicyTest.php` › «allows SuperAdmin with recent TOTP to update institution AI policy and audits the change»
  - Hecho cuando: SuperAdmin actualiza habilitación/cuota con TOTP reciente,
    operadores Soporte o sin TOTP reciente reciben 403/confirmación, y el
    cambio queda en la bitácora de plataforma.

- [ ] **T-06** — Entrada «Asistente IA» en `Workspace`, `AiAssistantController`,
  FormRequests y rate limiting `ai-generate`:
  - `MenuEntry::AiAssistant` (`ai_assistant`, grupo `Academic`, condición
    `usar-asistente-ia`) + `MenuCatalog`;
  - `App\Http\Controllers\AiAssistantController` (`index`,
    `descriptiveReport`, `evaluationPlan`, `announcementDraft`,
    `summonsDraft`, `sectionRiskSummary`) + FormRequests;
  - rate limiter `ai-generate` (`10/min` por plantel y cuenta) en
    `AppServiceProvider` y rutas `/asistente-ia/*` en `routes/web.php`.
  - Criterios: AIA-R02.4, AIA-R03.1, AIA-R04.1, AIA-R05.1, AIA-R05.2,
    AIA-R06.1, AIA-R07.4, AIA-NF01
  - Test: `tests/Feature/Workspace/NavigationRouteParityTest.php` › «an entry shows exactly when its screen opens»
  - Hecho cuando: paridad de menú/rutas pasa para los 6 roles base y los
    endpoints HTTP responden con contratos limpios.

- [ ] **T-07** — Pruebas HTTP de extremo a extremo y suite completa de
  seguridad de IA:
  - `tests/Feature/Ai/AiAssistantHttpTest.php`: flujos completos de los 5
    asistentes, panel de consumo para `Administrador`/`Director` y respuesta
    efímera sin modificar `Evaluation`/`Notifications`;
  - `tests/Feature/Ai/AiSecurityTest.php`: permisos (`Representante`/
    `Estudiante` `403`), alcance de Docente y Coordinador (`403`/`404`), cero
    fuga de PII/salud en prompts enviados al gateway y en `ai_usage_logs`,
    IA deshabilitada (`422`), cuota agotada (`422`), fallo del proveedor
    (`503` sin descontar cuota), rate limit `10/min` (`429`) y plantel inactivo
    (`404`).
  - Criterios: AIA-R01.1 – R01.4, AIA-R02.2 – R02.4, AIA-R03.1 – R03.3,
    AIA-R04.1 – R04.2, AIA-R05.1 – R05.2, AIA-R06.1 – R06.2,
    AIA-R07.1 – R07.3, AIA-R08.1, AIA-R08.3, AIA-NF01, AIA-NF03
  - Tests:
    - `tests/Feature/Ai/AiAssistantHttpTest.php` › «runs end-to-end AI workspace and all five assistants without mutating academic records»
    - `tests/Feature/Ai/AiSecurityTest.php` › «enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions»
  - Hecho cuando: todos los escenarios funcionales y de seguridad pasan en
    PostgreSQL real.

- [ ] **T-08** — Blindaje arquitectónico en `tests/Architecture/LayersTest.php`:
  - `AiAssistantController` registrado en `MIGRATED_CONTROLLERS`;
  - `the modules Ai builds on never depend on it`;
  - `SetInstitutionAiPolicyHandler` solo usado en `AulaX\Platform`;
  - `InstitutionAiUsageQuery` incluido en las consultas agregadas exclusivas de
    `Platform\Infrastructure` (`SPEC-014 V2`).
  - Criterios: AIA-NF02
  - Test: `tests/Architecture/LayersTest.php` › «the modules Ai builds on never depend on it»
  - Hecho cuando: toda la suite de `LayersTest` pasa en verde.

---

## PR C — UI Inertia «Asistente IA», accesibilidad `axe-core`, aislamiento RLS y cierre documental

- [ ] **T-09** — Pantalla Inertia `resources/js/Pages/Ai/Index.vue`:
  - pestañas accesibles por teclado para los 4 espacios (Informes y
    observaciones, Plan de evaluación, Comunicados y citaciones, Resumen de
    sección), visibles según permisos/alcance del usuario;
  - banner destacado de revisión humana obligatoria, botón «Copiar borrador»,
    tarjeta de cuota/consumo mensual para `Administrador`/`Director`, y avisos
    claros ante IA deshabilitada, cuota agotada o servicio no disponible;
  - compilación limpia con `npm run build`.
  - Criterios: AIA-R02.4, AIA-R03.3, AIA-R04.2, AIA-R05.1, AIA-R05.2,
    AIA-R06.2, AIA-NF04
  - Test: `tests/Browser/AiAssistantTest.php` › «renders AI assistant workspace without axe accessibility violations at desktop and 360px»
  - Hecho cuando: `npm run build` compila sin errores ni advertencias.

- [ ] **T-10** — Prueba de accesibilidad en navegador real (`axe-core`):
  - `tests/Browser/AiAssistantTest.php`: recorre `/asistente-ia` en `1280 px` y
    `360 px` verificando `assertNoAccessibilityIssues(3)` y cero desbordamiento
    horizontal.
  - Criterios: AIA-NF04
  - Test: `tests/Browser/AiAssistantTest.php` › «renders AI assistant workspace without axe accessibility violations at desktop and 360px»
  - Hecho cuando: Playwright + `axe-core` pasan en verde en ambos anchos.

- [ ] **T-11** — Aislamiento RLS multi-plantel (PostgreSQL + PgBouncer):
  - añadir `ai_usage_logs` a `IsolationTestCase::TENANT_TABLES`;
  - `tests/Isolation/AiIsolationTest.php`: dos planteles con políticas y
    consumos independientes verificando aislamiento total de cuotas y
    `ai_usage_logs` en PostgreSQL directo y bajo `phpunit.pgbouncer.xml`.
  - Criterios: AIA-R08.2
  - Test: `tests/Isolation/AiIsolationTest.php` › «isolates AI monthly quotas and usage logs across institutions under PostgreSQL and PgBouncer»
  - Hecho cuando: toda la suite `--group=rls` pasa en PostgreSQL directo y
    PgBouncer.

- [ ] **T-12** — Cierre documental, trazabilidad 29/29 y `/security-review`
  (`S-12`):
  - enmiendas cruzadas en `specs/002-identidad-acceso/requirements.md`
    (`usar-asistente-ia`), `specs/013-layout-menu/requirements.md`
    (`Asistente IA` en `NAV-R03`) y `specs/014-superadministracion/requirements.md`
    (política y consumo de IA en `/planteles/{id}`);
  - matriz de trazabilidad **29/29** en `specs/021-ia-asistentes/requirements.md`;
  - `/security-review` (`S-12`) documentado en `specs/roadmap.md`;
  - `estado: implementada` en `requirements.md`, `design.md`, `tasks.md`,
    `specs/README.md` y `specs/roadmap.md`.
  - Criterios: todos (`AIA-R01.1` – `AIA-R08.3`, `AIA-NF01` – `AIA-NF04`)
  - Test: `tests/Architecture/SpecsTest.php` y `tests/Architecture/LayersTest.php`
  - Hecho cuando: `SpecsTest` valida las 29/29 trazas y todo el checklist final
    está completo.

---

## Verificación final

- [ ] Suites de `Ai`, `Platform`, `Workspace`, `IdentityAccess`, `Tenancy`, `Evaluation` y `Attendance` en verde.
- [ ] Suite completa `--group=rls` en verde en PostgreSQL directo y bajo PgBouncer (`phpunit.pgbouncer.xml`).
- [ ] Prueba de navegador `tests/Browser/AiAssistantTest.php` (`axe-core` 1280 px y 360 px) en verde.
- [ ] `tests/Architecture/SpecsTest.php`, `tests/Architecture/LayersTest.php` y `tests/Feature/TenantTableTest.php` en verde.
- [ ] `vendor/bin/pint --format agent` sin cambios pendientes y `npm run build` en verde.
- [ ] Matriz de trazabilidad completa (29/29 criterios).
- [ ] `/security-review` ejecutado y sin hallazgos críticos/altos/medios abiertos (S-12).
- [ ] `estado: implementada` actualizado en `requirements.md`, `design.md`, `tasks.md`, `specs/README.md` y `specs/roadmap.md`.
