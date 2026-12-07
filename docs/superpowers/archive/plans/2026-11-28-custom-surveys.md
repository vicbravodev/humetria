# Encuestas personalizadas: plan de construcción

> **Para agentes:** SUB-SKILL REQUERIDA: usa superpowers:subagent-driven-development (recomendado) o
> superpowers:executing-plans para ejecutar este plan tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Meta:** módulo `Surveys` con constructor de encuestas anónimas o identificadas. Cada encuesta se aplica muchas veces,
por plantilla o por enlace abierto (celular, QR o tableta en modo kiosco). Incluye resultados con mínimos por grupo y
deja a Humi al corriente.

**Arquitectura:**
- Módulo nuevo `app/Modules/Surveys`, aislado de Engagement.
- De Engagement se copian solo *patrones*: invitación de un solo uso, respuestas sin llaves, solo inserción,
  instantánea gruesa, envío por lotes. Nunca se importan sus clases ni sus enums.
- Consume por contrato `Organization`, `Tenancy`, `Results`, `Messaging` y `WorkerAccess`.
- La definición de cada versión es un JSON validado por un objeto de valor.
- Respuestas anónimas, textos anónimos y respuestas identificadas van en tres tablas distintas.

**Tecnología:**
- Laravel 12, Pest, Postgres.
- Inertia + React + TypeScript strictest, shadcn.
- `bacon/bacon-qr-code`, ya instalado.
- Ninguna dependencia nueva: se reordena con botones subir/bajar y las gráficas usan las barras que ya tiene la app.

**Diseño:** `docs/superpowers/specs/2026-11-28-custom-surveys-design.md`; manda sobre este plan.
**Investigación:** `docs/superpowers/specs/2026-11-28-custom-surveys-research.md`.

**Historial:** revisado el 2026-11-28 por tres agentes (coherencia con el diseño, fidelidad al código, ejecutabilidad).
Sus hallazgos ya están incorporados.

## Restricciones globales

- **Reglas de `CLAUDE.md`:**
  - TDD estricto; Larastan max sin supresiones; TS sin `as`, `!` ni `any`.
  - Clases `final`; módulos aislados (`ArchitectureTest`).
  - Empresa con `BelongsToCurrentTenant`; otra empresa da 404.
  - Límites del frontend: 300 líneas por archivo, 100 por función, complejidad 10, un componente por archivo.
- **Tests:**
  - Mientras se trabaja, solo los de la tarea: `php artisan test --compact --filter=…`.
  - Antes de pedir el push, la suite local completa en verde con `composer ci:check`; lo pidió Victor.
- **Cada commit en verde.** Los tests globales que recorren el repo cuentan en cada tarea:
  - `ModuleCoverageTest`, `BrowserCoverageTest`, `RouteSecurityTest`;
  - `ModuleGateTest`, `AuditEventLabelsTest`, `PaginatedListsTest`;
  - `ArchitectureTest`, `FrontendArchitectureTest`.

  Toda página Inertia nace con su prueba de humo `visitPage()` en la misma tarea. `config/inertia.php` exige que la
  página exista: ningún controlador renderiza una página que su tarea no crea.
- **Idioma:** identificadores en inglés y UI en es-MX. El panel tutea; la encuesta trata de «usted» y nunca avanza
  sola.
- **Rama y commits:**
  - Rama `claude/custom-surveys` en worktree (`composer worktree:setup`), cortada de `main`.
  - Un solo PR, abierto solo cuando Victor diga «crea el PR».
  - Commits atómicos a nombre de Victor, sin atribución.
- **Módulo de empresa:**
  - `Module::CustomSurveys` (`custom_surveys`), con etiqueta «Encuestas».
  - No aparece en ningún plan de `billing.versions.*.plans.*.modules`.
  - `keptWithoutPlan() === false`, como `Sso`: solo se enciende por concesión.
- **Permisos:** `view-surveys` (owner, hr, viewer), `manage-surveys` (owner, hr), `view-all-surveys` (owner; sensible).
  `view-all-surveys` solo deja ver; gestionar una encuesta ajena exige que esté compartida.
- **Ids:** los de usuario son `int` (`users.id` es `$table->id()`); los de empresa, empleado, área y centro son UUID
  `string`.
- **Mínimos:**
  - Mínimo por grupo: `GroupMinimums::current()`, congelado en la aplicación al lanzarla.
  - `SURVEYS_MIN_COMMENTS`: 10, con piso de 10.
  - `SURVEYS_MIN_RECOMMEND`: 30, con piso de 30.
  - Con mínimo 1, ningún texto promete ocultar: se muestra la advertencia de grupo muy pequeño, como en Engagement.
- **Fechas:**
  - `opens_on` y `closes_on` son `date` en hora de México.
  - Una sola regla en `Support/SurveyClock` decide «hoy», «ya abrió» y «ya cerró».
  - Se guarda en UTC (`timestampTz`).
- **Tipos de pregunta:**
  - En los dos modos: `single_choice`, `multiple_choice`, `scale` (1–5), `matrix` (filas × 1–5), `recommend` (0–10),
    `short_text` (≤ 200), `long_text` (≤ 2000), `yes_no` y el bloque `info`.
  - Solo en identificada: `number`, `date` y `allow_other`.
- **Logs y bitácora:**
  - Logs `surveys.<acción_en_pasado>`, uno por cada cambio de estado.
  - Van a `RecordAudit`: lanzar, cerrar, ver por persona, exportar, compartir y dejar de compartir, e iniciar modo
    tableta.
  - Cada evento de bitácora lleva su etiqueta en `resources/js/lib/audit.ts`.
  - Nunca hay respuestas en logs ni en bitácora.
- **Colas:**
  - Todo despacho dentro de una transacción va `afterCommit`.
  - Cada job revisa en cada intento que la aplicación siga abierta y la invitación viva.
  - Un reintento nunca rota un enlace dos veces.
- **UI:**
  - Antes de construir cada grupo de pantallas, un artifact de diseño (Design canvas del DS de Humetria) para Victor.
  - Revisión en navegador en claro, oscuro y a 375, 768, 1024, 1350 y 2000 px, con capturas.

## Enfoque de revisión

Entradas que el diseño implica y ningún test obvio cubre. Cada una tiene su test en la tarea dueña.

1. **Una sección oculta con preguntas obligatorias:** el envío no las exige, y el servidor descarta lo que llegue para
   ella. Tareas 3 y 8.
2. **Doble envío del mismo enlace personal** (dos pestañas o doble toque): queda una sola respuesta, y el segundo
   envío ve «Ya contestó». Tarea 10.
3. **La aplicación cierra mientras alguien contesta:** «Cerrada», sin guardar nada. Tareas 8 y 10.
4. **Restar una suma de otra para descubrir una pregunta oculta** («Instructor = Laura» con y sin una aplicación):
   nunca revela nada. Tarea 15.
5. **La persona se da de baja o la aplicación cierra con invitaciones todavía en cola:** el job no manda nada, y el
   enlace muere. Tarea 9.

---

## Estructura de archivos

