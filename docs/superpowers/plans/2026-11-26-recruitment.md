# Reclutamiento e Ingreso: plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que una empresa contrate dentro de Humetria: vacante → página pública → candidatos → entrevista estructurada → oferta → empleado con su expediente de ingreso, sin recapturar nada.

**Architecture:** Dos módulos nuevos, `Recruitment` y `Onboarding`, en `app/Modules`. Hablan con el resto solo por contratos públicos nuevos: `Organization\Contracts\{Hires,Moves,IdentityDocuments}`, `Compensation\Contracts\GradeSalaries`, `Recruitment\Contracts\{RecruitmentStanding,HiredOffers,HiredFiles}` y `Onboarding\Contracts\OnboardingStanding`. Ingreso arranca con `EmployeeCreated`. La IA de apoyo va por `Assistant\Contracts\AiAccess` con agentes que mandan solo números a PostHog.

**Tech Stack:** Laravel 12, Inertia + React (TS strictest), Pest 4 + browser, Postgres, `laravel/ai`, Wayfinder. **Dependencias nuevas aprobadas por Victor:** `smalot/pdfparser`, y se declara `ext-zip` en `composer.json`. Ninguna otra: sin librería de PDF, de calendario, de JWT ni de arrastrar y soltar.

**Spec:** `docs/superpowers/specs/2026-11-26-recruitment-design.md` (aprobado por Victor el 2026-11-26). Investigación y requisitos R1–R26: `docs/superpowers/specs/2026-11-26-recruitment-research.md`.

## Global Constraints