```
app/Modules/Surveys/
  Contracts/SurveysStanding.php      Data/SurveysSummary.php
  Enums/ SurveyMode QuestionType EntryChannel ApplicationStatus InvitationStatus CutAttribute TenureBand
         UnavailableReason
  Models/ Survey SurveyVersion SurveyShare Application Invitation AnonymousResponse AnonymousComment IdentifiedResponse
  Support/
    Definition/ SurveyDefinition Section Question VisibilityRule ApplicationField DefinitionError
    AnswerSheet.php  SurveyAccess.php  SurveyClock.php  InvitationComposer.php  QrCode.php
    Templates/HumetriaTemplates.php
    Results/ Thresholds QuestionResult ResultsBuilder ApplicationPool ResultsCsv
    Kiosk/KioskPass.php
    SurveysStandingReader.php (implementa el contrato)
  Actions/ CreateSurvey SaveDraft StartNewVersion DuplicateSurvey ChangeMode ShareSurvey UnshareSurvey
           CreateApplication LaunchApplication ExtendApplication CloseApplication OpenDueApplications
           CloseExpiredApplications QueueInvitations RemindPending CancelInvitation SubmitResponse StartKiosk
  Data/Respondent.php (público solo si otro módulo lo necesita; si no, en Support)
  Jobs/SendInvitations.php   Listeners/ CancelOnDeactivation FallBackToMail
  Notifications/SurveyInvitation.php
  Http/Controllers/ SurveyController BuilderController ShareController ApplicationController ResultsController
                    RespondentsController ExportController RespondController OpenLinkController KioskController
  Http/Requests/*   Http/Middleware/ NoStoreResponse ResolveKioskTenant
  Providers/SurveysServiceProvider.php   README.md
routes/surveys.php (panel, desde company.php)
routes/surveys-respond.php (enlace personal, abierto y kiosco, desde web.php)
routes/console.php (closures programadas, como Engagement)
database/migrations/2027_02_01_1000xx_*.php   database/factories/Surveys/*
resources/js/pages/surveys/ index show builder application results respondents respond kiosk
resources/js/components/surveys/ list/ builder/ applications/ respond/ results/
resources/js/hooks/use-survey-builder.ts   resources/js/lib/survey-definition.ts   resources/js/lib/result.ts
tests/Feature/Surveys/*  tests/Unit/Surveys/*  tests/Browser/Surveys/*  tests/js/survey-definition.test.ts
tests/Fixtures/surveys/definitions/*.json   (casos compartidos por Pest y Vitest)
```

---

### Task 1: Esqueleto, módulo de empresa, permisos y Humi mínimo

**Archivos:**
- **Crear:**
  - `Providers/SurveysServiceProvider.php`, `routes/surveys.php` (vacío) y `routes/surveys-respond.php` (vacío);
  - `config/surveys.php` y `database/migrations/2027_02_01_100000_add_surveys_permissions.php`, que copia
    `2027_01_02_100000_add_pulse_permissions.php`;
  - `Contracts/SurveysStanding.php`, `Data/SurveysSummary.php` y `Support/SurveysStandingReader.php`, que por ahora
    devuelve ceros;
  - `app/Modules/Assistant/Support/Readers/SurveysReader.php` y `README.md`.
- **Modificar:**
  - `app/Modules/Tenancy/Enums/Module.php`: el caso, la etiqueta y `keptWithoutPlan()`.
  - `app/Modules/Tenancy/Support/PlanPage.php:39`: un módulo que ningún plan incluye y está apagado no se lista, igual
    que `Sso`.
  - `app/Modules/Tenancy/Support/ModuleRoutes.php`: `'custom_surveys' => ['tenant.surveys.*']`.
  - `PermissionCatalog.php`: los tres permisos con `requiresModule: Module::CustomSurveys`, y `view-all-surveys` con
    `sensitive: true`.
  - Las áreas de permisos, que deben coincidir entre sí: `PermissionAreas.php`,
    `resources/js/lib/permission-areas-data.ts` y `tests/Fixtures/permissions/areas.json`.
  - `RoutePermissions.php`: `tenant.surveys.*` pide `view-surveys`; cada tarea agrega sus rutas de gestión.
  - `ResolveTenant.php`: las props `view_surveys`, `manage_surveys` y `view_all_surveys`.
  - `resources/js/types/tenant-can.ts` y `AssistantScopeFactory.php`.
  - `AssistantServiceProvider.php`, en tres puntos: la lista de lectores, el mapa lector → módulo (`custom_surveys`)
    y el mapa lector → permiso (`view-surveys`).
  - `GetComplianceOverview` y su módulo.
  - `routes/company.php`, `routes/web.php` y `bootstrap/providers.php`.
  - `.env.example`: `SURVEYS_MIN_COMMENTS` y `SURVEYS_MIN_RECOMMEND`.
  - `CLAUDE.md` («Módulos»).
- **Test:** `tests/Feature/Surveys/ModuleAndPermissionsTest.php` y `tests/Feature/Assistant/SurveysReaderTest.php`.

**Interfaces:**
- Produce:
  - `Module::CustomSurveys`.
  - Los permisos.
  - `config('surveys.min_comments')` → `max(10, env)` y `config('surveys.min_recommend')` → `max(30, env)`.
  - `config('surveys.kiosk_reset_seconds')` → 5.
  - `SurveysStanding::for(int $userId): SurveysSummary`, con
    `{openApplications: int, nextClosesOn: ?CarbonImmutable, invited: int, answered: int,
    lastClosedReachedMinimum: ?bool}`.

- [ ] **Paso 1: tests que fallan:**
  - el módulo no está en ningún plan (recorrer `config('billing.versions')`);
  - `keptWithoutPlan()` es falso;
  - la página del plan no lo lista estando apagado;
  - roles por omisión: hr trae `view-surveys` y `manage-surveys`; viewer trae `view-surveys`; committee y complaints
    no traen ninguno; `view-all-surveys` solo lo tiene el owner;
  - el catálogo marca `view-all-surveys` como sensible;
  - los pisos 10 y 30 se respetan aunque `.env` diga menos;
  - el lector de Humi responde vacío para un usuario sin `view-surveys` y para una empresa sin el módulo.
- [ ] **Paso 2:** el filtro falla. **Paso 3:** implementar.
- [ ] **Paso 4:** pasan el filtro, `ModuleGateTest`, `ModuleCoverageTest`, los tests de áreas de permisos y
  `ArchitectureTest`.
- [ ] **Paso 5: commit:** «Encuestas personalizadas: módulo de empresa fuera de todo plan, permisos y lector de Humi».

### Task 2: Esquema y modelos

**Archivos:**
- **Crear:**
  - las migraciones `2027_02_01_100100_create_surveys_tables.php`, `…100200_create_survey_applications_tables.php` y
    `…100300_create_survey_responses_tables.php`;
  - los modelos, los enums `SurveyMode`, `EntryChannel`, `ApplicationStatus`, `InvitationStatus`, `TenureBand`
    (copia de los rangos de Engagement: `<1`, `1–3`, `3–6`, `6+`) y las factories.
- **Test:** `tests/Feature/Surveys/SchemaTest.php`, `ResponseStorageTest.php` e `IsolationTest.php`.

**Columnas (fijas):**
- **`surveys`:** id uuid, tenant_id, name, mode (`anonymous|identified`), `owner_user_id` (`foreignId` a users,
  `nullOnDelete`; si el creador sale de la empresa, la encuesta la sigue viendo quien tenga `view-all-surveys`),
  mode_locked_at nullable y timestamps.
- **`survey_versions`:** id, tenant_id, survey_id, number (único por encuesta), definition jsonb, frozen_at nullable
  y timestamps.
- **`survey_shares`:** tenant_id, survey_id y `user_id` (`foreignId`, `cascadeOnDelete`); único (survey_id, user_id).
- **`survey_applications`:**
  - id, tenant_id, survey_id y version_id;
  - name;
  - entry (`roster|open_link`);
  - status (`draft|scheduled|open|closed`);
  - opens_on y closes_on (date), con check `closes_on >= opens_on`;
  - field_values y audience (jsonb);
  - min_group (smallint, nullable; se fija al lanzar);
  - `public_token_hash` (char 64, único, nullable; es lo que se busca) y `public_token_encrypted` (text, nullable;
    solo para pintar el QR);
  - timestamps.
- **`survey_invitations`:**
  - nombres copiados de Engagement: id, tenant_id, application_id, employee_id;
  - token_hash (char 64, único) y token_version;
  - invitation_status e invitation_batch;
  - invited_via (check `mail|whatsapp`) e invited_at;
  - answered y cancelled;
  - la instantánea: work_center_id, area_id y tenure_band;
  - único (application_id, employee_id);
  - **`UPDATED_AT = null`, sin `created_at` ni `answered_at`.** Una hora de «ya contestó» delataría quién contestó y
    cuándo.
- **`survey_responses` (anónima):** id uuid v4, tenant_id, application_id, work_center_id, area_id, tenure_band y
  answers (jsonb; **sin textos abiertos**). Sin fecha ni hora, y sin llave a persona, invitación, token ni
  dispositivo. Solo inserción, con trigger como `2026_12_31_200000_create_engagement_responses_tables.php`.
- **`survey_comments` (anónima):** id uuid v4, tenant_id, application_id, question_key y body. Sin grupo y sin liga a
  `survey_responses`. Solo inserción.
- **`survey_identified_responses`:**
  - id, tenant_id y application_id;
  - employee_id (nullable) y respondent_name (nullable, ≤ 120);
  - answers (jsonb, textos incluidos) y submitted_at;
  - check: exactamente uno de employee_id o respondent_name;
  - único parcial (application_id, employee_id) donde employee_id no es nulo.

**Interfaces:**
- **Modelos:** `Survey`, con `versions()`, `shares()`, `applications()` e `isModeLocked(): bool`; `SurveyVersion`, con
  `isFrozen(): bool`; `Application`.
- **`Invitation`:** `hashToken(string): string`, `rotateToken(): string` y `surveyToken(): string`, como Engagement.
- **Respuestas:** `AnonymousResponse`, `AnonymousComment` e `IdentifiedResponse`.

- [ ] **Paso 1: tests que fallan.** Siguen la forma de `tests/Feature/Engagement/ResponseStorageTest.php`:
  - columnas exactas de `survey_responses`, `survey_comments` y `survey_invitations`;
  - ninguna columna de fecha u hora en las tablas anónimas ni en la de invitaciones;
  - UUID v4, no ordenable;
  - UPDATE, DELETE y TRUNCATE rechazados con SQL directo;
  - la empresa A no lee lo de B;
  - una llave compuesta de otra empresa se rechaza;
  - la identificada exige exactamente uno de los dos campos y no deja dos respuestas de la misma persona en una
    aplicación.
- [ ] **Paso 2:** fallan. **Paso 3:** implementar, con factories con estados (`anonymous`, `identified`, `frozen`,
  `scheduled`, `open`, `closed`, `roster`, `openLink`).
- [ ] **Paso 4:** pasan el filtro, `TenantScopedModelsTest` y `ArchitectureTest`.
- [ ] **Paso 5: commit:** «Encuestas personalizadas: tablas, con lo anónimo sin llaves ni hora».

### Task 3: La definición de una versión

**Archivos:**
- **Crear:**
  - `Support/Definition/*` y `Enums/QuestionType.php`;
  - `Support/AnswerSheet.php`;
  - `resources/js/lib/result.ts`, con `type Result<T, E> = { ok: true; value: T } | { ok: false; error: E }`;
  - `resources/js/lib/survey-definition.ts`;
  - `tests/Fixtures/surveys/definitions/{valid,invalid}/*.json`.
- **Test:** `tests/Unit/Surveys/SurveyDefinitionTest.php`, `tests/Unit/Surveys/AnswerSheetTest.php` y
  `tests/js/survey-definition.test.ts`. Ambos lados recorren los mismos fixtures, así que no pueden divergir.

**Interfaces:**
- **`SurveyDefinition`:**
  - `fromArray(array $raw, SurveyMode $mode): self`. Lanza `DefinitionError` con `errors(): array<string, string>`,
    con llaves por ruta (`sections.0.questions.2.options`) y mensajes es-MX.
  - `toArray()`, `sections()`, `questions()`, `fields()` y `question(string $key): ?Question`.
- **`Question`:**
  - `key`: `q_` + 8 caracteres `[a-z0-9]`, únicos en la definición.
  - `type`, `title` y `required`.
  - `options` (2–20, sin repetidas), `rows` (matriz, 2–15) y `scaleLabels` (`[string, string]`).
  - `allowOther` y `comparableWith(Question $other): bool`: mismo tipo, mismas opciones y filas; la redacción puede
    cambiar.
- **`Section`:** `key`, `title` y `?VisibilityRule`.
- **`VisibilityRule`:** `questionKey` y `equals`. Solo apunta a una pregunta `single_choice` o `yes_no` de una sección
  **anterior**.
- **`ApplicationField`:** `key` y `label`, de 0 a 5.
- **`QuestionType::allowedIn(SurveyMode): bool`**.
- **`AnswerSheet::check(SurveyDefinition $d, array $answers): CheckedAnswers`**, con `values: array` (sin textos) y
  `texts: array<string, string>` (`question_key` → texto). Descarta lo que llega para secciones ocultas. Lanza
  `ValidationException` con llaves `answers.<question_key>`.
- **TS:** `parseDefinition(raw: unknown): Result<SurveyDefinition, DefinitionIssue[]>`,
  `visibleSections(d, answers): string[]` y `newQuestionKey(existing: ReadonlySet<string>): string`.

- [ ] **Paso 1: tests que fallan:**
  - **Reglas:** rechaza una regla que apunta a la misma sección o a una posterior, o a una pregunta `multiple_choice`.
  - **Modo:** `number`, `date` y `allowOther` se rechazan en anónima y se aceptan en identificada.
  - **Estructura:** rechaza 0 secciones, una sección con solo `info`, opciones repetidas, 1 y 21 opciones, y 6 campos
    (con 5 acepta), además de llaves repetidas.
  - **`AnswerSheet`, obligatorias:** exige las obligatorias visibles; no exige las de una sección oculta y descarta lo
    que llegó para ella.
  - **`AnswerSheet`, rangos:** `recommend` acepta 0 y 10 y rechaza −1, 11 y 5.5; `scale` acepta 1 y 5 y rechaza 0 y 6.
  - **`AnswerSheet`, matriz y selección:** la matriz exige una por fila; `multiple_choice` no acepta repetidas;
    «Otra» solo con `allowOther`.
  - **`AnswerSheet`, textos:** `short_text` acepta 200 y rechaza 201; `long_text` acepta 2000 y rechaza 2001; un
    texto vacío en una pregunta no obligatoria se guarda como ausente.
  - **`comparableWith`:** cambiar la redacción sí es comparable; cambiar una opción no.
- [ ] **Paso 2:** fallan. **Paso 3:** implementar objetos `final readonly`.
- [ ] **Paso 4:** pasan el filtro y `npx vitest run tests/js/survey-definition.test.ts`.
- [ ] **Paso 5: commit:** «Encuestas personalizadas: definición de una versión y revisión de respuestas».

### Task 4: Crear, editar, versionar, duplicar, compartir (backend)

**Archivos:**
- **Crear:**
  - `Actions/{CreateSurvey,SaveDraft,StartNewVersion,DuplicateSurvey,ChangeMode,ShareSurvey,UnshareSurvey}.php`;
  - `Support/SurveyAccess.php` y `Support/Templates/HumetriaTemplates.php`;
  - los requests;
  - los métodos de escritura de `SurveyController`, `BuilderController` y `ShareController`, que **redirigen**: las
    páginas llegan en la Tarea 5.
- **Modificar:** `RoutePermissions.php` (las rutas de escritura piden `manage-surveys`) y `resources/js/lib/audit.ts`.
- **Test:** `tests/Feature/Surveys/AuthoringTest.php`, `AccessTest.php` y `tests/Unit/Surveys/HumetriaTemplatesTest.php`.

**Interfaces:**
- **`CreateSurvey::handle(string $name, SurveyMode $mode, int $ownerUserId, ?string $templateKey): Survey`**: crea la
  versión 1 en borrador.
- **`SaveDraft::handle(SurveyVersion $v, array $definition): SurveyVersion`**: transacción con `lockForUpdate()` de la
  versión. Si está congelada lanza `VersionFrozen` («Esta versión ya se lanzó. Crea una versión nueva.»).
- **`StartNewVersion::handle(Survey $s): SurveyVersion`**: copia la última y conserva las llaves.
- **`DuplicateSurvey::handle(Survey $s, string $name, SurveyMode $mode, int $ownerUserId): Survey`**: llaves nuevas; si
  el modo nuevo es anónimo y la definición usa tipos de identificada, da 422 por pregunta.
- **`ChangeMode::handle(Survey $s, SurveyMode $mode): void`**: solo si el modo no está bloqueado; con tipos
  incompatibles da 422.
- **`SurveyAccess`** es la única regla de acceso:
  - `visible(User $u): Builder<Survey>` y `canSee(User $u, Survey $s): bool`. Ven todas el owner de la empresa
    (`MemberLookup::isOwner`) y quien tiene `view-all-surveys`. Los demás ven las propias y las compartidas.
  - `canManage(User $u, Survey $s): bool` exige `manage-surveys` y ser el owner de la empresa, el creador o tenerla
    compartida.
  - Una encuesta que no puede ver da 404; si la ve pero no la gestiona, 403 en `authorize()`.