- TDD estricto: primero el test, verlo fallar por la razón correcta; el test no se afloja ni se salta. Un commit = un comportamiento, en verde, a nombre de Victor y sin atribución a Claude. Sin push ni PR hasta que Victor lo pida; **un solo PR** (el dominio propio, §11 del diseño, va después en otro).
- Mientras se trabaja: solo los tests de la tarea (`php artisan test --compact --filter=…`), Pint y PHPStan `max` sin supresiones. TS sin `as`, `!`, `any` ni `@ts-*`. Antes de pedir push: la suite local completa en verde.
- Código, tablas, rutas y enums en inglés; UI en es-MX. El panel tutea; lo que ve el candidato y la persona trabajadora va de «usted».
- Entre módulos solo `Contracts`, `Events`, `Data`. Las excepciones internas no cruzan: un contrato devuelve un resultado (`*Outcome`) con su estado. Clases concretas `final`.
- Toda tabla de negocio con `tenant_id` y `BelongsToCurrentTenant`; cada modelo prueba que la empresa A no lee ni cambia a B, por consulta y por URL (404).
- Listas paginadas y buscadas en el servidor (`paginate()->withQueryString()`, `Paginated<T>`, `SearchesText`), registradas en `tests/{Unit,Feature}/PaginatedListsTest.php`.
- Todo cambio de estado escribe un log `recruitment.*` u `onboarding.*` en pasado, sin CV, respuestas ni nombres. Lo sensible va además a `RecordAudit`.
- Al candidato nunca se le pide edad, sexo, estado civil, foto, salud ni embarazo. A la persona contratada, nunca un certificado de no embarazo ni una prueba de VIH.
- La IA nunca cambia una etapa ni una disposición.
- Correos: en la carpeta `Notifications/` de cada módulo, con la marca de la empresa (`notifications::email` + `CompanySummary`). Su job lleva `tries = 3` y `backoff = [60, 300]`.
- **Design system (regla de `CLAUDE.md` desde #173).**
  - Ninguna pantalla nueva se construye sin su diseño aprobado por Victor (Tarea D). El código replica el diseño con las piezas que nombra, y el PR lo enlaza.
  - Fuentes: `PRODUCT.md`, `DESIGN.md` y `docs/design-system/design-system.md`, en especial «Piezas para armar una pantalla» y «Composición y espacio», con `componentes/*.md`.
  - Piezas obligatorias por caso:
    - `PageHeader` en cada página;
    - `CountTabs` en las listas con vistas, y `SearchField`, `ListToolbar` y `Pagination` en toda lista;
    - `Table` con cabecera `muted`, o `StackedTable` si en el celular cada fila se vuelve tarjeta;
    - `RowMenu` y `BulkBar` para acciones;
    - `FormSheet` para altas y ediciones, y `ConfirmDialog` o `FormDialog` para acciones cortas;
    - `SettingRow` en ajustes, `ChoiceField`, `OptionRows` o `PillChoice` para elegir, y `Combobox` con `serverSource` para listas que crecen;
    - `FileDropZone` para el CV y los documentos;
    - `EmptyState` con siguiente paso, `StatusMessage` (410, enlace vencido, sin acceso) y `Notice` o `PlanLimitNotice` («Tu plan no tiene lugares»);
    - `StageBar` o `ProgressBar` para el avance del expediente;
    - `PrintButton` y `PrintLetterhead` para el contrato.
  - La pantalla de la persona trabajadora usa el marco del portal (`/me`); la página pública de vacantes, el de las páginas públicas sin sesión.
  - Una pieza que usen dos módulos (por ejemplo, la revisión de documentos de Ingreso y la de archivos de Reclutamiento) vive en `components/humetria/`, y entonces se actualizan `DESIGN.md` y `docs/design-system/` y se corre `/design-sync` en el mismo PR.
  - Toda página Inertia nueva tiene su `visitPage()` (claro y oscuro, escritorio y 375 px).
- Humi al corriente en el mismo PR. `docs/normas` nuevas van en `config/humi.php` `regulations`.
- Fechas en UTC (`timestampTz`); se muestran en `config('app.display_timezone')`.

## Review Focus

- **Contratar a alguien cuyo correo ya es de un empleado** (`employees` es único por `(tenant_id, email)`): `Hires` devuelve `email_taken` con el id del empleado y RH ve «Esta persona ya es empleada; regístrala como movimiento interno», no un 500 (Tarea 3).
- **Postularse a una vacante que se cerró con el formulario abierto** en otra pestaña: no se crea nada, se responde con la página «Esta vacante ya se cerró» (410), sin perder lo escrito en el navegador (Tarea 13).
- **La misma persona se postula dos veces a la misma vacante**, con mayúsculas distintas en el correo: una sola postulación; el CV llega como versión nueva y el correo, que solo recibe el dueño del buzón, dice «Ya teníamos su postulación; agregamos el CV que envió» (Tarea 13).
- **Aceptar una oferta con un enlace viejo**: una versión reemplazada, retirada o vencida no se acepta; el candidato ve la vigente o «Esta oferta ya no está disponible» (Tarea 20).
- **Alguien que conoce el correo de otra persona se postula a su nombre**: nunca se sobrescriben el nombre, el teléfono ni el CV vigente del candidato existente. Se guarda una versión nueva del CV junto a la anterior, y la respuesta es idéntica exista o no el correo (Tarea 13).
- **Recontratar a un exempleado**: su correo sigue siendo único entre los inactivos. `Hires` lo reactiva con su puesto nuevo, sin el callejón sin salida «muévelo», porque `Moves` rechaza a los inactivos (Tareas 3 y 21).
- **El CV es un PDF escaneado, protegido con contraseña o corrupto**: se guarda, pero la extracción da «Sin texto legible», la evaluación de la IA no corre y nada responde 500 (Tarea 11).

---

## File Structure

```
app/Modules/Recruitment/
  Contracts/   RecruitmentStanding, HiredOffers, HiredFiles
  Data/        RecruitmentStandingData, HiredOfferData, HiredCvData
  Events/      CandidateHired
  Models/      Vacancy, VacancyOpening, JobCriterion, PipelineTemplate, PipelineStage, Candidate, Application,
               StageTransition, RejectionReason, Source, InterviewKit, KitQuestion, Interview, Scorecard, Offer,
               AiAssessment, CandidateConsent, DataRequest, RecruitmentSettings, Requisition, RequisitionApproval,
               HiringManager, CandidateAccessToken
  Enums/       VacancyStatus, StageType, Disposition, OfferStatus, RequisitionStatus, CriterionVerdict, Recommendation, …
  Actions/     una por caso de uso (ver cada tarea)
  Agents/      VacancyAnalyst, AdWriter, QuestionProposer, OpportunityAnalyst, CandidateAssessor
  Support/     RecruitmentFiles, CvText, CandidateTextCleaner, JobPostingSchema, IcsInvite, JobIndex (+ GoogleJobIndex,
               NullJobIndex), ApplicationTicket, Metrics, EvidencePack, RecruitmentDefaults, …
  Http/        Controllers/{Panel,Public,Portal}, Requests, Middleware
  Jobs/  Listeners/  Notifications/  Providers/RecruitmentServiceProvider.php
app/Modules/Onboarding/  (mismo esqueleto; Contracts/OnboardingStanding)
routes/recruitment.php, recruitment-public.php, recruitment-portal.php, onboarding.php, onboarding-portal.php
resources/js/pages/recruitment/*, pages/onboarding/*, components/recruitment/*, components/onboarding/*
resources/ai/recruitment/*.system.md
docs/normas/reclutamiento/, docs/normas/nmx-r-025/
database/factories/{Recruitment,Onboarding}/, database/seeders/Demo/Stories/{Recruitment,Onboarding}Story.php
```

---

### Task 0: Preparación de la rama

**Files:** `composer.json`, `composer.lock`

- [ ] **Step 1:** `git fetch origin && git rebase origin/main`. La rama solo trae documentos, así que no debe haber conflictos. `config/billing.php` ya no tiene Enterprise en `v2` (#175).
- [ ] **Step 2:** `composer require smalot/pdfparser`. En `require`, agregar `"ext-zip": "*"` junto a `ext-exif` y `ext-gd`. Verificar que `php -m | grep zip` existe en Sail y en la imagen de producción (Dockerfile); si falta, instalarlo en la imagen en esta misma tarea.
- [ ] **Step 3:** `composer worktree:setup`, y luego `php artisan test --compact tests/Unit/ArchitectureTest.php`. Expected: PASS.
- [ ] **Step 4: Commit** `Dependencias de reclutamiento: lector de PDF y extensión zip`.

### Task 1: CURP, RFC y NSS del empleado (`IdentityDocuments`)

**Files:**
- Create: migración `add_identity_documents_to_employees`, `app/Modules/Organization/Contracts/IdentityDocuments.php`, `Data/IdentityDocumentsData.php`, `Data/IdentityOutcome.php`, `Support/EloquentIdentityDocuments.php`, `Support/MexicanIds.php`
- Modify: `Models/Employee.php` (casts), `app/Logging/RedactSensitiveData.php` (bloque «Organización: identidad»: `curp`, `rfc`, `nss`, `curp_hash`, `rfc_hash`, `nss_hash`), `OrganizationServiceProvider` (bind)
- Test: `tests/Feature/Organization/IdentityDocumentsTest.php`, `tests/Unit/Organization/MexicanIdsTest.php`, el test de `RedactSensitiveData`

**Interfaces:**
- Produces: `IdentityDocuments::record(string $employeeId, IdentityDocumentsData $data): IdentityOutcome` y `IdentityDocuments::for(string $employeeId): ?IdentityDocumentsData`.
- Produces: `IdentityDocumentsData(?string $curp, ?string $rfc, ?string $nss)` y `IdentityOutcome(string $status /* 'saved'|'invalid'|'duplicate' */, ?string $field)`.
- Produces: `MexicanIds::validCurp(string): bool`, `validRfc(string): bool`, `validNss(string): bool` (con dígito verificador de Luhn modificado del IMSS), `genderFromCurp(string): ?string` (posición 11: `H` → `male`, `M` → `female`, `X` → `other`).
- Produces: columnas `curp`, `rfc`, `nss` (`text`, nulas, cast `encrypted`) y `curp_hash`, `rfc_hash`, `nss_hash` (`char(64)`, HMAC-sha256 con `app.key` del valor en mayúsculas), cada una con índice único parcial por `(tenant_id, *_hash)` donde no es nulo.

- [ ] **Step 1: Write the failing tests.**
  - `MexicanIdsTest`: CURP válida e inválida (largo, entidad, dígito); RFC de persona física de 13 caracteres; NSS de 11 dígitos con dígito correcto e incorrecto; `genderFromCurp` de `…H…`, `…M…` y `…X…`.
  - `IdentityDocumentsTest`:
    - `record stores encrypted values` (la columna cruda ≠ el valor);
    - `record fills gender from the CURP only when gender is null`;
    - `a CURP already used by another employee of the same company returns duplicate on curp`;
    - `the same CURP in another company is fine`;
    - `invalid NSS returns invalid on nss and saves nothing`;
    - `company B cannot record on an employee of A` (`record` sobre un id ajeno devuelve `invalid` sin tocar nada);
    - `writes organization.identity_recorded without the values`.
  - En el test de `RedactSensitiveData`: las seis llaves salen `[redacted]`.
- [ ] **Step 2: Run** `php artisan test --compact --filter='IdentityDocuments|MexicanIds|RedactSensitiveData'`. Expected: FAIL, la clase no existe.
- [ ] **Step 3: Implement.** Hash con `hash_hmac('sha256', strtoupper(trim($v)), config('app.key'))`. El `duplicate` lo detecta el índice único (`UniqueConstraintViolationException`) dentro de `DB::transaction`, no una consulta previa.
- [ ] **Step 4: Run** el mismo filtro. Expected: PASS. Pint y PHPStan limpios.
- [ ] **Step 5: Commit** `Organización: CURP, RFC y NSS cifrados y únicos por empresa; sexo desde la CURP`.

### Task 2: Contrato público para mover a un empleado (`Moves`)

**Files:**
- Create: `Organization/Contracts/Moves.php`, `Data/PositionChangeData.php`, `Events/EmployeePositionChanged.php`, `Actions/ChangePosition.php`, `Support/ActionMoves.php`
- Test: `tests/Feature/Organization/MovesTest.php`

**Interfaces:**
- Produces: `Moves::move(PositionChangeData $data): void`.
- Produces: `PositionChangeData(string $employeeId, string $jobTitle, ?string $jobCategory, ?string $jobLevel, ?string $workCenterId, ?string $area, CarbonImmutable $effectiveOn)`. Un nulo deja el valor actual.
- Produces: `EmployeePositionChanged(string $tenantId, string $employeeId)` (`ShouldDispatchAfterCommit`), que se dispara siempre. `EmployeeMoved` se sigue disparando solo si cambia el centro.

- [ ] **Step 1: Write the failing tests:**
  - `changes title and grade without touching name, email or manager`;
  - `fires EmployeePositionChanged even when the center stays`;
  - `fires EmployeeMoved only when the center changes`;
  - `an inactive employee cannot be moved` (lanza `ValidationException` en `employeeId`);
  - `writes organization.position_changed and an audit entry`;
  - `another company's employee is not found`.
- [ ] **Step 2: Run** `--filter=MovesTest`. Expected: FAIL.
- [ ] **Step 3: Implement** `ChangePosition::handle(Employee $employee, PositionChangeData $data): void`, con `FindOrCreateJobGrade`, `FindOrCreateArea` y `RecordAudit`. Sin pasar por `UpdateEmployee`.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `Organización: movimiento de puesto por contrato público`.

### Task 3: Contrato público para contratar (`Hires`)

**Files:**
- Create: `Organization/Contracts/Hires.php`, `Data/NewHireData.php`, `Data/HireOutcome.php`, `Support/ActionHires.php`
- Test: `tests/Feature/Organization/HiresTest.php`

**Interfaces:**
- Produces: `Hires::hire(NewHireData $data): HireOutcome`.
- Produces: `NewHireData(string $name, string $email, ?string $mobile, string $workCenterId, ?string $area, string $jobTitle, ?string $jobCategory, ?string $jobLevel, CarbonImmutable $hiredOn, ?string $managerId)`.
- Produces: `HireOutcome(string $status /* 'hired'|'rehired'|'no_seats'|'email_taken' */, ?string $employeeId)`.
  - Si el correo es de un empleado **inactivo**, lo reactiva con `ReactivateEmployee`, que ya existe y dispara `EmployeeReactivated`; luego le aplica el puesto nuevo con `ChangePosition` y devuelve `rehired`.
  - `email_taken` queda solo para un empleado **activo**, y lleva su `employeeId`.

- [ ] **Step 1: Write the failing tests:**
  - `hire creates the employee, reserves a seat and fires EmployeeCreated with the center`;
  - `gender and staff group stay null`;
  - `returns no_seats when the plan is full and creates nothing`;
  - `returns email_taken with the existing id when that employee is active, case-insensitive`;
  - `rehires an inactive employee with the same email: reactivated, new position, seat reserved, EmployeeReactivated fired`;
  - `an inactive work center is rejected` (`ValidationException` en `workCenterId`).
- [ ] **Step 2: Run** `--filter=HiresTest`. Expected: FAIL.
- [ ] **Step 3: Implement.** `ActionHires` arma `EmployeeData` con los enums internos y llama a `CreateEmployee::handle`. Convierte en `no_seats` la `ValidationException` de asientos (campo `seats`). El correo se busca antes con `Roster::idsByEmail`.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `Organización: contratar por contrato público, sin excepciones que crucen módulos`.

### Task 4: Salario vigente por nivel (`GradeSalaries`)

**Files:**
- Create: `Compensation/Contracts/GradeSalaries.php`, `Data/GradeSalaryData.php`, `Support/EloquentGradeSalaries.php`
- Modify: `tests/Unit/ArchitectureTest.php` (regla: `App\Modules\Assistant` no usa `App\Modules\Compensation\Contracts\GradeSalaries`)
- Test: `tests/Feature/Compensation/GradeSalariesTest.php`

**Interfaces:**
- Produces: `GradeSalaries::current(string $category, string $level): ?GradeSalaryData` y `GradeSalaryData(int $dailySalaryCents, CarbonImmutable $effectiveFrom)`.
- Produces: `JobGrades::findByName(string $category, string $level): ?JobGradeData` (Organización).

- [ ] **Step 1: Write the failing tests:**
  - `returns the latest effective salary not in the future`;
  - `matches category and level case-insensitively`;
  - `null when the grade has no salary or does not exist`;
  - `null for another company's grade`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** `job_grades` es de Organización y no se hace join a ella. Se agrega a `Organization\Contracts\JobGrades` el método `findByName(string $category, string $level): ?JobGradeData`, que no crea nada, con su test en el de `JobGrades`. `EloquentGradeSalaries` lo llama y filtra `grade_salaries` por `job_grade_id` y `effective_from <= today`.
- [ ] **Step 4: Run.** Expected: PASS. También pasa la regla nueva de `ArchitectureTest`.
- [ ] **Step 5: Commit** `Compensación: salario vigente por nivel para otros módulos`.

### Task 5: Módulo Reclutamiento: modelo de datos, registro y Humi

`ModuleCoverageTest` falla en cuanto existe `app/Modules/Recruitment`, así que esta tarea trae también el lector de Humi.

**Files:**
- Create: migraciones de todas las tablas de §6.1 del diseño, en el orden de sus llaves foráneas. Además, `hiring_managers` (`employee_id` único por tenant, `enabled_by`, `enabled_at`) y `candidate_access_tokens` (§Task 14).
- Create: modelos, enums y factories (`database/factories/Recruitment/*`, `#[UseFactory]`); `Providers/RecruitmentServiceProvider.php`, registrado en `bootstrap/providers.php`.
- Create: `Contracts/RecruitmentStanding.php`, `Data/RecruitmentStandingData.php`, `Support/EloquentRecruitmentStanding.php`, `app/Modules/Assistant/Support/Readers/RecruitmentReader.php`.
- Modify: `Tenancy/Enums/Module.php` (caso `Recruitment = 'recruitment'`, «Reclutamiento»); `config/billing.php` v2 (`recruitment` en `jornada`, `cumplimiento` e `integral`; no en `sindicato`, porque la cuenta sindical solo ve compensación); `AssistantServiceProvider` (lector, módulo `recruitment`, permiso `view-recruitment`); `GetComplianceOverview::description()`.
- Test: `tests/Feature/Recruitment/RecruitmentModelsTest.php`, `RecruitmentStandingTest.php`, `tests/Feature/Assistant/RecruitmentReaderTest.php`; los existentes `TenantScopedModelsTest`, `ModuleCoverageTest` y `ArchitectureTest`.

**Interfaces:**
- Produces, enums (`Recruitment\Enums`):
  - `VacancyStatus`: `draft`, `open`, `paused`, `closed`.
  - `StageType`: `applied`, `screening`, `interview`, `assessment`, `offer`, `hired`.
  - `Disposition`: `active`, `rejected`, `withdrawn`, `hired`.
  - `OfferStatus`: `draft`, `pending_approval`, `approved`, `sent`, `accepted`, `declined`, `withdrawn`, `superseded`.
  - `RequisitionStatus`: `pending`, `approved`, `rejected`, `withdrawn`.
  - `VacancyOrigin`: `hr`, `requisition`.
  - `VacancyAudience`: `external`, `internal`, `both`.
  - `WorkMode`: `onsite`, `hybrid`, `remote`.
  - `EmploymentType`: el catálogo de Google (`FULL_TIME`, `PART_TIME`, `CONTRACTOR`, `TEMPORARY`, `INTERN`, `PER_DIEM`, `OTHER`).
  - `CriterionKind`: `required`, `preferred`.
  - `CriterionVerdict`: `meets`, `partial`, `does_not_meet`, `no_data`.
  - `Recommendation`: `strong_no`, `no`, `yes`, `strong_yes`.
  - `ConsentPurpose`: `process`, `talent_pool`, `ai_assessment_notice`.
  - `DataRequestType`: `access`, `rectification`, `cancellation`, `opposition`.
  - `QuestionType`: `text`, `yes_no`, `choice`, `file`.
- Produces, integridad en la base:
  - `candidates` único por `(tenant_id, lower(email))`; `applications` único por `(candidate_id, vacancy_id)`.
  - `candidate_files` (archivos por candidato, con su versión): el CV vigente es el más reciente; no se borra ninguno al llegar otro.
  - `stage_transitions` lleva su propio `vacancy_id`, `from_type`, `to_type` (`StageType`), `source_id` y `occurred_at`, para que las métricas no dependan de que exista la postulación. Es de solo inserción con un trigger de Postgres, con **una única excepción**: un UPDATE que solo pone `application_id` en NULL. La llave foránea es `ON DELETE SET NULL`.
  - `pipeline_stages` con un `applied` y un `hired` exactos por plantilla.
  - `vacancies.slug` único por tenant.
  - `check` en cada columna de enum; `applications.employee_id` nulo (postulación interna).
  - `vacancy_openings.filled_by_application_id` nulo.
- Produces: `RecruitmentStanding::current(): RecruitmentStandingData`, con `RecruitmentStandingData(int $openVacancies, array<string,int> $applicationsByStage, int $pendingRequisitions, int $offersAwaitingAnswer, int $dataRequestsDueSoon)`. `dataRequestsDueSoon` cuenta los ARCO con 5 días o menos para vencer.

- [ ] **Step 1: Write the failing tests:**
  - `RecruitmentModelsTest`: por cada modelo con tenant, la empresa A no lee el de B. Además: `stage_transitions rejects delete and any update except nulling application_id`; `deleting an application keeps its transitions with application_id null`; `a candidate email is unique per company case-insensitively`; `one application per candidate and vacancy`.
  - `RecruitmentStandingTest`: los cinco conteos con datos de dos empresas; solo cuenta la actual.
  - `RecruitmentReaderTest`: con el módulo apagado no aparece; sin vacantes, el estado dice «Sin vacantes abiertas»; con datos, un resumen de conteos y nunca nombres.
- [ ] **Step 2: Run** `--filter='RecruitmentModels|RecruitmentStanding|RecruitmentReader|TenantScopedModels|ModuleCoverage'`. Expected: FAIL.
- [ ] **Step 3: Implement** migraciones, modelos, enums, factories, el contrato y el lector. Agregar `recruitment` a `ModuleRoutes` con `['tenant.recruitment.*']`, aunque aún no haya rutas. **Antes de agregar el caso a `Module`**, revisar lo que recorre `Module::cases()`: `SyncCompanyModules`, `ModuleStates`, `ModuleGatesTest`, `CompanyModulesTest`, `SubscriptionModulesTest`, `ComplianceOverviewToolTest` y `tests/Feature/Demo/Sections/foundation.php`. También `ToolPages`/`ToolContent`: si un caso exige su página pública de herramienta, se agrega una exención con su razón («la página de la herramienta llega con el lanzamiento comercial»). Se ajusta cada uno en esta tarea.
- [ ] **Step 4: Run** el mismo filtro y `tests/Unit/ArchitectureTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `Reclutamiento: modelo de datos, módulo por plan y Humi cuenta vacantes`.

### Task 6: Permisos, áreas y rol plantilla «Reclutamiento»

**Files:**
- Create: migración `add_recruitment_permissions`, con el patrón de `2026_12_20_100000_add_vacations_permissions.php`:
  - `view-recruitment` → owner, hr, viewer, recruiter;
  - `manage-vacancies`, `review-candidates`, `approve-requisitions` y `approve-offers` → owner, hr, recruiter;
  - `manage-recruitment-settings` y `manage-candidate-privacy` → owner, hr.
- Modify: `Tenancy/Enums/TenantRole.php` (caso `Recruiter = 'recruiter'`, etiqueta «Reclutamiento»), con su fila en `roles` en la misma migración.
- Modify: `PermissionCatalog` (7 entradas con `requiresModule: Module::Recruitment`; `review-candidates` y `manage-candidate-privacy` con `sensitive: true`).
- Modify: `RoutePermissions` (las exactas primero):
  - `tenant.recruitment.vacancies.index|show` y `tenant.recruitment.metrics` → `view-recruitment`;
  - `tenant.recruitment.candidates.*` y `tenant.recruitment.applications.*` → `review-candidates`;
  - `tenant.recruitment.requisitions.decide` → `approve-requisitions`;
  - `tenant.recruitment.offers.approve` → `approve-offers`;
  - `tenant.recruitment.settings.*` → `manage-recruitment-settings`;
  - `tenant.recruitment.privacy.*` → `manage-candidate-privacy`;
  - `tenant.recruitment.*` → `manage-vacancies`.
- Modify: `PermissionAreas` (área `recruitment` con `ladder('Reclutamiento','recruitment')` + extras `review-candidates`, `approve-requisitions`, `approve-offers`, `manage-recruitment-settings`, `manage-candidate-privacy`), `tests/Fixtures/permissions/areas.json`, `resources/js/lib/permission-areas-data.ts` y `app/Modules/Tenancy/README.md`.
- Test: los existentes `PermissionCatalogTest`, `TemplateAccessUnchangedTest` y el de áreas; nuevo `tests/Feature/Recruitment/RecruitmentPermissionsTest.php`.

- [ ] **Step 1: Write the failing test** `RecruitmentPermissionsTest`:
  - `the recruiter template has exactly these permissions`;
  - `viewer can view but not manage`;
  - `a union account cannot be granted recruitment permissions`;
  - `area scoping limits a recruiter to vacancies of their areas` (con `PermissionAreas`).
- [ ] **Step 2: Run** `--filter='RecruitmentPermissions|PermissionCatalog|TemplateAccess|PermissionAreas'`. Expected: FAIL.
- [ ] **Step 3: Implement.** `TemplateAccessUnchangedTest` compara las rutas que abre cada plantilla. El módulo nuevo es un cambio de comportamiento que pidió Victor, así que a la lista esperada de owner, hr y viewer se le **agregan** las rutas `tenant.recruitment.*` que les toca, sin tocar ninguna entrada existente; el rol `recruiter` entra con su lista. Si algún `match` sobre `TenantRole` es exhaustivo, se le agrega el caso.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `Reclutamiento: permisos, áreas y rol plantilla`.

### Task D: Diseño de las pantallas, aprobado por Victor

**Orden de ejecución:** las Tareas 0–6, 10 y 11 no tienen pantallas y van primero. Esta tarea va después de ellas y antes de la 7. Ninguna tarea con pantallas empieza sin su diseño aprobado.

**Files:** el diseño vive en Claude Design, con el design system «Humetría» (`/design-sync` antes de empezar, para que esté al día con el código). Su enlace va en `docs/superpowers/specs/2026-11-26-recruitment-design.md` §13 «Diseño de pantallas».

- [ ] **Step 1:** Por cada pantalla, nombrar la pantalla existente más parecida y las piezas de la tabla «Piezas para armar una pantalla» que usará:
  - **Panel:**
    - Vacantes (parte de `leave/requests`);
    - Vacante con pipeline (nueva: columnas por etapa sin arrastrar; a 375 px, pestañas por etapa);
    - Edición de vacante (secciones en `FormSheet` o página);
    - Candidato (parte de la ficha del empleado);
    - Requisiciones;
    - Ofertas;
    - Métricas (parte del panel de inicio y sus gráficas);
    - Ajustes (`SettingRow`);
    - Privacidad;
    - Ingresos;
    - Expediente;
    - Contrato para imprimir (parte de `seating/dossier`).
  - **Portal:**
    - Contratación del jefe;
    - Candidato y scorecard en el portal;
    - Vacantes internas;
    - Mi ingreso, con documentos, identidad y acuse del contrato.
  - **Públicas:**
    - Empleos;
    - Vacante con formulario;
    - Estado del candidato con su oferta;
    - Enlace vencido.
- [ ] **Step 2:** Diseñar en Claude Design cada pantalla en claro y oscuro, escritorio y 375 px, con estados: vacío, con datos, error y bloqueo (sin prueba reciente, módulo apagado, vacante cerrada, plan sin lugares).
- [ ] **Step 3:** Pasarle `/impeccable critique` a cada diseño y corregir.
- [ ] **Step 4:** Entregar los enlaces a Victor y **esperar su aprobación**. Sus cambios se aplican al diseño, no al código.
- [ ] **Step 5:** Anotar el enlace del diseño aprobado en §13 del diseño y en cada tarea con pantallas. Commit `Reclutamiento e Ingreso: diseño de pantallas aprobado`.

### Task 7: Ajustes y catálogos con valores de arranque

**Files:**
- Create:
  - `Recruitment/Support/RecruitmentDefaults.php`;
  - `Actions/{EnsureRecruitmentDefaults,UpdateRecruitmentSettings,SaveCatalogEntry,ArchiveCatalogEntry,SavePipelineTemplate}.php`;
  - `Http/Controllers/Panel/SettingsController.php` y sus Requests;
  - `routes/recruitment.php`, incluido desde `routes/company.php`.
- Create: `resources/js/pages/recruitment/settings.tsx` y `components/recruitment/settings-*.tsx`.
- Test: `tests/Feature/Recruitment/RecruitmentSettingsTest.php`, `tests/Browser/RecruitmentSettingsTest.php`; agregar las rutas a `FormRequestAuthorizationTest`.

**Interfaces:**
- Produces: `EnsureRecruitmentDefaults::handle(): RecruitmentSettings`, idempotente. Se llama al entrar a cualquier pantalla del módulo y siembra lo que falta.
- Produces, valores de arranque **[decididos en este plan; Victor los revisa en el PR]**:
  - `retention_months = 6`, `talent_pool_months = 24`, `block_days = 30`;
  - `rejection_delay_hours = 24`;
  - `offers_always_need_approval = false`;
  - `ai_enabled = true`, que solo cuenta si `AiAccess::available()`;
  - `privacy_notice`: plantilla es-MX con los elementos del art. 15 LFPDPPP 2025 (investigación §3.7) y los datos de la empresa;
  - `non_discrimination_statement`: texto fijo de §6.6 (R6).
- Motivos de rechazo:
  - No cumple requisitos indispensables
  - Experiencia insuficiente
  - Expectativa salarial fuera de rango
  - Eligió a otra persona
  - El candidato no respondió
  - No se presentó a la entrevista
  - El candidato declinó
  - Vacante cancelada
- Fuentes:
  - Página de empleos
  - Recomendación de empleado
  - OCC Mundial
  - Computrabajo
  - Indeed
  - LinkedIn
  - Redes sociales
  - Bolsa de universidad
  - Candidato interno
  - Agencia
  - Otra
- Plantilla de pipeline «Estándar»: Postulación (`applied`) → Filtro (`screening`) → Entrevista con RH (`interview`) → Entrevista con el área (`interview`) → Evaluación (`assessment`) → Oferta (`offer`) → Contratado (`hired`).
- Las plantillas de correo se editan por tipo: `received`, `stage_changed`, `interview`, `rejected`, `offer`, `talent_pool_renewal`, `data_request_answered`. Admiten las variables `{{candidato}}`, `{{vacante}}` y `{{empresa}}`; cualquier otra variable se rechaza al guardar.

- [ ] **Step 1: Write the failing tests:**
  - `first visit seeds defaults once`: dos visitas, mismo número de filas;
  - `retention between 1 and 60 months`;
  - `talent pool between 6 and 60 months`;
  - `a pipeline template must keep exactly one applied and one hired stage, first and last`;
  - `archiving a reason in use keeps history`;
  - `an unknown template variable is rejected`;
  - `viewer gets 403 before validation`;
  - `company B cannot edit A's catalog (404)`;
  - `writes recruitment.settings_updated`.
  - Browser: `recruitment/settings` en los cuatro aspectos.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** La pantalla parte de los ajustes de Vacaciones (`pages/leave/settings*`), con pestañas por sección.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `Reclutamiento: ajustes, catálogos y plantilla de pipeline con valores de arranque`.

### Task 8: Vacantes en el panel

**Files:**
- Create:
  - `Actions/{CreateVacancy,UpdateVacancy,SaveCriteria,SaveVacancyQuestions,SetVacancyTeam,OpenVacancy,PauseVacancy,CloseVacancy}.php`;
  - `Http/Controllers/Panel/VacancyController.php` y sus Requests;
  - `pages/recruitment/vacancies.tsx`, `vacancy-edit.tsx` y sus componentes.
- Test: `tests/Feature/Recruitment/VacanciesTest.php`, `tests/Browser/RecruitmentVacanciesTest.php`; entradas en `PaginatedListsTest` y `FormRequestAuthorizationTest`.

**Interfaces:**
- Consumes: `JobGrades::findOrCreate`, `WorkCenters::findActive`, `GradeSalaries::current` (Tarea 4) y `CompanyModules::enabled($tenantId, 'compensation')`.
- Produces: `CreateVacancy::handle(VacancyData $data, int $by): Vacancy`. Copia las etapas de la plantilla elegida y crea `openings_count` filas en `vacancy_openings`.
- Produces: `CloseVacancy::handle(Vacancy $v, string $reason, int $by): void`. Despacha `NotifyClosedApplications` y `JobIndex::removed` (Tarea 12).
- Produces: `VacancyData`, interno, con `title, jobCategory, jobLevel, workCenterId, area, workMode, employmentType, salaryMinCents, salaryMaxCents, salaryUnit ('MONTH'|'DAY'|'HOUR'), description, audience, openingsCount, pipelineTemplateId, hiringManagerEmployeeId, interviewerIds, aiEnabled`.
- **Ampliación [Victor, 2026-11-27, diseño público aprobado]:** `VacancyData` suma `schedule` (texto: horario o turno), `contractType` y `probationDays` (los mismos valores que `offers`), `dailyTasks` (lista de hasta 10 textos), `benefits` (lista de hasta 12 textos), `reportsTo` (texto: puesto, nunca un nombre) y `teamSize` (entero opcional), y `extraSteps` (pasos propios del proceso, texto + plazo). Migración nueva que agrega esas columnas a `vacancies` (listas en `jsonb`, todas opcionales). La página pública oculta cada sección vacía.

- [ ] **Step 1: Write the failing tests:**
  - `lists vacancies paginated with tabs Abiertas/Borradores/Cerradas and their counts`;
  - `search by title`;
  - `per-stage counts come in one query` (`expectsDatabaseQueryCount`);
  - `a vacancy cannot open without at least one required criterion and a salary range` (R4);
  - `the range is prefilled from GradeSalaries when Compensation is on and editable when it is off`;
  - `a vacancy from an approved requisition cannot change level, openings or range`;
  - `closing writes recruitment.vacancy_closed and an audit entry`;
  - `an area-scoped recruiter only sees vacancies of their areas`;
  - `B gets 404 on A's vacancy`;
  - `day-to-day tasks and benefits are capped and trimmed, and empty items are dropped`.
  - Browser: lista y edición en los cuatro aspectos.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** La lista parte de `pages/leave/requests.tsx` (`CountTabs`, `PageHeader`, `Pagination`). El formulario va por secciones: Puesto, Salario, Perfil y criterios, Preguntas, Equipo, Publicación. El slug sale del título y, si choca, se le agrega un número.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `Reclutamiento: vacantes con criterios, rango y equipo`.

### Task 9: Requisiciones: aprobación en el panel

**Files:**
- Create:
  - `Actions/{RequestRequisition,DecideRequisition,WithdrawRequisition}.php`;
  - `Http/Controllers/Panel/RequisitionController.php`;
  - `Notifications/RequisitionDecided.php` y su job;
  - `pages/recruitment/requisitions.tsx`.
- Test: `tests/Feature/Recruitment/RequisitionsTest.php`, `tests/Browser/RecruitmentRequisitionsTest.php`

**Interfaces:**
- Produces: `RequestRequisition::handle(RequisitionData $d, string $requestedByEmployeeId): Requisition`. Lo usa el portal en la Tarea 18.
- Produces: `DecideRequisition::handle(Requisition $r, bool $approve, ?string $note, int $by): ?Vacancy`. Al aprobar, crea la vacante en `draft` con `origin = requisition` y deja bloqueados nivel, plazas y rango. Guarda un paso en `requisition_approvals`.

- [ ] **Step 1: Write the failing tests:**
  - `approving creates a draft vacancy with the requisition locks`;
  - `rejecting needs a note`;
  - `deciding twice is refused`;
  - `only approve-requisitions may decide, area-scoped`;
  - `the requesting manager gets an email with the decision`;
  - `audit entry on each decision`;
  - `B cannot decide A's (404)`.
- [ ] **Step 2–4:** run / implement / run, con el mismo ciclo y `--filter=Requisitions`.
- [ ] **Step 5: Commit** `Reclutamiento: requisiciones con aprobación de RH en un paso`.

### Task 10: Archivos de candidatos

**Files:**
- Create: `Recruitment/Support/RecruitmentFiles.php`, que copia `Disclosure/Support/DisclosureFiles.php` con un `EvidenceStore` propio que admite PDF y DOCX.
- Modify: `config/filesystems.php` (`'recruitment_files' => env('RECRUITMENT_FILES_DISK', 'local')`, privado); `config/billing.php` `storage_disks`; `.env.example`.
- Test: `tests/Feature/Recruitment/RecruitmentFilesTest.php`

**Interfaces:**
- Produces: `RecruitmentFiles::put(UploadedFile $file, string $tenantId, string $kind /* 'cv'|'attachment'|'offer_letter' */): StoredFile`, que pasa por `StorageGuard::admit` en la ruta `recruitment/{tenant}/{kind}/{uuid}.{ext}`.
- Produces también: `stream(string $path, string $downloadName): StreamedResponse`, `delete(string $path): void` y `read(string $path): string`.
- El tipo se valida por contenido: PDF por la firma `%PDF-`; DOCX como ZIP con `[Content_Types].xml` y `word/document.xml`. Máximo 10 MB. Nunca se sirve en línea: siempre `attachment`.

- [ ] **Step 1: Write the failing tests:**
  - `accepts a PDF and a DOCX`;
  - `rejects an EXE renamed .pdf`;
  - `rejects a ZIP that is not a DOCX`;
  - `rejects over 10 MB`;
  - `counts against the storage quota and releases on delete`;
  - `stream forces download`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: archivos privados de candidatos con cuota`.

### Task 11: Texto del CV y limpieza antes de la IA

**Files:**
- Create: `Recruitment/Support/CvText.php`, `Support/CandidateTextCleaner.php`
- Test: `tests/Unit/Recruitment/CvTextTest.php` (fixtures en `tests/Fixtures/recruitment/`: `cv.pdf`, `cv.docx`, `scanned.pdf` sin capa de texto, `locked.pdf`, `broken.pdf`), `tests/Unit/Recruitment/CandidateTextCleanerTest.php`

**Interfaces:**
- Produces: `CvText::extract(string $bytes, string $mime): ?string`. Devuelve `null` si no hay texto legible, que es el caso de menos de 200 caracteres alfanuméricos. Nunca lanza.
- Produces: `CandidateTextCleaner::clean(string $text, string $candidateName): string`. Aplica `AiAccess::redact()` y además quita:
  - el nombre completo y cada parte de 3 letras o más, sin importar acentos ni mayúsculas, como `[nombre]`;
  - las fechas con día, mes y año en formatos numéricos y en español («3 de mayo de 1990»), como `[fecha]`;
  - las edades explícitas («35 años», «edad: 35»), como `[edad]`;
  - las líneas que empiezan con «Estado civil», «Sexo», «Nacionalidad», «Religión» o «Fecha de nacimiento», como `[dato personal]`.

- [ ] **Step 1: Write the failing tests:**
  - `extracts text from the PDF and the DOCX fixtures`;
  - `scanned, locked and broken PDFs return null without throwing`;
  - `removes the known name in every variant` (`José Pérez`, `JOSE PEREZ`, `Pérez`);
  - `removes birth dates and ages but keeps employment years` («2018 – 2022» se queda);
  - `removes the personal-attribute lines`;
  - `the cleaned text has no email, phone, CURP or RFC`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS). DOCX: `ZipArchive` lee `word/document.xml`; `strip_tags` después de convertir `</w:p>` en saltos de línea.
- [ ] **Step 5: Commit** `Reclutamiento: texto del CV y limpieza de datos personales antes de la IA`.

### Task 12a: Contenido de la página de empleos [Victor, 2026-11-27]

Lo pide el diseño público aprobado (Tarea D, revisión de Victor). Va antes de la Tarea 12, que lo muestra.

**Files:**
- Create: migración `careers_pages` (una por tenant) y `careers_page_photos`; `careers_locations` (una por centro de trabajo que la empresa quiera mostrar: `work_center_id`, `public_address`, `how_to_get_there`, `photo_path` nulo); `Models/{CareersPage,CareersPagePhoto,CareersLocation}`; `Actions/{SaveCareersPage,AddCareersPhoto,RemoveCareersPhoto,SaveCareersLocation}.php`; `Support/CareersImages.php`; la pestaña «Página de empleos» en `pages/recruitment/settings.tsx` con sus componentes.
- Test: `tests/Feature/Recruitment/CareersPageContentTest.php`; las tablas en `TenantScopedModelsTest`.

**Interfaces:**
- `careers_pages`: `headline` (≤ 90), `pitch` (≤ 600), `facts` jsonb (hasta 3 `{value,label}`), `values` jsonb (hasta 4 `{icon,title,text}`, `icon` de una lista cerrada), `benefits` jsonb (hasta 12 textos), `steps` jsonb (hasta 6 `{title,time}`; por omisión los 4 del diseño), `testimonials` jsonb (hasta 3 `{text,name,role,tenure,consent_at}`; sin `consent_at` no se publica), `cover_path` nulo.
- La foto del centro vive en Recruitment (`careers_locations`), no en Tenancy: es contenido de la página de empleos y así no se toca otro módulo.
- `CareersImages::put(UploadedFile, tenantId, kind)`: JPG, PNG o WebP por contenido, máx. 5 MB, se recodifica con GD a WebP de ancho ≤ 2000 px (quita metadatos, como `EvidenceStore`), disco público propio `careers_images` porque la página es pública y sin sesión; cuenta en `StorageGuard`. Hasta 6 fotos de equipo, cada una con pie (≤ 120).
- Cada sección de la página pública se oculta si está vacía; una empresa sin contenido ve una página sencilla con su marca, sus vacantes y el proceso por omisión. Ajustes muestra cuánto falta («3 de 7 secciones con contenido»).

- [ ] **Step 1: Write the failing tests:**
  - `an image is re-encoded to webp without exif`;
  - `a pdf renamed to jpg is refused`;
  - `more than 6 team photos is refused`;
  - `a testimonial without consent is saved but not published`;
  - `removing a photo deletes the file and releases storage`;
  - `B cannot change A's careers page (404)`;
  - `viewer gets 403 before validation`;
  - `writes recruitment.careers_page_updated`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: contenido e imágenes de la página de empleos`.

### Task 12: Página pública de vacantes, JSON-LD e Indexing API

**Files:**
- Create:
  - `routes/recruitment-public.php`, requerido desde `web.php` con el mismo `withoutMiddleware` y middleware que `routes/complaints-public.php`;
  - `Http/Controllers/Public/CareersController.php`;
  - `Support/JobPostingSchema.php`;
  - `Support/JobIndex.php` (interfaz), `Support/GoogleJobIndex.php`, `Support/NullJobIndex.php`;
  - `Jobs/NotifyJobIndex.php`;
  - `config/recruitment.php` (`google_indexing.credentials_json` desde `RECRUITMENT_GOOGLE_INDEXING_CREDENTIALS`, nulo por omisión; `rate_limits`);
  - `pages/recruitment/public/careers.tsx`, `public/vacancy.tsx`.
- Modify:
  - `App\Http\IndexablePages` (`careers.index` y `careers.show` en `WITH_PARAMETERS`);
  - `App\Http\SsrPages` (`careers.index` → `recruitment/public/careers`, `careers.show` → `recruitment/public/vacancy`);
  - `RouteSecurityTest` (los dos `GET`, con su razón: «Página pública de vacantes de la empresa, sin sesión ni datos personales»);
  - `.env.example`.
- Test: `tests/Feature/Recruitment/CareersPageTest.php`, `tests/Unit/Recruitment/JobPostingSchemaTest.php`, `tests/Feature/Recruitment/JobIndexTest.php`, `tests/Browser/RecruitmentCareersTest.php`; los existentes `IndexablePagesTest` y `SsrPagesTest`.

**Interfaces:**
- Rutas: `GET empleos/{company}` → `careers.index`, `GET empleos/{company}/{vacancy}` → `careers.show`, con `{company}` = slug del tenant y `{vacancy}` = slug de la vacante. Throttle `careers-view` por `AddressKey`. La resolución del tenant va en un solo lugar (`Http/Middleware/ResolveCareersTenant`) para que el PR de dominio propio la cambie a host.
- Produces: `JobPostingSchema::for(Vacancy $v, CompanySummary $c): array`, con las requeridas de Google (`title`, `description`, `datePosted`, `hiringOrganization`, `jobLocation`) y las recomendadas (`validThrough`, `employmentType`, `baseSalary` con `QuantitativeValue` y `unitText`, `identifier`, `directApply: true`, `jobLocationType: TELECOMMUTE` + `applicantLocationRequirements` si es remota).
- Produces: `JobIndex::published(string $url): void` y `JobIndex::removed(string $url): void`. `GoogleJobIndex` firma un JWT RS256 con `openssl_sign` (sin librería), cambia el JWT por un token en `oauth2.googleapis.com/token` y llama a `indexing.googleapis.com/v3/urlNotifications:publish` con `URL_UPDATED` o `URL_DELETED`. Se enlaza `NullJobIndex` si no hay credenciales.

- [ ] **Step 1: Write the failing tests:**
  - `lists only open vacancies of that company with audience external or both`;
  - `a closed, paused or draft vacancy answers 410 with a friendly page`;
  - `unknown company 404`;
  - `a company without Recruitment, or with it stopped, gets 404 on the list, the vacancy, the apply POST and the status link` (`CompanySummary::stopped('recruitment')`, en `ResolveCareersTenant`);
  - `no session cookie is set`;
  - `X-Robots-Tag allows indexing in production only`;
  - `the page shows the non-discrimination statement and the salary range`;
  - `JSON-LD has every required property and baseSalary`, validado en `JobPostingSchemaTest` con un caso remoto;
  - `Open Graph title and description`;
  - `copy-ad text has no HTML`;
  - `opening a vacancy queues URL_UPDATED and closing queues URL_DELETED` (`Http::fake`, con la llamada y el cuerpo afirmados);
  - `without credentials nothing is sent`;
  - `a Google error is logged as recruitment.job_index_failed and retried, never shown to HR`.
  - Browser: las dos páginas en los cuatro aspectos, sin errores de CSP, con axe.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS). La marca sale de `CompanySummary` (logo y `brandColor`); el header y el pie vienen de la página pública de denuncias. El contenido sale de la Tarea 12a y cada sección vacía se oculta; test `empty sections are not rendered and no placeholder ever reaches the public page`.
- [ ] **Step 5: Commit** `Reclutamiento: página pública de vacantes para Google for Jobs`.

### Task 13: Postulación pública

**Files:**
- Create:
  - `Support/ApplicationTicket.php`, copia de `Complaints/Support/TicketSigner.php` sobre el id de la vacante;
  - `Http/Middleware/GuardApplication.php`, con el honeypot `website` como `GuardPublicSubmission`;
  - `Http/Requests/ApplyRequest.php`;
  - `Actions/Apply.php`;
  - `Notifications/ApplicationReceived.php` y su job;
  - `components/recruitment/apply-form.tsx`.
- Modify: `routes/recruitment-public.php` (`POST empleos/{company}/{vacancy}` → `careers.apply`, con `throttle:careers-apply`, `RejectCrossSiteRequests` y `GuardApplication`), `RecruitmentServiceProvider` (rate limiters como `complaints-submit`: por hora y por día por `AddressKey`), `RouteSecurityTest` (razón: «Postulación sin cuenta: boleto firmado, trampa para bots y tope por dirección»).
- Test: `tests/Feature/Recruitment/ApplyTest.php`, `tests/Browser/RecruitmentApplyTest.php` (flujo crítico: desde el celular de principio a fin)

**Interfaces:**
- Produces: `Apply::handle(Vacancy $v, ApplicantData $d, UploadedFile $cv): Application`. Hace en una transacción:
  1. busca o crea el candidato por correo en minúsculas. **Un candidato existente nunca se sobrescribe** desde el formulario público: no cambian ni su nombre ni su teléfono. Si estaba bloqueado por retención, se desbloquea y su plazo vuelve a correr desde esta postulación;
  2. crea la postulación en la etapa `applied` con la fuente elegida (por omisión, «Página de empleos»);
  3. guarda las respuestas;
  4. marca `knockout_failed_at` si una pregunta eliminatoria no se cumple, sin rechazar;
  5. guarda los consentimientos con la versión del aviso (`process` obligatorio; `talent_pool` y la oposición a la IA opcionales);
  6. guarda el CV como versión nueva en `candidate_files`, sin borrar las anteriores. La respuesta HTTP es la misma exista o no el candidato.

  Después del commit, extrae el texto con `CvText` y emite el enlace personal (Tarea 14).
- Produces: `ApplicantData(name, email, ?mobile, sourceId, answers: array<string,string|bool>, talentPool: bool, opposesAi: bool)`. El Request rechaza cualquier campo que no sea uno de estos: un test manda `age`, `gender`, `marital_status` y `photo`, y espera que nada se guarde.

- [ ] **Step 1: Write the failing tests:**
  - `a valid application creates candidate, application, consents and CV and emails a personal link`;
  - `same email twice to the same vacancy keeps one application, adds a CV version and never changes the stored name or phone` (Review Focus);
  - `the response is identical whether the email existed or not`;
  - `a blocked candidate who reapplies is unblocked and the retention clock restarts`;
  - `same person to another vacancy reuses the candidate`;
  - `a closed vacancy returns 410 and creates nothing` (Review Focus);
  - `missing process consent fails`;
  - `knockout answer flags but does not reject`;
  - `forbidden fields are ignored and never stored`;
  - `honeypot returns a fake success and stores nothing`;
  - `expired or too-fast ticket fails`;
  - `cross-site POST 403`;
  - `throttle per address`;
  - `no CV, answers or name in logs` (`Log::spy`).
  - Browser: postulación completa a 375 px con un PDF de fixture.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: postulación pública protegida y con consentimientos`.

### Task 14: Enlace personal del candidato

**Files:**
- Create:
  - `Support/CandidateLinks.php`;
  - `Http/Controllers/Public/CandidateStatusController.php`;
  - `Actions/{WithdrawApplication,FileDataRequest,OpposeAi}.php`;
  - `pages/recruitment/public/status.tsx`, `public/link-expired.tsx`.
- Modify: `routes/recruitment-public.php` (`GET empleos/{company}/seguimiento/{token}` → `careers.status.enter`, `POST` igual → `careers.status.open`, `GET empleos/{company}/seguimiento` → `careers.status.show`, `POST …/retirar`, `…/datos`, `…/ia`, `…/nuevo-enlace`); `RouteSecurityTest`.
- Test: `tests/Feature/Recruitment/CandidateStatusTest.php`, `tests/Browser/RecruitmentCandidateStatusTest.php`

**Interfaces:**
- Produces: `CandidateLinks::issue(Candidate $c): string`, que da la URL con un token aleatorio de 32 bytes. Solo se guarda su sha256 en `candidate_access_tokens` (`expires_at` a 7 días, `used_at`). Emitir uno invalida los anteriores.
- El `GET` con token muestra un botón «Ver mi postulación». El `POST` consume el token y deja una cookie propia `candidate_access` firmada con HMAC (id del candidato y expiración de 60 min), `HttpOnly`, `Secure`, `SameSite=Lax` y `Path=/empleos/{company}/seguimiento`. Así los escáneres de correo, que solo hacen `GET`, no gastan el enlace; antes de implementar, revisar `app/Modules/WorkerAccess/README.md` y seguir el mismo patrón.
- El estado muestra, por postulación, la vacante, la etapa en palabras para el candidato (sin nombres internos), la oferta vigente si la hay (Tarea 20) y las acciones:
  - Retirarme;
  - Pedir mis datos: crea un ARCO `access` con `due_on` = recepción + 20 días **naturales**. La investigación (§8) deja abierto si son hábiles; se toma el plazo más corto, que nunca incumple, y el número vive en `config('recruitment.data_request_days')`;
  - Oponerme a la evaluación con IA.

- [ ] **Step 1: Write the failing tests:**
  - `GET does not consume the token`;
  - `POST consumes it once; a second POST shows link-expired`;
  - `a new link invalidates the old`;
  - `the cookie only works under its path and for 60 minutes`;
  - `withdraw sets disposition withdrawn and writes a stage transition`;
  - `data request starts the legal clock`;
  - `opposing AI blocks assessments for that candidate`;
  - `request a new link by email is throttled and does not reveal whether the email exists`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: enlace personal del candidato para seguir, retirarse y pedir sus datos`.

### Task 15: Pipeline de la vacante

**Files:**
- Create:
  - `Actions/{MoveApplication,RejectApplications,AddCandidateManually}.php`;
  - `Jobs/{SendStageChanged,SendRejection,NotifyClosedApplications}.php`;
  - `Notifications/{StageChanged,ApplicationRejected,VacancyClosed}.php`;
  - `Http/Controllers/Panel/PipelineController.php`;
  - `pages/recruitment/vacancy.tsx`, `components/recruitment/pipeline-board.tsx`, `pipeline-column.tsx`, `application-card.tsx`.
- Test: `tests/Feature/Recruitment/PipelineTest.php`, `tests/Browser/RecruitmentPipelineTest.php`

**Interfaces:**
- Produces: `MoveApplication::handle(Application $a, PipelineStage $to, int $by): void`. Escribe un `StageTransition` y despacha `SendStageChanged` si la etapa tiene el aviso encendido. A `hired` solo llega por la Tarea 21.
- Produces: `RejectApplications::handle(list<string> $applicationIds, string $reasonId, int $by): int`. Despacha `SendRejection` con `delay(rejection_delay_hours)`; el job no envía si mientras tanto la postulación volvió a `active`.
- Produces: `AddCandidateManually::handle(Vacancy $v, ApplicantData $d, ?UploadedFile $cv, int $by): Application`, para captura de RH con fuente obligatoria. Con `?employeeId` marca la postulación como interna.
- El tablero es un kanban **sin arrastrar** (no hay librería de arrastre y no se agrega): columnas por etapa con conteo, tarjetas paginadas por columna (20 y «ver más»), menú «Mover a…» por tarjeta y una `bulk-bar` para mover y para rechazar con motivo. Filtro «No cumple requisito indispensable», para el rechazo en lote de R20.

- [ ] **Step 1: Write the failing tests:**
  - `moving writes a transition with who and when`;
  - `cannot move to hired here`;
  - `bulk reject sets reason, date and who, and queues delayed emails`;
  - `un-rejecting before the delay cancels the email`;
  - `the board loads in a fixed number of queries for 5 and for 50 applications` (`expectsDatabaseQueryCount`);
  - `knockout filter lists only flagged`;
  - `an area-scoped recruiter gets 404 outside their areas`;
  - `props carry no CV text and no answers` (solo nombre, fuente, etapa y banderas);
  - `audit on reject`.
  - Browser: el tablero en los cuatro aspectos; a 375 px las columnas pasan a pestañas.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: pipeline con movimientos, rechazo en lote con motivo y avisos`.

### Task 16: Ficha del candidato

**Files:**
- Create: `Http/Controllers/Panel/CandidateController.php`, `Actions/MarkCandidateInternal.php`, `pages/recruitment/candidate.tsx` y sus componentes
- Modify: `resources/js/lib/session-recording.ts` (`'recruitment/candidate'`, `'recruitment/vacancy'`, `'recruitment/offers'`, `'recruitment/privacy'`, `'recruitment/public/'`, `'recruitment/portal/'` y `'onboarding/'` en `UNRECORDED`), `tests/js/lib/session-recording.test.ts`
- Test: `tests/Feature/Recruitment/CandidateProfileTest.php`, `tests/Browser/RecruitmentCandidateTest.php`

**Interfaces:**
- Contenido de la ficha: datos de contacto, descarga del CV (`RecruitmentFiles::stream` con `RecordAudit` `recruitment.cv_downloaded`), postulaciones con su historial, respuestas, scorecards (Tarea 17), evaluación de la IA (Tarea 22) y oferta (Tarea 20).
- Produces: `MarkCandidateInternal::handle(Candidate $c, string $employeeId, int $by): void`, que liga las postulaciones al `employee_id` (verificado con `Roster::find`).

- [ ] **Step 1: Write the failing tests:**
  - `viewing writes recruitment.candidate_viewed audit`;
  - `a blocked candidate (retention) is 404`;
  - `marking internal needs an active employee of this company`;
  - `B cannot see A's candidate (404)`;
  - `session recording never records recruitment/candidate, vacancy, offers, privacy, public, portal nor onboarding` (Vitest, `it.each`).
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: ficha del candidato con bitácora y sin grabación`.

### Task 17: Kits de entrevista, entrevistas y scorecards

**Files:**
- Create:
  - `Actions/{SaveInterviewKit,ScheduleInterview,SubmitScorecard}.php`;
  - `Support/IcsInvite.php`;
  - `Notifications/InterviewScheduled.php` (con `.ics` adjunto);
  - `components/recruitment/interview-kit-*.tsx`, `scorecard-form.tsx`.
- Test: `tests/Feature/Recruitment/InterviewsTest.php`, `tests/Unit/Recruitment/IcsInviteTest.php`

**Interfaces:**
- Produces: `IcsInvite::for(Interview $i, string $organizerEmail): string`. Es RFC 5545 a mano: `VCALENDAR` + `VEVENT` con `UID` estable, `DTSTAMP`, `DTSTART`/`DTEND` en UTC (`Z`), `SUMMARY`, `LOCATION` o URL, `METHOD:REQUEST`, líneas de 75 octetos como máximo y CRLF.
- Produces: `ScheduleInterview::handle(Application $a, InterviewData $d, int $by): Interview`. Los entrevistadores son miembros del panel o jefes habilitados (Tarea 18), y se manda el correo con `.ics` al candidato y a cada entrevistador.
- Produces: `SubmitScorecard::handle(Interview $i, string $interviewerKey, ScorecardData $d): Scorecard`. `interviewerKey` es `user:{id}` o `employee:{id}`. Una sola por entrevistador y entrevista; queda fija al enviarse.
- Reglas del kit:
  - cada pregunta lleva un `job_criterion_id`;
  - la escala es de 1 a 4 con un ancla por nivel;
  - el orden es fijo;
  - la recomendación global es `Recommendation`, sin punto medio.
- Independencia: `Scorecard::visibleTo(string $interviewerKey)` devuelve las de otros solo si ese entrevistador ya envió la suya. RH con `review-candidates` las ve todas.

- [ ] **Step 1: Write the failing tests:**
  - `ics parses` (estructura, CRLF, plegado, UTC);
  - `a question without a criterion is rejected`;
  - `a scorecard needs every question scored and a recommendation`;
  - `an interviewer cannot see others before submitting`;
  - `cannot submit twice`;
  - `cannot edit after submit`;
  - `an interviewer not on the interview gets 404`;
  - `rescheduling sends an updated ics with the same UID and SEQUENCE+1`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: entrevista estructurada con kit, invitación de calendario y scorecards independientes`.

### Task 18: El jefe en su portal: sección «Contratación»

**Files:**
- Create:
  - `routes/recruitment-portal.php`, requerido desde `web.php`, con `ResolveWorkerTenant`, `RequirePortalTool:recruitment` y `RequireWorkerSession`. Todo lo que muestra candidatos lleva además `worker.proof`.
  - `Support/HiringWorkerSection.php`, etiquetado `worker.sections` con la llave `hiring`, que se agrega a `WorkerSections::ORDER` después de `team`;
  - `Actions/{EnableHiringManager,DisableHiringManager}.php`;
  - `Http/Controllers/Portal/HiringController.php`;
  - `pages/recruitment/portal/*.tsx`.
- Modify: la pantalla de ajustes (Tarea 7), con la pestaña «Jefes que contratan»: búsqueda de empleado con `serverSource`, alta y baja con bitácora.
- Test: `tests/Feature/Recruitment/HiringPortalTest.php`, `tests/Browser/RecruitmentHiringPortalTest.php`

**Interfaces:**
- Consumes: `WorkerSession::current(): ?WorkerIdentity`, `RequestRequisition` (Tarea 9) y `SubmitScorecard` con `employee:{id}` (Tarea 17).
- Pantallas del portal:
  - Mis requisiciones, con el formulario para pedir una nueva;
  - Mis vacantes: las suyas como hiring manager o entrevistador;
  - Candidato, con ficha, CV, resumen de la IA y kit;
  - Mi scorecard.

  No hay botones de mover, rechazar ni ofertar.

- [ ] **Step 1: Write the failing tests:**
  - `without the flag the section is absent and every route is 404`;
  - `with the flag but no recent proof candidate pages get 403 proofRequired` (JSON) or a redirect to `worker.proof.show` (GET);
  - `sees only vacancies where they are manager or interviewer`;
  - `props of a vacancy include only its candidates` (privacidad, §6.9);
  - `viewing a CV writes an audit entry`;
  - `cannot move stages` (no hay ruta: `RouteSecurityTest` + 404);
  - `a deactivated employee loses access`;
  - `requesting a requisition notifies HR members with approve-requisitions`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: jefes que contratan desde su portal, con prueba reciente`.

### Task 19: Vacantes internas en el portal

**Files:**
- Create: `Support/InternalVacanciesWorkerSection.php` (llave `internal-jobs`), `Http/Controllers/Portal/InternalVacanciesController.php`, `Actions/ApplyInternally.php`, `pages/recruitment/portal/internal-vacancies.tsx`
- Test: `tests/Feature/Recruitment/InternalVacanciesTest.php`, `tests/Browser/RecruitmentInternalVacanciesTest.php`

**Interfaces:**
- Produces: `ApplyInternally::handle(Vacancy $v, string $employeeId): Application`. Toma el nombre y el correo del `Roster`, busca o crea el candidato ligado a `employee_id` y usa la fuente «Candidato interno». No pide CV: es opcional y se puede subir.
- La sección solo aparece si hay vacantes `internal` o `both` abiertas. Postularse lleva `worker.proof`.

- [ ] **Step 1: Write the failing tests:**
  - `lists internal and both, never external-only`;
  - `one click creates one application linked to the employee`;
  - `applying twice is idempotent`;
  - `an employee without email can still apply`;
  - `HR sees the application flagged internal`;
  - `the employee's current manager does not see the internal application` (ni en su portal «Equipo» ni en «Contratación», salvo que sea entrevistador o hiring manager de esa vacante) y `no notification reaches the current manager` [Victor, 2026-11-27].
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: vacantes internas en el portal de la persona`.

### Task 20: Ofertas versionadas y su aceptación

**Files:**
- Create:
  - `Actions/{DraftOffer,ReviseOffer,SubmitOfferForApproval,ApproveOffer,SendOffer,AnswerOffer,RecordOfferAnswer,WithdrawOffer}.php`;
  - `Notifications/OfferSent.php`;
  - `pages/recruitment/offers.tsx`, `components/recruitment/offer-*.tsx`.
- Modify: `pages/recruitment/public/status.tsx`, con la oferta vigente y los botones «Acepto» y «Declino».
- Test: `tests/Feature/Recruitment/OffersTest.php`, `tests/Browser/RecruitmentOfferAcceptanceTest.php` (flujo crítico)

**Interfaces:**
- Campos de la oferta: `salary_cents`, `salary_unit`, `start_on`, `contract_type` (`indefinite`/`fixed_term`/`specific_work`/`seasonal`/`initial_training`), `probation_days`, `conditions`, `expires_at`, `version`, `accepted_ip`, `accepted_user_agent` y `answered_at`.
  - `probation_days` va de 0 a 30, o hasta 180 si la oferta marca `management_or_specialist` (art. 39-A LFT).
  - `answered_at` es UTC.
- Produces: `ReviseOffer` crea la versión N+1 y marca la anterior `superseded`.
- Produces: `SubmitOfferForApproval` solo pide aprobación si el salario sale del rango de la vacante o si `offers_always_need_approval`; si no, pasa a `approved` sola.
- Produces: `AnswerOffer::handle(Offer $o, bool $accept, string $ip, string $userAgent): void`, solo desde el enlace del candidato, y solo con `sent`, sin `superseded` y sin vencer.
- Produces: `RecordOfferAnswer::handle(Offer $o, bool $accept, ?UploadedFile $signedLetter, int $by)` para el respaldo de RH; guarda la carta con `RecruitmentFiles` `offer_letter`.

- [ ] **Step 1: Write the failing tests:**
  - `revising supersedes the previous version`;
  - `an old version cannot be accepted` (Review Focus);
  - `an expired offer cannot be accepted`;
  - `out-of-range salary requires approve-offers`;
  - `accepting records version, UTC time, IP and user agent`;
  - `declining needs no reason`;
  - `HR can record acceptance with a signed letter`;
  - `probation over 30 days without the flag fails`;
  - `every transition is audited`;
  - `B cannot touch A's offers (404)`.
  - Browser: el candidato acepta desde el celular.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: ofertas versionadas con aprobación y aceptación del candidato`.

### Task 21: Contratar

**Files:**
- Create: `Actions/HireApplicant.php`, `Events/CandidateHired.php`, `Contracts/HiredOffers.php`, `Contracts/HiredFiles.php`, `Data/HiredOfferData.php`, `Data/HiredCvData.php` y sus implementaciones en `Support/`
- Test: `tests/Feature/Recruitment/HireApplicantTest.php`

**Interfaces:**
- Consumes: `Hires::hire` (Tarea 3), `Moves::move` (Tarea 2) y `WorkerInvitations::send(string $employeeId, int $issuedBy)`.
- Produces: `HireApplicant::handle(Application $a, int $by): HireResult`, con `HireResult` interno de estado `hired`, `rehired`, `moved`, `no_seats` o `email_taken`. Exige una oferta `accepted`. En una transacción:
  - si la postulación es interna, hace `Moves`;
  - si no, hace `Hires` con el centro, el puesto, el nivel y el jefe de la vacante y `hiredOn = start_on`;
  - liga `applications.employee_id`, mueve a `hired`, cubre una plaza y cierra la vacante si ya no quedan.

  Después del commit dispara `CandidateHired(tenantId, employeeId, applicationId)` y manda la invitación al portal.
- Produces: `HiredOffers::forEmployee(string $employeeId): ?HiredOfferData`, con `HiredOfferData(string $jobTitle, string $workCenterId, int $salaryCents, string $salaryUnit, CarbonImmutable $startOn, string $contractType, int $probationDays, ?string $conditions)`.
- Produces: `HiredFiles::cvFor(string $employeeId): ?HiredCvData`, con `HiredCvData(string $filename, string $mime, string $contents)`.

- [ ] **Step 1: Write the failing tests:**
  - `hiring creates the employee, links the application, fills an opening and fires CandidateHired`;
  - `the last opening closes the vacancy (410 + URL_DELETED)`;
  - `an internal applicant is moved, not duplicated`;
  - `a former employee is rehired, not blocked`;
  - `a future start_on still creates an active employee today` (decisión del plan: ocupa lugar y recibe vacaciones desde su alta; ver la entrega a Victor);
  - `no seats shows «Tu plan no tiene lugares; amplíalo para contratar» and changes nothing`;
  - `email_taken shows «Esta persona ya es empleada; regístrala como movimiento interno»` (Review Focus);
  - `without an accepted offer it is refused`;
  - `hired data is exempt from candidate retention`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: contratar crea al empleado o lo mueve, sin recapturar`.

### Task 22: IA de apoyo

**Files:**
- Create:
  - `Recruitment/Agents/{VacancyAnalyst,AdWriter,QuestionProposer,OpportunityAnalyst,CandidateAssessor}.php`, con el patrón de `Engagement/Agents/CommentScreener.php`: `HasStructuredOutput`, instrucciones en `resources/ai/recruitment/*.system.md` y proveedor y modelo de `config('humi.*')`;
  - `Actions/{AnalyzeVacancy,DraftAd,ProposeQuestions,FindOpportunities,AssessCandidate}.php`;
  - `components/recruitment/ai-*.tsx`.
- Test: `tests/Feature/Recruitment/AiSupportTest.php`

**Interfaces:**
- Toda acción de IA sigue este orden:
  1. `AiAccess::available()`, el ajuste de la empresa y `vacancy.ai_enabled`; si alguno está apagado, no hace nada y responde «La IA está apagada»;
  2. limpia la entrada (`CandidateTextCleaner` o `redact()`);
  3. llama al agente;
  4. registra los números con `AiAccess::record($agent, $in, $out, $ms)`.
- Produces: `AssessCandidate::handle(Application $a, int $by): AiAssessment`. Se niega si el candidato se opuso o si el CV no tiene texto legible. Pide por criterio `{criterion_id, verdict: CriterionVerdict, quote: string|null}`.
  - La cita se valida contra el texto limpio. Si la cita no aparece literal en el texto, el veredicto se guarda como `no_data`, porque la IA inventó evidencia.
  - Se guardan la versión del modelo, la fecha, quién la pidió y el resumen «Cumple N de M».
- La instrucción del sistema de `CandidateAssessor` dice: no considerar edad, sexo, estado civil, foto, origen ni religión aunque aparezcan; evaluar solo contra los criterios dados; sin evidencia textual, `no_data`.
- `AnalyzeVacancy` devuelve huecos y frases marcadas, cada una con su motivo (LFT 133, NMX §5.3.3.2.2). Al publicar una vacante, si hay frases marcadas sin atender, sale el aviso «Revisa el lenguaje antes de publicar» (R5); el aviso no bloquea.

- [ ] **Step 1: Write the failing tests** (agentes falsos con `Agent::fake()` de `laravel/ai`, o el patrón de `CommentSummaryTest`):
  - `the assessor receives text without the name, email, phone, CURP, birth date or age`;
  - `a quote not present in the text becomes no_data`;
  - `an opposed candidate is never assessed`;
  - `assessment never changes stage or disposition`;
  - `PostHog gets only numbers for every recruitment agent` (como `CommentSummaryTest`);
  - `disabled per company and per vacancy`;
  - `an audit entry per assessment`;
  - `the screen shows «Punto de partida. La decisión es de quien entrevista»`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: IA de apoyo con evidencia por criterio y sin decidir`.

### Task 23: Métricas

**Files:**
- Create: `Support/Metrics.php`, `Http/Controllers/Panel/MetricsController.php`, `pages/recruitment/metrics.tsx`
- Test: `tests/Feature/Recruitment/MetricsTest.php`, `tests/Browser/RecruitmentMetricsTest.php`

**Interfaces:**
- Produces: `Metrics::for(MetricsFilter $f): MetricsData`, con `MetricsFilter(?workCenterId, ?area, CarbonImmutable from, CarbonImmutable to)`.
  - `timeToFillDays`: mediana, de la aprobación de la requisición o la apertura de la vacante a la aceptación de la oferta.
  - `timeToHireDays`: mediana, de la postulación a la aceptación de la oferta.
  - `stageConversion`, `hiresBySource`, `offerAcceptanceRate` e `internalFillRate`.

  Cada métrica lleva su definición en la pantalla (investigación §3.6).

- [ ] **Step 1: Write the failing tests:** cada métrica con un escenario de números conocidos; `metrics are identical before and after the candidates are deleted by retention` (salen de `stage_transitions`, que conserva vacante, tipos, fuente y fecha); los filtros; `fixed query count` (`expectsDatabaseQueryCount`); `an area-scoped recruiter only counts their areas`; `empty period shows the empty state, not zeros as facts`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: métricas con definición estándar`.

### Task 24: Privacidad: retención, ARCO y exportación

**Files:**
- Create:
  - `Jobs/{BlockExpiredCandidates,DeleteBlockedCandidates,RemindTalentPoolRenewal}.php`, programados a diario en `routes/console.php`;
  - `Actions/{AnswerDataRequest,ExportCandidateData}.php`;
  - `Notifications/{TalentPoolRenewal,DataRequestAnswered}.php`;
  - `pages/recruitment/privacy.tsx`.
- Test: `tests/Feature/Recruitment/RetentionTest.php`, `tests/Feature/Recruitment/DataRequestsTest.php`

**Interfaces:**
- Retención, por candidato sin postulación `active` ni `hired`. Empieza en la última disposición:
  - más `retention_months` → `blocked_at`;
  - más `block_days` → se borran el candidato, sus postulaciones, scorecards, evaluaciones, consentimientos y archivos.
  - `stage_transitions` se anonimiza (`application_id` nulo, conserva etapa y fecha) para no romper las métricas.
- Con consentimiento `talent_pool` vigente, el plazo es `talent_pool_months` desde el consentimiento, con recordatorio 30 días antes. Renovar es un enlace personal (Tarea 14).
- Produces: `ExportCandidateData::handle(Candidate $c, int $by): StreamedResponse`. Es un ZIP con `datos.json` (contacto, postulaciones, respuestas, notas, scorecards, evaluaciones y consentimientos) y el CV, y escribe en la bitácora.

- [ ] **Step 1: Write the failing tests** con `travelTo`:
  - `blocks exactly at the end of the period, not a day before`;
  - `deletes after the block`, incluidos los archivos y la cuota liberada;
  - `talent pool runs its own clock and reminds 30 days before`;
  - `revoking talent pool falls back to the base clock`;
  - `hired candidates are never blocked`;
  - `metrics survive deletion`;
  - `ARCO due in 5 days shows in Humi standing`;
  - `export contains everything and is audited`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: retención con bloqueo y borrado, ARCO y exportación`.

### Task 25: NMX-R-025 y criterios para Humi

**Files:**
- Create:
  - `Support/EvidencePack.php` y la acción `ExportEvidencePack`;
  - `docs/normas/reclutamiento/{criterios.md,README.md,fuentes/README.md}`, con LFT 3, 25, 39-A y 133 y LFPDPPP 2025;
  - `docs/normas/nmx-r-025/{criterios.md,README.md,texto-de-referencia.md,fuentes/README.md}`.
- Modify: `config/humi.php` `regulations` («Reclutamiento», «NMX-R-025»); `tests/Unit/CiCodeChangedTest.php` (una entrada de dataset con `docs/normas/reclutamiento/criterios.md`).
- Test: `tests/Feature/Recruitment/EvidencePackTest.php`

**Interfaces:**
- Produces: `EvidencePack::build(CarbonImmutable $from, CarbonImmutable $to): string`. Escribe en un archivo temporal un ZIP con:
  - `anuncios/` (cada vacante publicada en el periodo, como HTML con su fecha);
  - `declaracion.txt`;
  - `puestos.csv` (los `JobGrades` y, si hay Compensación, el salario por `GradeSalaries`);
  - `kits/` (cada kit como texto);
  - `procedimiento.md`, que describe el proceso de la empresa con sus etapas y ajustes.

  Ningún texto promete la certificación.
- Formato de `criterios.md`: el de `docs/normas/vacaciones/criterios.md` (versión, fuentes, C-01… con «Qué hacemos / Qué dice la ley / Prueba obligatoria»). Cada «Prueba obligatoria» nombra un test real de este plan.

- [ ] **Step 1: Write the failing tests:**
  - `the pack has every section for a 12-month window`;
  - `only vacancies published in the window`;
  - `no candidate data inside`;
  - `audited`;
  - `Humi search finds the NMX criterion on non-discriminatory ads`, como los tests de búsqueda de normas existentes.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Reclutamiento: paquete de evidencia NMX-R-025 y criterios para Humi`.

### Task 26: Módulo Ingreso: expediente y Humi

**Files:**
- Create:
  - `app/Modules/Onboarding/…`: migraciones de `onboarding_files`, `document_requirements`, `onboarding_documents` y `employment_contracts`, más los modelos, enums, factories y el provider;
  - `Listeners/OpenOnHire.php`, sobre `EmployeeCreated`;
  - `Actions/{OpenOnboardingFile,ReviewDocument,SaveRequirement}.php`;
  - `Support/OnboardingFiles.php` (disco `onboarding_files`, `EvidenceStore` que quita metadatos de imágenes);
  - `Contracts/OnboardingStanding.php` y su `Data`;
  - `Assistant/Support/Readers/OnboardingReader.php`;
  - `routes/onboarding.php`;
  - `pages/onboarding/{index,file,settings}.tsx`.
- Modify:
  - `Module` (caso `Onboarding = 'onboarding'`, «Ingreso»);
  - `config/billing.php` v2 (igual que recruitment);
  - `ModuleRoutes`;
  - migración de permisos (`view-onboarding` → owner, hr, viewer, recruiter; `review-onboarding-documents`, sensible, y `manage-onboarding-settings` → owner, hr);
  - `PermissionCatalog`, `RoutePermissions`, `PermissionAreas` y sus fixtures;
  - `config/filesystems.php`, `billing.storage_disks` y `.env.example`;
  - `AssistantServiceProvider`.
- Test: `tests/Feature/Onboarding/{OnboardingModelsTest,OpenOnHireTest,DocumentReviewTest,OnboardingStandingTest}.php`, `tests/Feature/Assistant/OnboardingReaderTest.php`, `tests/Browser/OnboardingTest.php`

**Interfaces:**
- Consumes: `EmployeeCreated(string $tenantId, string $employeeId, string $workCenterId)`, `HiredFiles::cvFor` (Tarea 21) y `CompanyModules::enabled`.
- `OpenOnHire` abre el expediente si el módulo está encendido y no hay uno abierto, crea un `onboarding_document` `pending` por cada requisito activo y, si existe `HiredFiles::cvFor`, guarda el CV como documento aceptado «CV de la postulación».
- `OpenOnboardingFile::handle(string $employeeId, int $by)` es la apertura manual (alta sin centro).
- Semilla de `document_requirements`:
  - INE
  - CURP
  - Constancia de situación fiscal
  - NSS
  - Comprobante de domicilio
  - Acta de nacimiento
  - Cuenta para nómina
  - Aviso de retención Infonavit (opcional)

  `SaveRequirement` rechaza nombres que pidan embarazo, gravidez, VIH o salud reproductiva, con lista de patrones y test.
- `OnboardingStanding::current(): OnboardingStandingData(int $open, int $withPendingDocuments, int $inReview)`.

- [ ] **Step 1: Write the failing tests:**
  - `EmployeeCreated opens one file with every active requirement`;
  - `twice opens once`;
  - `module off opens nothing`;
  - `a hire brings its CV as an accepted document`;
  - `rejecting a document needs a reason and emails the person`;
  - `a requirement named «Certificado de no embarazo» is refused`;
  - `B cannot see A's file (404)`;
  - `list paginated with progress and missing counts in fixed queries`;
  - reader y standing como en la Tarea 5.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Ingreso: expediente que se abre solo al contratar, con revisión de documentos`.

### Task 27: «Mi ingreso» en el portal

**Files:**
- Create: `routes/onboarding-portal.php`, `Support/OnboardingWorkerSection.php` (llave `onboarding`, primera en `WorkerSections::ORDER`), `Http/Controllers/Portal/MyOnboardingController.php`, `Actions/{UploadOnboardingDocument,SaveIdentityData,SaveBeneficiaries}.php`, `pages/onboarding/portal/mine.tsx`
- Test: `tests/Feature/Onboarding/MyOnboardingTest.php`, `tests/Browser/OnboardingPortalTest.php` (flujo crítico: la persona sube documentos desde el celular)

**Interfaces:**
- Consumes: `IdentityDocuments::record` (Tarea 1); el sexo se llena desde la CURP y la persona lo confirma en pantalla.
- Produces: `SaveIdentityData` traduce el `IdentityOutcome` a errores de campo: «Esta CURP ya está registrada en tu empresa» con `duplicate`, «La CURP no tiene un formato válido» con `invalid`.
- Art. 25 fr. I [Victor, 2026-11-27]: la persona captura también estado civil, nacionalidad y domicilio. Se guardan cifrados en `employment_contracts` (columnas `marital_status`, `nationality`, `address`), nunca en Recruitment ni en `candidates`; la edad y el sexo salen de la CURP.
- Beneficiarios: nombre, parentesco y porcentaje, que suman 100. Van en `employment_contracts.beneficiaries` (jsonb, cifrado).
- Todo detrás de `worker.proof`. La sección desaparece cuando el expediente está `complete`.

- [ ] **Step 1: Write the failing tests:**
  - `without proof 403 proofRequired`;
  - `upload replaces a rejected document`;
  - `a duplicate CURP shows the field error`;
  - `gender is shown from the CURP and confirmable`;
  - `beneficiaries must sum 100`;
  - `marital status, nationality and address are saved encrypted on the contract and never on the candidate`;
  - `another employee's file is 404`;
  - `no values in logs`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Ingreso: la persona entrega sus documentos y datos desde su portal`.

### Task 28: Contrato del art. 25 y acuse con passkey

**Files:**
- Create: `Actions/{FillContract,AcknowledgeContract}.php`, `pages/onboarding/contract-print.tsx`, que usa `components/print-letterhead.tsx`; la sección del acuse en `pages/onboarding/portal/mine.tsx`
- Test: `tests/Feature/Onboarding/EmploymentContractTest.php`, `tests/Browser/OnboardingContractTest.php`

**Interfaces:**
- Consumes: `HiredOffers::forEmployee` (Tarea 21), `IdentityDocuments::for`, `WorkerSignatures::options('contract:{id}')` y `WorkerSignatures::verify('contract:{id}', $response): ?SignedBy`.
- `FillContract` arma las fracciones I–X del art. 25 con la oferta aceptada y los datos de la persona. Sin oferta (alta manual), RH captura lo que falte. El contrato no se puede imprimir mientras falte una fracción, y la pantalla dice cuál falta.
- `AcknowledgeContract` guarda `credential_id`, la fecha y el sha256 del contenido mostrado. La pantalla dice «Este acuse confirma que recibió y leyó su contrato; no sustituye su firma en papel».

- [ ] **Step 1: Write the failing tests:**
  - `fills every fraction from the accepted offer`;
  - `printing is blocked with the missing fraction named`;
  - `fraction I is incomplete until marital status, nationality and address are captured`;
  - `probation over the legal limit is refused`;
  - `acknowledgement needs a valid passkey signature for this contract`;
  - `a changed contract needs a new acknowledgement`;
  - `print page renders with the letterhead` (browser, claro, con `print` media emulado).
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Ingreso: contrato del art. 25 para imprimir y acuse con passkey`.

### Task 29: Humi sugiere

**Files:**
- Modify: el lector de Reclutamiento o una herramienta `Assistant/Tools/GetRecruitmentStatus.php` que implementa `TellsLiveFacts`; `ToolRegistry` (módulo `recruitment`).
- Modify: `RecruitmentStandingData` con `vacanciesWithoutRange` y `applicationsAwaitingReview`, que son conteos.
- Test: `tests/Feature/Assistant/RecruitmentFactsTest.php`

**Interfaces:**
- Hechos:
  - «N vacantes abiertas sin rango salarial» → enlace a la vacante con «Analizar con IA»;
  - «N postulaciones sin revisar desde hace más de 5 días»;
  - «N ofertas sin respuesta»;
  - «N solicitudes de datos por vencer»;
  - «N ingresos con documentos pendientes».

  Nunca nombres.

- [ ] **Step 1: Write the failing tests:** cada hecho con datos; `no candidate or employee names in the facts or the tool output`; `hidden when the module is off or the member lacks view-recruitment`.
- [ ] **Step 2–4:** run (FAIL) → implement replicando el diseño aprobado de la Tarea D → run (PASS).
- [ ] **Step 5: Commit** `Humi: sugerencias de reclutamiento e ingreso`.

### Task 30: Empresa demo

**Files:**
- Create: `database/seeders/Demo/Stories/RecruitmentStory.php`, `OnboardingStory.php` (con `DemoStory::tell`), registradas en `DemoWorkspaceRunner`
- Test: el test existente de la empresa demo, más `demo has open vacancies with a full pipeline and one onboarding in progress`

- [ ] **Step 1–4.** Tres vacantes: una abierta con candidatos en cada etapa, una cerrada y una por requisición pendiente. Una contratación reciente con expediente a medias. Nombres ficticios. Se llama solo a Actions, Models y Enums.
- [ ] **Step 5: Commit** `Demo: historia de reclutamiento e ingreso`.

### Task 31: Cierre

- [ ] **Step 1:** `php artisan test --compact tests/Unit/BrowserCoverageTest.php tests/Feature/RouteSecurityTest.php tests/Feature/Assistant/ModuleCoverageTest.php tests/Unit/ArchitectureTest.php`. Expected: PASS.
- [ ] **Step 2:** `/impeccable critique` y `/impeccable polish` sobre todo lo cambiado. Luego, revisión en el navegador de cada pantalla nueva, junto a su diseño aprobado (Tarea D), en claro y oscuro a 375, 768, 1024, 1350 y 2000 px, sin huecos muertos ni columnas de relleno. Si se tocaron `components/humetria`, `components/ui`, los tokens o `docs/design-system/`: actualizar `DESIGN.md` y correr `/design-sync`.
- [ ] **Step 3:** `npm run build && composer test:browser` (solo los archivos nuevos) y `npm run check` / `types:check`.
- [ ] **Step 4:** Suite local completa (`composer ci:check`) en verde antes de pedir el push.
- [ ] **Step 5:** Actualizar los README de `Recruitment` y `Onboarding` y `CLAUDE.md` «Módulos» con las dos líneas nuevas. Commit `Documentación de Reclutamiento e Ingreso`.