- **`ShareSurvey::handle(Survey $s, int $userId): void`**: solo a miembros de la misma empresa con `view-surveys`
  (`Members::holding('view-surveys')`); otro da 422.
- **`HumetriaTemplates::all(): array<string, array{name: string, mode: SurveyMode, definition: array}>`**, con las
  llaves `training`, `event`, `cafeteria`, `transport`, `onboarding_30` y `exit`. `training` es anónima, lleva una
  `recommend` y los campos Curso, Instructor y Empresa cliente.
- **Rutas** (`tenant.surveys.`): `store`, `builder.save`, `versions.store`, `duplicate`, `mode`, `shares.store` y
  `shares.destroy`.

- [ ] **Paso 1: tests que fallan:**
  - **Acceso, encuesta ajena:** con `view-surveys`, actuar sobre una encuesta ajena no compartida da 404 (dataset de
    rutas de escritura; las Tareas 5, 6, 15 y 17 suman sus rutas a ese dataset).
  - **Acceso, compartida:**
    - un viewer con la encuesta compartida no guarda, no comparte ni cambia el modo (403);
    - hr con `manage-surveys` y la encuesta compartida sí edita;
    - con `view-all-surveys` + `manage-surveys`, una ajena no compartida da 403 al editar;
    - el owner de la empresa edita todo.
  - **Congelar:** guardar una versión congelada da 422 con el texto exacto, y la base no cambia; una versión nueva
    conserva las llaves; duplicar las cambia.
  - **Modo:** cambiarlo con un `number` ya usado da 422; con el modo bloqueado, también.
  - **Compartir:**
    - con un miembro sin permiso o de otra empresa da 422;
    - compartir y dejar de compartir van a la bitácora, con etiqueta en `audit.ts`;
    - si el creador se borra, la encuesta queda sin dueño y el owner la sigue viendo.
  - **Plantillas:** cada plantilla pasa `fromArray` en su modo.
  - **Otra empresa:** la empresa A recibe 404 en todo lo de B.
  - **Logs:** `surveys.created`, `surveys.draft_saved`, `surveys.version_started`, `surveys.duplicated`,
    `surveys.mode_changed`, `surveys.shared` y `surveys.unshared`.
- [ ] **Paso 2–4:** fallan → implementar → pasan.
- [ ] **Paso 5: commits**, uno por comportamiento: crear y plantillas; guardar y congelar; versiones, duplicar y
  modo; compartir y acceso.

### Task 5: Lista, detalle y constructor (UI)

**Archivos:**
- **Crear:**
  - el artifact de diseño de la lista, el detalle, el constructor (con vista previa a 375 px) y compartir;
  - `pages/surveys/{index,show,builder}.tsx`;
  - `components/surveys/list/*` y `components/surveys/builder/*`, con una tarjeta por tipo en un mapa
    `Record<QuestionType, Component>` (sin `switch`), editor de opciones, filas, regla y campos, barra de sección,
    vista previa y diálogo de compartir con `serverSource`;
  - `hooks/use-survey-builder.ts`, el reducer de la definición: agregar, quitar, subir/bajar, duplicar, editar y
    llaves con `newQuestionKey`.
- **Modificar:**
  - `resources/js/lib/tool-navigation.ts`: la entrada «Encuestas», visible con el módulo y `view_surveys`;
  - los métodos de lectura de `SurveyController` y `BuilderController`;
  - `routes/surveys.php` (`index`, `show`, `builder`) y `RoutePermissions.php`.
- **Test:** `tests/Feature/Surveys/PagesTest.php` y `tests/Browser/Surveys/BuilderTest.php` (humo de las tres páginas
  y flujo).

**Interfaces:**
- **`surveys/index`:** `{ surveys: Paginated<{id, name, mode, owner: string|null, applications: number, lastActivity:
  string|null}>, filters: {search: string}, templates: {key, name, mode}[], can: {manage: boolean} }`.
- **`surveys/builder`:** `{ survey: {id, name, mode, modeLocked}, version: {id, number, frozen, definition}, allowedTypes:
  QuestionType[], can: {manage: boolean} }`.
- **Guardado:** con botón «Guardar» explícito, sin autoguardado. Los errores de `DefinitionError` llegan por ruta de
  campo y se pintan junto a cada pregunta.
- **Accesibilidad:** al cambiar de sección, el foco va al título de la sección.

- [ ] **Paso 1:** enviar a Victor el artifact de diseño. Parte de las pantallas de clima: lista con tarjetas,
  encabezado con estado, pestañas con conteo y estado vacío con su siguiente paso. Construir solo con su visto bueno.
- [ ] **Paso 2: tests que fallan:**
  - las props no traen nada de encuestas ajenas;
  - la lista se pagina y busca en el servidor (`PaginatedListsTest`);
  - la entrada del menú no aparece sin el módulo o sin permiso;
  - en el navegador: crear desde la plantilla «Capacitación»; agregar una pregunta de cada tipo; subir, bajar y
    duplicar; marcar obligatoria; poner una regla; guardar y recargar conserva todo;
  - la vista previa a 375 px muestra solo las secciones visibles según la regla;
  - una versión congelada se abre en solo lectura con «Crear versión nueva».
- [ ] **Paso 3–4:** implementar dentro de los límites del frontend; revisar a cinco anchos en claro y oscuro, con
  capturas.
- [ ] **Paso 5: commits** por pantalla.

### Task 6: Aplicaciones: crear, lanzar, abrir, extender, cerrar (backend)

**Archivos:**
- **Crear:**
  - `Support/SurveyClock.php`;
  - `Actions/{CreateApplication,LaunchApplication,OpenDueApplications,ExtendApplication,CloseApplication,CloseExpiredApplications}.php`;
  - los métodos de escritura de `ApplicationController` (redirigen) y sus requests.
- **Modificar:** `routes/console.php`, con closures cada hora que corren en `app.display_timezone`, como Engagement.
- **Test:** `tests/Feature/Surveys/ApplicationsTest.php` y `tests/Unit/Surveys/SurveyClockTest.php`.

**Interfaces:**
- **`SurveyClock`:** `today(): CarbonImmutable`, `hasOpened(CarbonImmutable $opensOn): bool` y
  `hasClosed(CarbonImmutable $closesOn): bool`. Trabaja en `app.display_timezone`; `hasClosed` es verdadero desde las
  00:00 del día siguiente a `closes_on`.
- **`CreateApplication::handle(SurveyVersion $v, string $name, EntryChannel $entry, CarbonImmutable $opensOn,
  CarbonImmutable $closesOn, array $fieldValues, array $audience): Application`**:
  - queda en borrador;
  - los `fieldValues` solo usan llaves de `fields()` y van de 1 a 120 caracteres;
  - la audiencia se exige solo con `roster`.
- **`LaunchApplication::handle(Application $a): Application`**, en una transacción:
  - bloquea la aplicación y la versión;
  - congela la versión (`frozen_at`) y bloquea el modo de la encuesta;
  - fija `min_group = GroupMinimums::current()`;
  - con `open_link`, genera el token (40 caracteres aleatorios) y guarda su hash y su copia cifrada;
  - queda `scheduled` si `opens_on` es futura u `open` si es hoy;
  - rechaza, con `ApplicationCannotLaunch` y mensaje es-MX: fecha de cierre pasada, `opens_on` pasada, versión sin
    preguntas, y anónima por plantilla con menos personas en la audiencia que `min_group`;
  - en esta tarea solo acepta `open_link`; `roster` responde 422 «Disponible pronto» hasta la Tarea 9.
- **`OpenDueApplications::handle(): int`**: pasa a `open` las `scheduled` cuyo día llegó. La Tarea 9 le agrega el
  envío de invitaciones.
- **`ExtendApplication::handle(Application $a, CarbonImmutable $closesOn): void`**: solo hacia adelante y solo
  `scheduled` u `open`.
- **`CloseApplication::handle(Application $a): void`**: bloquea la aplicación y cancela las invitaciones pendientes.
  `CloseExpiredApplications` lo usa.
- **Rutas** (`tenant.surveys.applications.`): `store`, `launch`, `extend` y `close`, más `tenant.surveys.fields.suggest`
  (hasta 10 valores ya usados en esa encuesta, para `serverSource`).

- [ ] **Paso 1: tests que fallan:**
  - **Lanzar:**
    - congela la versión y el modo; luego `SaveDraft` da 422;
    - congela `min_group`: cambiar el mínimo de la empresa después no la afecta;
    - `opens_on` hoy queda `open` y mañana queda `scheduled`;
    - ayer da 422, y `closes_on` antes de `opens_on` da 422.
  - **El reloj:**
    - la tarea programada abre a las 00:00 de México y no antes;
    - una aplicación con `closes_on` hoy sigue abierta a las 23:59 de México y cerrada a las 00:00.
  - **Ciclo de vida:**
    - no se puede reabrir;
    - extender hacia atrás da 422;
    - lanzar y cerrar van a la bitácora.
  - **Autocompletado:** no da valores de otra encuesta ni de otra empresa, y devuelve 10 de 11.
  - **Acceso:** viewer da 403; encuesta ajena, 404.
  - **Logs:** `surveys.application_created`, `surveys.application_launched`, `surveys.application_opened`,
    `surveys.application_extended` y `surveys.application_closed`.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits** por comportamiento.

### Task 7: Enlace abierto y QR (backend + respuesta)

**Archivos:**
- **Crear:**
  - `Actions/SubmitResponse.php` y `Support/Respondent.php`;
  - `Http/Controllers/OpenLinkController.php` y `Support/QrCode.php` (SVG con bacon);
  - `Http/Middleware/NoStoreResponse.php`: `Cache-Control: no-store` y `Referrer-Policy: no-referrer`, copiado del
    de Complaints, sin importarlo.
- **Modificar:**
  - `routes/surveys-respond.php`: `surveys.open.show` y `surveys.open.submit` (`GET|POST s/{publicToken}`), con
    throttle `surveys-views` y `surveys-answers` por token y por dirección, y `NoStoreResponse`;
  - `RouteSecurityTest`: en `publicRouteNames()` y en `credentialAddresses()`, con la razón «enlace abierto: sirve
    muchas veces por diseño, solo con la aplicación abierta, con throttle por enlace y por dirección»;
  - `RedactSensitiveData`: la llave `respondent_name`.
- **Test:** `tests/Feature/Surveys/SubmitResponseTest.php` y `OpenLinkTest.php`.

**Interfaces:**
- **`Respondent`**: objeto de valor con tres constructores: `roster(Invitation $i)`, `openAnonymous()` y
  `openIdentified(string $name)`.
- **`SubmitResponse::handle(Application $a, Respondent $who, array $answers): void`**, en una transacción:
  - bloquea la aplicación (`lockForUpdate`) y comprueba que esté `open` y que `SurveyClock` no la dé por cerrada;
  - bloquea la invitación si la hay;
  - corre `AnswerSheet::check`;
  - según el modo: anónima inserta en `survey_responses` (con la instantánea de la invitación si la hay) y cada texto
    en `survey_comments`; identificada inserta en `survey_identified_responses`;
  - marca la invitación como contestada;
  - si falla, lanza `ApplicationUnavailable(UnavailableReason $reason)`: `not_open`, `closed`, `answered`,
    `cancelled`, `invalid` o `suspended` (empresa suspendida o sin el módulo).
- **`GET tenant.surveys.applications.qr`**: el SVG con la URL exacta del enlace.
- El controlador renderiza `surveys/respond`, que crea la Tarea 8: las Tareas 7 y 8 se ejecutan juntas y terminan en un
  solo commit (los tests de la 7 corren en rojo hasta que existe la página).
- **Log:** `surveys.response_submitted`, con `application_id` y modo; nunca el id de la respuesta.

- [ ] **Paso 1: tests que fallan:**
  - **Disponibilidad:**
    - antes de `opens_on` da «Aún no abre»; después de cerrar, «Cerrada»;
    - un token de otra empresa o inexistente da 404;
    - con la empresa sin el módulo da «No disponible».
  - **Modo:** la identificada exige nombre (120 caracteres pasa, 121 da 422); la anónima no pide nombre y la fila no
    lleva nada de la persona.
  - **Textos:** quedan en `survey_comments`, no en `answers`.
  - **Carrera con el cierre:** se cierra la aplicación entre abrir y enviar → «Cerrada» y cero filas (enfoque 3).
  - **Throttle:** da 429.
  - **Cabeceras:** las respuestas llevan `Cache-Control: no-store`.
  - **QR:** apunta a la URL exacta.
  - **Privacidad:** ningún log, bitácora ni prop lleva respuestas (copia de `ResponseLogPrivacyTest`).
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commit** junto con la Tarea 8.

### Task 8: Pantallas para contestar

**Archivos:**
- **Crear:** el artifact de diseño de las pantallas de contestar; `pages/surveys/respond.tsx` y
  `components/surveys/respond/*`:
  - bienvenida con el texto del modo, de una a una sección por pantalla, «Siguiente», «Atrás» y barra de progreso;
  - `radiogroup` accesible;
  - pantallas de «Gracias», «Ya contestó», «Cerrada», «Aún no abre» y «No disponible»;
  - en identificada por enlace abierto, el campo de nombre.
- **Test:** `tests/Browser/Surveys/RespondOnPhoneTest.php` y las props en `PagesTest`.

**Interfaces:**
- **Props de `surveys/respond`:** `{ mode, companyName, title, definition, fields: {label, value}[], askName: boolean,
  submitUrl, minGroupWarning: boolean, state: 'answering' | UnavailableReason }`.
- **Textos de la bienvenida:**
  - anónima: «Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.»;
  - con mínimo 1, se agrega la advertencia de grupo muy pequeño de Engagement;
  - identificada: «Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.»

- [ ] **Paso 1: tests que fallan:**
  - **Navegador, a 375 px:**
    - contesta una encuesta con regla; la sección oculta no aparece;
    - tocar una opción nunca avanza sola;
    - «Atrás» conserva lo escrito.
  - **Envío:** con una obligatoria vacía muestra el error junto a la pregunta.
  - **Props:** traen el texto exacto del modo; con mínimo 1 no prometen ocultar nada.
  - **Humo:** sin errores de JS, de CSP ni de axe.
- [ ] **Paso 2–4:** fallan → implementar → pasan. Revisión a cinco anchos.
- [ ] **Paso 5: commit:** «Encuestas personalizadas: contestar por enlace abierto».

### Task 9: Aplicaciones por plantilla: invitaciones y correo

**Archivos:**
- **Crear:**
  - `Actions/{QueueInvitations,RemindPending,CancelInvitation}.php`;
  - `Jobs/SendInvitations.php`, `Notifications/SurveyInvitation.php` y `Support/InvitationComposer.php`;
  - `Listeners/CancelOnDeactivation.php`, para `Organization\Events\EmployeeDeactivated`.
- **Modificar:**
  - `LaunchApplication` acepta `roster`: congela la audiencia con su instantánea (centro, área y rango de
    antigüedad) y, si queda `open`, llama a `QueueInvitations` (`afterCommit`);
  - `OpenDueApplications` encola al abrir;
  - la ruta `tenant.surveys.applications.remind`.
- **Test:** `tests/Feature/Surveys/InvitationsTest.php` y `RemindersTest.php`.

**Interfaces:**
- **`QueueInvitations::handle(Application $a): int`**: crea una invitación por persona activa de la audiencia, vía
  `Roster::activeIdsInMany`.
- **`SendInvitations`** replica `Engagement/Jobs/SendInvitations.php`:
  - mismo limitador (`survey-invitations`), `retryUntil` de un día, `backoff` de [10, 60, 300] y `maxExceptions` de 3;
  - en cada intento revisa que la aplicación esté abierta y no vencida y que la invitación no esté cancelada;
  - si encuentra la aplicación cerrada, marca como fallidas las invitaciones pendientes;
  - reusa el enlace de la persona y nunca rota dos veces.
- **`RemindPending::handle(Application $a): int`**: solo pendientes no cancelados; a lo más uno por aplicación al día
  (un segundo intento el mismo día da 422 «Ya se recordó hoy»); solo por correo; quien solo tiene WhatsApp se queda
  con su enlace.
- **Logs:** `surveys.invitations_queued`, `surveys.invitations_sent`, `surveys.invitations_failed` y
  `surveys.reminded`.

- [ ] **Paso 1: tests que fallan:**
  - **Canal:** cada persona recibe por un solo canal (`ChannelPicker`).
  - **Contenido:** el correo no lleva el nombre de la encuesta ni sus preguntas.
  - **Baja y cierre (enfoque 5):**
    - dar de baja a la persona cancela su invitación, su enlace muere y no recibe recordatorio;
    - cerrar la aplicación con un job todavía en cola: el job no manda nada.
  - **Reintento:** después de un fallo, el reintento no cambia el enlace.
  - **Recordatorio:** el segundo del mismo día da 422.
  - **Bloqueo:** una empresa sin el módulo o suspendida no envía.
  - **Abrir a tiempo:** una aplicación `scheduled` encola al abrir y no antes.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits** por comportamiento.

### Task 10: Contestar por enlace personal

**Archivos:**
- **Crear:** `Http/Controllers/RespondController.php`.
- **Modificar:** `routes/surveys-respond.php`: `surveys.respond.show` y `surveys.respond.submit`
  (`GET|POST s/r/{token}`), con throttle y `NoStoreResponse`; y `RouteSecurityTest` (las dos listas, con razón: «el
  token del enlace es la credencial y sirve una vez»).
- **Test:** `tests/Feature/Surveys/PersonalLinkTest.php`.

**Interfaces:**
- **Consume:** `SubmitResponse` con `Respondent::roster($invitation)` y la página `surveys/respond`, con
  `askName = false`.
- **Identificada:** guarda `employee_id`; el nombre lo pone el servidor, nunca la persona.

- [ ] **Paso 1: tests que fallan:**
  - **Doble envío (enfoque 2):** dos envíos seguidos con el mismo token dejan una sola fila (anónima o identificada) y
    el segundo ve «Ya contestó».
  - **Estado de la invitación:** cancelada da «No disponible».
  - **Anónima:** la fila lleva la instantánea de la invitación y nada más.
  - **Identificada:** se respalda en el índice único.
  - **Cierre:** «Cerrada» durante la carrera con `CloseApplication` (enfoque 3).
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commit.**

### Task 11: WhatsApp y respaldo por correo

**Archivos:**
- **Crear:**
  - `Listeners/FallBackToMail.php`, copia del de Engagement;
  - la implementación de `Messaging\Contracts\InvitationLinks`, registrada con `InvitationLinks::TAG`;
  - una migración que amplía los CHECK de `messaging_deliveries`: `invitation_type` suma los dos tipos nuevos y
    `source_type` suma `survey_application`.
- **Modificar:**
  - `Messaging/Data/InvitationReference.php`: `SURVEY_INVITATION_ANONYMOUS = 'survey_invitation_anonymous'`,
    `SURVEY_INVITATION_IDENTIFIED = 'survey_invitation_identified'` y `SURVEY_APPLICATION = 'survey_application'`;
  - `Messaging/Support/TemplateRegistry.php`: las dos plantillas y su `forInvitation`;
  - el README de Messaging;
  - `SurveyInvitation`, que agrega el canal `WhatsAppChannel` y `TracksDelivery`.
- **Test:** `tests/Feature/Surveys/WhatsAppInvitationsTest.php` y `FallbackToMailTest.php`.

**Interfaces:**
- **Plantillas** `custom_survey_invite_anonymous_v1` y `custom_survey_invite_identified_v1`, con el botón «Contestar
  ahora» a `surveys.respond.show`, el aviso de privacidad y la baja:
  - anónima: «Hola, buen día. Le escribimos de parte de {{empresa}}. Tiene una encuesta anónima pendiente: nadie verá
    sus respuestas individuales. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal.»;
  - identificada: «Hola, buen día. Le escribimos de parte de {{empresa}}. Tiene una encuesta pendiente. Sus respuestas
    llevan su nombre. Puede contestarla hasta el {{fecha_limite}} y su enlace es personal.»

- [ ] **Paso 1: tests que fallan:**
  - **Plantilla:** el tipo elige la plantilla por modo.
  - **Contenido:** el mensaje no lleva el nombre de la encuesta.
  - **Respaldo:**
    - una entrega que falla para siempre cae a correo y rota el enlace;
    - `TemplateNotApproved` (132001) también cae a correo, porque `fallsBackToMail()` ya lo cubre;
    - sin cuota de correo, nada cambia.
  - **Base de datos:** la fila de `messaging_deliveries` con el tipo nuevo pasa los CHECK.
  - **Tablas de respuestas:** no tienen ninguna columna hacia Messaging.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits.**

### Task 12: Tarjeta en el portal de la persona

**Archivos:**
- **Crear:** la implementación de `WorkerAccess\Contracts\WorkerSection`, con la clave `custom_surveys`, nunca
  `survey`, que ya usa Campaigns.
- **Modificar:** `WorkerAccess/Support/WorkerSections.php` (`ORDER`).
- **Test:** `tests/Feature/Surveys/PortalSectionTest.php`.

**Interfaces:** `for(WorkerIdentity $p): ?WorkerSectionLink` devuelve «Encuestas pendientes (N)», con el enlace a la
primera invitación pendiente (rotándolo si hace falta, como Engagement en su portal), o `null`.

- [ ] **Paso 1: tests que fallan:**
  - la tarjeta aparece solo con una invitación pendiente de una aplicación abierta;
  - desaparece al contestar, al cancelar y al cerrar;
  - no aparece para la empresa sin el módulo;
  - no muestra el nombre de la encuesta.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commit.**

### Task 13: Modo tableta

**Archivos:**
- **Crear:**
  - el artifact de diseño;
  - `Actions/StartKiosk.php` y `Support/Kiosk/KioskPass.php`;
  - `Http/Middleware/ResolveKioskTenant.php`, que copia `Attendance\…\ResolveDeviceTenant` sin importarlo;
  - `Http/Controllers/KioskController.php` y `pages/surveys/kiosk.tsx`.
- **Modificar:**
  - `routes/surveys-respond.php`: `surveys.kiosk.show` y `surveys.kiosk.submit` en `s/k/{tenant:slug}/{application}`,
    con la pila de middleware de `attendance-device.php` (con cookies cifradas y sesión de dispositivo) y
    `NoStoreResponse`; además `tenant.surveys.applications.kiosk` (POST en el panel);
  - `RouteSecurityTest` y `ForbidWhileImpersonating`, si aplica a la ruta del panel.
- **Test:** `tests/Feature/Surveys/KioskTest.php` y `tests/Browser/Surveys/KioskTest.php`.

**Interfaces:**
- **`StartKiosk::handle(Application $a, User $u): KioskPass`**:
  - exige `SurveyAccess::canManage`, `open_link` y la aplicación `scheduled` u `open`;
  - se niega mientras se suplanta a alguien;
  - escribe bitácora y log `surveys.kiosk_started`.
- **Controlador:** cierra la sesión (logout, invalidar, regenerar y borrar la cookie «recordarme» de Fortify) y deja
  la cookie httpOnly cifrada `survey_kiosk` = `{tenant_id, application_id}`. **No guarda vencimiento**: cada petición
  valida contra la aplicación y `SurveyClock`, así que extender el cierre funciona sin tocar la tableta.
- **`KioskPass::from(Request): ?KioskPass`** y **`allows(Application): bool`**.
- **Envío:** cada envío usa `SubmitResponse` con `openAnonymous()` u `openIdentified($name)`.

- [ ] **Paso 1: tests que fallan:**
  - **Sesión:** tras iniciar, `/admin` pide iniciar sesión, y el «recordarme» desaparece.
  - **Alcance de la cookie:** no sirve en otra aplicación ni en otra empresa (404).
  - **Cierre:** al cerrar la aplicación da «Cerrada»; al extenderla sigue funcionando.
  - **Permisos:** un viewer da 403; durante una suplantación, 403.
  - **Navegador:**
    - contestar, ver «Gracias» y, a los `kiosk_reset_seconds`, un formulario vacío;
    - «Atrás» del navegador no muestra la respuesta anterior;
    - sin `localStorage` ni `sessionStorage`, y nada en la URL.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits.**

### Task 14: Página de la aplicación (UI)

**Archivos:**
- **Crear:**
  - el artifact de diseño;
  - `pages/surveys/application.tsx`;
  - `components/surveys/applications/*`: formulario con campos y autocompletado, audiencia, fechas, QR con
    descarga, participación, recordar, extender, cerrar, modo tableta y avisos.
- **Modificar:** el método `show` de `ApplicationController` y la ruta `tenant.surveys.applications.show`.
- **Test:** las props en `PagesTest` y `tests/Browser/Surveys/ApplicationTest.php`.

**Interfaces:**
- **Props:** `{ survey, application: {id, name, entry, status, opensOn, closesOn, fields, minGroup}, participation:
  {invited, answered, byChannel} | {answered} , qrUrl: string|null, can: {manage} }`.
- **Participación de plantilla:** la misma granularidad que la de Engagement, con conteo total y por canal desde
  `DeliverySummary`, con mínimo 5.
- **Participación de enlace abierto:** solo el total de respuestas.
- **Avisos fijos:**
  - enlace abierto: «Con enlace abierto alguien puede contestar más de una vez.»;
  - enlace abierto identificada: «Humetria no verifica el nombre que escriben.»

- [ ] **Paso 1: tests que fallan:**
  - en una anónima, la participación no trae nada por persona;
  - los avisos aparecen según la entrada y el modo;
  - navegador: crear una aplicación con campos y autocompletado, lanzarla y ver el QR;
  - humo.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits.**

### Task 15: Resultados (backend)

**Archivos:**
- **Crear:** `Enums/CutAttribute.php` (`WorkCenter`, `Area`, `TenureBand`) y `Support/Results/{Thresholds,QuestionResult,ResultsBuilder,ApplicationPool}.php`.
- **Test:** `tests/Unit/Surveys/ResultsBuilderTest.php` y `tests/Feature/Surveys/ResultsPrivacyTest.php`.

**Interfaces:**
- **`ResultsBuilder::forApplication(Application $a, ?CutAttribute $cut): list<QuestionResult>`.**
- **`ResultsBuilder::forPool(ApplicationPool $p): list<QuestionResult>`** y **`trend(Survey $s, string $questionKey):
  list<{applicationId, name, closesOn, value|null}>`.**
- **`ApplicationPool::byField(Survey $s, string $fieldKey, string $value): self`.** Una aplicación entra al resultado
  de una pregunta solo si está cerrada, si su pregunta es `comparableWith` la de la última versión y si **esa
  pregunta** cumple por sí sola, en esa aplicación, su `min_group` y sus pisos de tipo. Así, restar dos sumas nunca
  revela una pregunta oculta (enfoque 4).
- **`QuestionResult`:**
  - `{key, type, title, wordingChanged: bool, hidden: bool, base: int|null}`;
  - según el tipo: `options: {label, count, pct}[]`, `favorable: pct` (escala y matriz, respuestas 4 y 5),
    `matrix: {row, distribution[5], favorable}[]` o `recommend: {score, promoters, passives, detractors}`;
  - en los textos, `textCount` (los textos se piden aparte; ver Tarea 16).
- **`Thresholds` en anónima:**
  - resultados solo de aplicaciones cerradas;
  - `SmallGroups::at(min_group)` por pregunta, con base en quien vio la pregunta después de los saltos;
  - un corte a la vez, con supresión complementaria vía `visibleKeys`;
  - el índice desde `min_recommend`; debajo, solo la distribución;
  - los textos desde `min_comments`, solo a nivel aplicación o suma, nunca por corte;
  - nunca el conteo exacto de un grupo oculto.
- **En identificada:** en vivo y sin mínimos.

- [ ] **Paso 1: tests que fallan:**
  - **Mínimo por grupo:** con mínimo 5 y 4 respuestas no se ve nada; con 5, sí.
  - **Saltos:** una sección que vieron 3 de 20 se oculta.
  - **Corte:** el corte por área oculta el grupo chico y el siguiente más chico.
  - **Índice:** con 29 solo hay distribución; con 30, índice.
  - **Textos:** con 9 están ocultos y con 10 visibles; nunca por corte.
  - **Estado:** una anónima abierta no tiene resultados.
  - **Suma:** la suma excluye una aplicación cuya pregunta no llegó al mínimo, aunque la aplicación sí llegara; restar
    A de A+B no revela la sección oculta de B.
  - **Tendencia:** salta la aplicación cuya pregunta cambió de opciones y marca `wordingChanged`.
  - **Aislamiento:** las consultas anónimas nunca tocan `survey_identified_responses` (contar consultas por tabla).
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits.**

### Task 16: Resultados y vista por persona (UI)

**Archivos:**
- **Crear:**
  - el artifact de diseño;
  - `Http/Controllers/{ResultsController,RespondentsController}.php`;
  - `pages/surveys/{results,respondents}.tsx`;
  - `components/surveys/results/*`: barras, distribución apilada, índice, matriz, textos y tendencia.
- **Modificar:**
  - las rutas `tenant.surveys.applications.results`, `tenant.surveys.results` (nivel encuesta, con `?field=&value=`
    para la suma y la tendencia), `tenant.surveys.applications.texts` (JSON paginado por pregunta:
    `?question=&page=`) y `tenant.surveys.applications.respondents`;
  - `resources/js/lib/session-recording.ts` (`UNRECORDED`): agregar `surveys/respondents`;
  - `audit.ts`.
- **Test:** `tests/Feature/Surveys/ResultsPagesTest.php`, `PagesPrivacyTest.php` y los humos.

**Interfaces:**
- **Props de `surveys/results`:** `{ survey, scope: {kind: 'application', application} | {kind: 'pool', field, value,
  applications: {id, name}[]}, cut: CutAttribute|null, questions: QuestionResult[], trend: … , minGroup, minGroupWarning }`.
- **`surveys/respondents`** (solo identificada):
  - `Paginated<{name, submittedAt, answers}>`, buscable;
  - los nombres salen de `Roster::findMany`, sin join, o de `respondent_name`;
  - abrirla escribe bitácora (`surveys.respondents_viewed`).
- **Consultas:** `expectsDatabaseQueryCount(n)` en las dos páginas.

- [ ] **Paso 1: tests que fallan:**
  - **Props anónimas:** ninguna página anónima del módulo trae respuestas individuales. Se recorren todas con 12
    respuestas y 12 textos, como en `Engagement/PagesPrivacyTest`.
  - **Textos:** el JSON de textos los ordena alfabéticamente, nunca por llegada, y respeta el piso.
  - **Vista por persona:**
    - en una anónima da 404;
    - en una identificada pagina, busca y escribe bitácora;
    - sin acceso a la encuesta da 404.
  - **Mínimo 1:** muestra la advertencia y ningún texto promete ocultar.
  - **Humo:** de las dos páginas.
- [ ] **Paso 2–4:** fallan → implementar → pasan. Revisión a cinco anchos. **Paso 5: commits.**

### Task 17: Exportación CSV

**Archivos:**
- **Crear:** `Support/Results/ResultsCsv.php`, que copia la protección contra fórmulas del de Engagement sin
  importarlo, y `Http/Controllers/ExportController.php`.
- **Modificar:** las rutas `tenant.surveys.applications.export` y `tenant.surveys.export` (la suma por campo) y
  `audit.ts`.
- **Test:** `tests/Feature/Surveys/ExportTest.php`.

**Interfaces:**
- **Anónima:** una fila por pregunta y opción, con los mismos ocultamientos de la Tarea 15 y sin textos.
- **Identificada:** una fila por respuesta, con nombre o número de empleado.
- **Bitácora:** las dos escriben `surveys.exported`.

- [ ] **Paso 1: tests que fallan:**
  - el CSV anónimo no trae una fila por respuesta, ni grupos ocultos, ni textos;
  - la exportación anónima nunca consulta `survey_identified_responses`;
  - el identificado trae una fila por respuesta;
  - `=CMD()` sale escapado;
  - sin acceso da 404.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commit.**

### Task 18: Humi con conteos reales

**Archivos:** `Support/SurveysStandingReader.php`; test `tests/Feature/Surveys/SurveysStandingTest.php`.

**Interfaces:** `SurveysStanding::for(int $userId)` cuenta solo lo que `SurveyAccess::visible` deja ver a ese usuario.
Nunca nombres de encuestas, preguntas, respuestas ni personas.

- [ ] **Paso 1: tests que fallan:**
  - un viewer sin encuestas compartidas recibe ceros;
  - el owner recibe todas;
  - nada del resumen trae textos;
  - `ArchitectureTest` le prohíbe a `Assistant` todo lo del módulo fuera del contrato.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commit.**

### Task 19 (condicional): Aviso push

Solo si `Notifications\Enums\PushKind` ya está en `main` al llegar aquí (hoy está sin commit en otra rama). Si no, se
omite y se anota en el PR.

**Archivos:**
- **Crear:** `Surveys/Events/SurveyInvitationsSent.php` (`tenantId`, `applicationId`, `employeeIds`), emitido
  `afterCommit` por `SendInvitations`, y `Notifications/Listeners/NotifySurveyPending.php`.
- **Modificar:**
  - `PushKind` (`survey_pending`);
  - `resources/js/lib/pwa/sw-rules.ts` (`noticeOf`), con el texto «Tiene una encuesta pendiente.»;
  - el aviso de privacidad (su línea) y el README de Notifications.
- **Test:** `tests/Feature/Notifications/SurveyPendingTest.php`.

- [ ] **Paso 1: tests que fallan:**
  - el aviso no lleva contenido de la encuesta;
  - no se manda para la empresa demo ni para alguien sin suscripción.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commit.**

### Task 20: Cierre

**Archivos:**
- `CLAUDE.md`:
  - en «Privacidad», la excepción de la encuesta identificada: solo con permiso, ver por persona y exportar van a la
    bitácora, y las tablas anónimas no tienen llaves;
  - las rutas sin cuenta de `surveys-respond.php`.
- `app/Modules/Surveys/README.md`, con las garantías al estilo de Engagement.
- `scripts/ci-code-changed.sh`, si algún documento nuevo lo lee un test.

- [ ] **Paso 1:** `mutates()` en `AnswerSheet`, `SurveyDefinition`, `Thresholds`, `ApplicationPool`,
  `ResultsBuilder`, `SurveyAccess`, `SurveyClock`, `SubmitResponse`, `LaunchApplication`, `SaveDraft`, `KioskPass` y
  `ResultsCsv`. Las demás clases del módulo también, salvo las que no deciden nada, cada una con su razón (criterio
  de Victor).
- [ ] **Paso 2:** la suite local completa en verde (`composer ci:check`). Mutación local solo si Victor la pide.
- [ ] **Paso 3: commit**, y preguntar a Victor «¿Creo el PR?».

## Fuera de este plan

Queda para después:
- resumen de comentarios con IA;
- aplicaciones programadas en automático;
- ranking y carga de archivos;
- lógica Y/O;
- catálogo de cursos o clientes;
- resultados para el jefe;
- la empresa demo con encuestas;
- recordatorios por WhatsApp.

Victor da de alta en Meta las dos plantillas tras el merge y revisa con su abogado la línea del aviso de privacidad
sobre encuestas identificadas.

## Ajustes del diseño aprobado (2026-11-28)

Victor aprobó el canvas de diseño (https://claude.ai/artifact/Fu5MLTGeuXdLyBCfVYFihQ) tras una ronda de comentarios. Lo que cambia
respecto de las tareas de arriba (las tareas de UI construyen lo que muestra el canvas; si el texto de una tarea choca con el
canvas, manda el canvas):

- **Recomendaciones aceptadas:** la encuesta usa su propia navegación («usted», «Enviar respuestas»), no `FlowNav`; menú
  «Encuestas» en «Escucha a tu gente» con el conteo de aplicaciones abiertas; supresión complementaria en cortes; compartir
  hereda permisos del rol; tarjetas «Abiertas ahora» y pestaña «No contestaron» (solo identificada por plantilla); tableta
  con confirmación y «Gracias» con cuenta regresiva; resultados anónimos solo al cierre; la escala nunca usa colores de
  riesgo (tonos de `primary`).
- **Listas, no tablas, en celular y en columnas angostas:** lista de encuestas (tabla en escritorio, lista en celular),
  aplicaciones de una encuesta, vista por persona (nombre, dos respuestas clave, «Ver respuestas»).
- **Personas esperadas (T6, T14):** `survey_applications.expected_count` (entero ≥ 1, nulo) que se captura al crear la
  aplicación; solo alimenta la barra «23 de 30 esperadas». No toca `min_group` ni nada de privacidad.
- **Indicadores de la aplicación (T14):** dos tarjetas con barra: respuestas contra esperadas y tiempo («Día 2 de 3»). Sin
  gráfica por día u hora en anónimas (no se guarda tiempo). Modo tableta solo en su tarjeta, no en el encabezado.
- **Capa de lectura de resultados:** nueva Task 21 (backend, después de T15) y T16 construye la UI del canvas: resumen de 4
  indicadores, «Lo que dicen los datos», «Qué atender primero» con cuatro cajas, detalle por pregunta, «Cómo se arma este
  reporte».

### Task 21: Hallazgos, indicador principal y matriz de prioridades (backend)

**Archivos:**
- **Crear:** `Support/Results/{Insights,Finding,PriorityMatrix,MainIndicator}.php`, `Enums/FindingType.php`.
- **Modificar:** `Support/Definition/SurveyDefinition.php` y su espejo TS (`mainQuestionKey`: llave de una pregunta
  `recommend`, `scale` o `matrix`; por omisión la primera `recommend`; `goal`: número opcional en la escala de esa pregunta),
  sus fixtures compartidos, `HumetriaTemplates` (la de capacitación trae `mainQuestionKey` y `goal` 50), el FormRequest del
  constructor.
- **Test:** `tests/Unit/Surveys/InsightsTest.php`, `tests/Unit/Surveys/PriorityMatrixTest.php`,
  `tests/Feature/Surveys/InsightsPrivacyTest.php`.

**Interfaces:**
- `MainIndicator::for(Application $a, ?Application $previous): ?{value, goal, status: 'below'|'met'|null, delta}`; `null`
  si la pregunta principal no llega a su piso (índice desde 30).
- `Insights::for(Application $a, ?CutAttribute $cut): list<Finding>` (a lo más 5, ordenados por impacto) y
  `Insights::forPool(ApplicationPool $p)`. `Finding`: `{type: FindingType, impact: 'high'|'medium'|'low', questionKey,
  numbers: array, }`; el texto lo arma el frontend con plantillas es-MX fijas por tipo (nunca texto libre generado).
  Tipos: `strength` (mayor % favorable), `opportunity` (menor), `change` (mayor cambio contra la aplicación anterior
  comparable, ≥ 5 puntos), `gap` (mayor brecha entre dos grupos del corte, ambos ≥ `min_group`, ≥ 5 puntos),
  `distinguishes` (mayor diferencia de % favorable entre promotores y detractores; solo si promotores, pasivos y
  detractores llegan cada uno a `min_group` y el total a `min_recommend`).
- `PriorityMatrix::for(Application|ApplicationPool $scope): ?{average: float, points: list<{questionKey, favorable,
  weight}>}`: `weight` = correlación de Pearson de la pregunta con la pregunta principal sobre las filas anónimas (no hay
  forma de ligar filas a personas: es la misma fila), solo con ≥ `min_recommend` respuestas; cuadrantes relativos al
  promedio de % favorable de la encuesta (Mejorar primero, Cuidar, Vigilar, Secundario) y a la mediana de `weight`.
- Todo pasa por `Thresholds` de T15: nada de una pregunta oculta, de un grupo debajo del mínimo ni de una aplicación
  abierta anónima entra en un hallazgo o en la matriz.

- [ ] **Paso 1: tests que fallan:** cada tipo con su caso y su borde (4.9 vs 5 puntos de cambio; promotores con
  `min_group − 1` → sin `distinguishes`; 29 respuestas → sin matriz; brecha con un grupo debajo del mínimo → no aparece;
  aplicación anónima abierta → nada); la pregunta principal por omisión es la primera `recommend`; `goal` fuera de la
  escala → error de definición en PHP y TS; ninguna consulta anónima toca `survey_identified_responses`.
- [ ] **Paso 2–4:** fallan → implementar → pasan. **Paso 5: commits** por comportamiento.
