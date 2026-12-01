# Menú por área de RH y bandeja de Pendientes — plan de construcción

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reagrupar el menú del panel de una empresa por área de RH y agregar la bandeja «Pendientes», que junta en una lista paginada lo que cada persona del panel puede resolver en 8 herramientas.

**Architecture:** Un contrato del Kernel (`App\Contracts\PendingWork`, etiquetado en el contenedor) lo implementa cada módulo con sus propias reglas de quién ve qué. `Tenancy\Support\PendingInbox` une las fuentes de los módulos que la empresa tiene, ordena, pagina y cuenta. El menú se reconstruye en `resources/js/lib` con los grupos nuevos, y todo lo que repetía las familias de la landing (migas, barra del celular, roles, Configuración › Por herramienta, `StartRoute`) se mueve con él.

**Tech Stack:** Laravel 13 + Inertia 2 + React 19 + TypeScript strictest, Pest 4 (Postgres), Vitest, Larastan max.

**Spec:** `docs/superpowers/specs/2026-11-29-menu-por-area-design.md` (léelo completo antes de empezar). Diseño aprobado: https://claude.ai/artifact/PQ4CQWau2kuC1Y4YtPcPT4

## Global Constraints

- TDD estricto: test que falla por la razón correcta → código mínimo → verde. Nunca se aflojan ni se saltan tests.
- Tests acotados mientras se trabaja (`php artisan test --compact --filter=…`, `npx vitest run <ruta>`); nunca la suite completa tras cada cambio.
- Larastan `level: max` sin `@phpstan-ignore`, baseline, `assert()` ni `@var` inline. TS sin `as`, `!`, `any`, `@ts-*`.
- Clases concretas `final`; solo `Contracts`, `Events` y `Data` de un módulo son públicos; nada de joins entre módulos.
- Identificadores en inglés; textos de UI en es-MX, el panel tutea.
- Frontend: 300 líneas por archivo, 100 por función, imports con `@/`, un componente por archivo, kebab-case.
- Privacidad: quejas solo con folio, título y plazo (como `ComplaintToAcknowledge`); Guía I por evaluación y sin nombres; nunca respuestas anónimas. Toda página que ve RH tiene test de que sus props no traen respuestas individuales.
- Toda ruta con nombre, autenticada y en `RoutePermissions` (o en `EXEMPT` con su razón).
- Grupos del menú, en este orden y con estas llaves y etiquetas: `main` (sin título) · `people` «Personas» · `talent` «Talento» · `time` «Tiempo» · `pay` «Pagos» · `compliance` «Cumplimiento» · `listening` «Escucha» · `company` «Empresa».
- Un commit por comportamiento (test + código), cada uno en verde, a nombre del usuario, sin atribución. No se hace push ni PR sin que el usuario lo pida.

## Review Focus

1. Una persona con el permiso pero en una empresa **sin el módulo** contratado: ni filas, ni conteo, ni entrada en el menú (lo prueba Task 1 con una fuente cuyo módulo está apagado).
2. Quien pidió un gasto y también tiene `approve-expenses-accounting` **no ve su propia solicitud** (la regla de `ExpenseNotifier::accountants`) — Task 4.
3. Una queja **reasignada** (asignación con `ended_on`) desaparece de la bandeja de quien la tenía — Task 8.
4. **Otra empresa**: ninguna fuente trae filas de otro tenant; la ruta con el slug de otra empresa responde 404 — Tasks 2 y cada fuente.
5. `?tool=` con un valor que no existe o una página después de la última: 422 para la herramienta desconocida, lista vacía con su estado vacío para la página de más — Task 2.

---

### Task 1: Contrato de pendientes y la bandeja que los une

**Files:**
- Create: `app/Contracts/PendingWork.php`, `app/Data/PendingItem.php`, `app/Modules/Tenancy/Support/PendingInbox.php`
- Test: `tests/Unit/Tenancy/PendingInboxTest.php` (Feature si necesita base), `tests/Unit/ArchitectureTest.php` si `App\Data` necesita su regla

**Interfaces:**
- Produces:
  ```php
  interface PendingWork {
      public const string TAG = 'pending.work';
      /** The company module this source belongs to (CompanyModules key: 'vacations', 'expenses', 'attendance', 'onboarding', 'recruitment', 'complaints', 'nom037', 'nom035'). */
      public function module(): string;
      /** Whether this person may resolve anything of this kind at all (permissions only, no query). */
      public function appliesTo(User $user): bool;
      public function count(User $user): int;
      /** Soonest due first, then oldest; at most $limit. @return list<PendingItem> */
      public function items(User $user, int $limit): array;
  }
  final readonly class PendingItem {
      public function __construct(
          public string $tool,      // 'vacations'|'expenses'|'attendance'|'onboarding'|'recruitment'|'complaints'|'telework'|'screenings'
          public string $title,     // «Solicitud de 5 días (15 al 19 dic)»
          public ?string $subject,  // «Mariana López» o «Folio Q-0142»
          public ?string $detail,   // «Planta Apodaca»
          public string $since,     // Y-m-d
          public ?string $dueOn,    // Y-m-d
          public string $href,      // ruta relativa donde se resuelve
          public string $action,    // «Revisar», «Aprobar», «Acusar recibo»
      ) {}
  }
  final readonly class PendingInbox {
      public const int PER_SOURCE = 200; // ponytail: techo por fuente al unir; paginar cada fuente en la base si alguna lo rebasa
      public const int PER_PAGE = 25;
      public function applies(User $user): bool;                              // alguna fuente de un módulo activo aplica
      /** @return array<string, int> tool => count, solo fuentes que aplican y con módulo activo */
      public function counts(User $user): array;
      /** @return LengthAwarePaginator<int, PendingItem> */
      public function page(User $user, ?string $tool, int $page): LengthAwarePaginator;
  }
  ```
  `PendingInbox` recibe `iterable<PendingWork>` (de `app()->tagged(PendingWork::TAG)`, enlazado en `TenancyServiceProvider`) y `Tenancy\Contracts\CompanyModules` (o lo que usa hoy `TenantDashboardController` para `modules->enabled(...)`).

- [ ] **Step 1: Tests que fallan** con fuentes falsas (clases anónimas que implementan `PendingWork`):
  - `it('joins the sources the person may resolve, soonest due first, then oldest')` → con A (dueOn 2026-12-03), B (sin dueOn, since 2026-11-01), C (dueOn 2026-12-01): orden C, A, B.
  - `it('leaves out a source whose module the company does not have')` → `counts()` sin su llave y `page()` sin sus filas.
  - `it('leaves out a source that does not apply to the person')` → `applies()` false si ninguna aplica.
  - `it('filters by tool')` → `page($user, 'expenses', 1)` solo trae `tool === 'expenses'`.
  - `it('paginates 25 per page')` → 30 filas: página 2 trae 5, `total()` 30.
  - `it('asks each source for at most 200 rows')` → la fuente falsa registra el `$limit` recibido = 200.
- [ ] **Step 2:** `php artisan test --compact --filter=PendingInbox` → FAIL (clases inexistentes).
- [ ] **Step 3:** Implementa el contrato, el DTO y `PendingInbox` (orden: `dueOn` nulo al final; luego `since` ascendente; `LengthAwarePaginator` en memoria con `withQueryString` desde el controlador). `mutates(PendingInbox::class)` en el test.
- [ ] **Step 4:** Los tests pasan; Pint y PHPStan limpios.
- [ ] **Step 5:** Commit «Pendientes: contrato del Kernel y la bandeja que une sus fuentes».

### Task 2: Página de Pendientes y su conteo compartido

**Files:**
- Create: `app/Modules/Tenancy/Http/Controllers/PendingController.php`, `app/Modules/Tenancy/Http/Requests/PendingIndexRequest.php`, `resources/js/pages/tenancy/pending.tsx`, `resources/js/components/tenancy/pending-table.tsx`, `resources/js/types/pending.ts`
- Modify: `routes/tenancy.php` (o el archivo de rutas del panel de Tenancy), `app/Modules/Tenancy/Support/RoutePermissions.php` (`EXEMPT` con razón: «la bandeja pregunta a cada fuente; el FormRequest exige que alguna aplique»), `app/Http/Middleware/HandleInertiaRequests.php` (prop `pending`), `resources/js/types/global.d.ts`, `tests/Unit/PaginatedListsTest.php` / `tests/Feature/PaginatedListsTest.php` si exigen `SearchesText` (eximir `tenancy/pending` con razón: «se filtra por herramienta; las filas vienen de varias fuentes»)
- Test: `tests/Feature/Tenancy/PendingPageTest.php`, `tests/Browser/Tenancy/PendingTest.php`

**Interfaces:**
- Consumes: `PendingInbox` (Task 1).
- Produces: ruta `tenant.pending.index` (`GET /admin/{tenant}/pending?tool=&page=`); prop compartida `pending: { count: number } | null` (null fuera de una empresa o si `applies()` es falso; `count` = suma de `counts()`); props de la página `{ items: Paginated<PendingRow>, counts: Record<string, number>, tool: string | null }` con `PendingRow = { tool, title, subject, detail, since, dueOn, href, action }` (fechas ya formateadas para mostrar en `America/Mexico_City`: «hace 2 h», «ayer», «Vence el 3 dic»).

- [ ] **Step 1: Tests que fallan** (`PendingPageTest`, con una fuente falsa enlazada al tag):
  - 200 con el componente `tenancy/pending`, `items.data` y `counts`.
  - 403 cuando ninguna fuente aplica (`authorize()` falso → antes de validar).
  - 404 con el slug de otra empresa.
  - 422 con `?tool=nonexistent` (`in:` las llaves de herramienta).
  - Página más allá de la última → 200 con `items.data` vacío.
  - La prop compartida `pending.count` aparece en otra página del panel y es `null` para quien no tiene fuentes.
  - Props sin respuestas individuales (el patrón de los tests de privacidad de props existentes).
- [ ] **Step 2:** Corre el filtro → FAIL.
- [ ] **Step 3:** Controlador delgado: autoriza en el FormRequest con `PendingInbox::applies()`, llama `page()` y `counts()`, devuelve `Inertia::render('tenancy/pending', …)`. Página: `PageHeader` «Pendientes» con la descripción «Lo que espera tu respuesta, de todas las herramientas, en un solo lugar.», `CountTabs` («Todo» + una por herramienta con conteo, etiquetas: Vacaciones, Gastos, Asistencia, Ingresos, Reclutamiento, Quejas, NOM-037, Guía I), tabla `muted` paginada (columnas «Herramienta», «Qué espera», «De quién», «Desde», acción con `<Link>` a `href`), estado vacío «No tienes pendientes. Lo nuevo aparece aquí en cuanto llegue.». Réplica del diseño aprobado con piezas de `components/humetria`.
- [ ] **Step 4:** Tests verdes; `visitPage()` de humo en `tests/Browser/Tenancy/PendingTest.php` (requiere `npm run build`); Pint, PHPStan, `npm run check`, `types:check`.
- [ ] **Step 5:** Commit «Pendientes: la página y el conteo del menú».

### Tasks 3–10: una fuente por módulo

Cada una sigue el mismo ciclo y entrega una clase `final` en `app/Modules/{Module}/Support/`, que implementa `PendingWork`, se enlaza con `->tag([...], PendingWork::TAG)` en el `register()` de su proveedor (patrón de `worker.sections`) y tiene su test en `tests/Feature/{Module}/{Class}Test.php` con `mutates(...)`. Tests mínimos de cada fuente: aplica/no aplica por permiso; trae lo pendiente y no lo resuelto; título, sujeto, `href` y acción exactos de una fila; `count()` igual al número de filas; otro tenant no aparece; sin N+1 (`Model::shouldBeStrict` ya lo rompe). Commit por fuente: «Pendientes: {herramienta}».

| Task | Clase | `module()` / `tool` | Aplica a | Pendiente (código existente) | Fila: title · subject · detail · since · dueOn · href · action |
| --- | --- | --- | --- | --- | --- |
| 3 | `Leave\Support\VacationsPendingWork` | `vacations` / `vacations` | `manage-vacations` | `LeaveRequest` `Requested` con `escalated_at` (`CompanyPendingRequests`, `RequestPages` tab `attend`) | «Solicitud de N días (del … al …)» · nombre de la persona · centro · `escalated_at` · `starts_on` · `tenant.vacations.requests.index?tab=attend` · «Revisar» |
| 4 | `Expenses\Support\ExpensesPendingWork` | `expenses` / `expenses` | `approve-expenses-accounting` | `AwaitingAccounting`, y `InReview` con una línea `Actual` `Pending` (`RouteRequests.php:140`); excluye las del propio usuario | «Anticipo/Reembolso por $X» (con `Mxn`) o «Comprobación por revisar» · persona · área · `step_started_on` · `step_started_on` + `escalation_business_days` (`BusinessDays::add`) · `tenant.expenses.requests.show` · «Aprobar» / «Revisar» |
| 5 | `Attendance\Support\AttendancePendingWork` | `attendance` / `attendance` | `manage-attendance` | `CorrectionRequest` `Pending`; `AttendanceOfflineMark` pendiente de `OfflineMarkPages::pending()` | «Corrección de marca del …» / «Marca sin conexión por revisar» · persona · centro · `created_at` / `received_at` · — · `tenant.attendance.corrections.index?status=pending&request={id}` / `?status=offline` · «Revisar» |
| 6 | `Onboarding\Support\OnboardingPendingWork` | `onboarding` / `onboarding` | `review-onboarding-documents` | `OnboardingFile` `Review` con documentos `Uploaded` | «N documentos por revisar» · persona · «Ingresa el …» · el `uploaded_at` más antiguo · — · `tenant.onboarding.files.show` · «Revisar» |
| 7 | `Recruitment\Support\RecruitmentPendingWork` | `recruitment` / `recruitment` | cualquiera de `approve-requisitions`, `approve-offers`, `manage-candidate-privacy` (cada tipo con el suyo) | `Requisition` `Pending`; `Offer` `PendingApproval`; `DataRequest::owed()` con `due_on <= hoy + 5` | «Requisición: {puesto}» / «Oferta: {puesto}» / «Solicitud de datos personales» · área o candidato · — · `created_at` / `received_at` · — / — / `due_on` · índice con `?tab=pending` (`&offer={id}`) / `tenant.recruitment.privacy.index` · «Revisar» / «Aprobar» / «Responder» |
| 8 | `Complaints\Support\ComplaintsPendingWork` | `complaints` / `complaints` | `handle-complaints` | reusa `ComplaintsToAcknowledge::soonest($userId, $limit)` y `count()` | `title` del DTO · «Folio …» · «Sin datos de quien denuncia» · `received_on` · `dueOn` · `tenant.complaints.cases.show` · «Acusar recibo» |
| 9 | `Telework\Support\TeleworkPendingWork` | `nom037` / `telework` | `manage-telework` o `review-workplaces` (lo que pide la ruta) | `TeleworkRoute::accidents()` (una fila por centro, como hoy) | «Accidente sin revisar» / «N accidentes sin revisar» · persona si es uno · centro · `since` · — · el `href` que hoy arma `PanelUrgencies::accident` · «Revisar» |
| 10 | `Tenancy\Support\ScreeningsPendingWork` | `nom035` / `screenings` | `view-trauma-screenings` | `Nom035Route::toChannel()` sobre las evaluaciones que usa `DashboardPage.php:52-57` (extrae esa selección a un método compartido, sin duplicarla) | «N personas esperan valoración clínica» · sin persona · nombre del centro · `launchedOn` · — · `tenant.campaigns.screenings` · «Canalizar» |

Tests extra que fija el Review Focus: Task 4 «no muestra la solicitud propia»; Task 8 «una queja reasignada desaparece»; Task 10 «la fila no trae ningún nombre de persona».

### Task 11: El menú por grupos

**Files:**
- Modify: `resources/js/lib/nav-sections.ts`, `resources/js/lib/app-navigation.ts` (`NavSectionKey`, `mainNavItems` = Panel + Pendientes; Centros de trabajo y Configuración salen a `company`), `resources/js/lib/compliance-navigation.ts` (solo NOM-035, NOM-037, Ley Silla; Asistencia se mueve), `resources/js/lib/tool-navigation.ts` → se reparte en `resources/js/lib/area-navigation.ts` (people, talent, time, pay) y `resources/js/lib/listening-navigation.ts` (si cabe en un archivo de 300 líneas, uno solo), `resources/js/components/app-sidebar.tsx` (`familyIcons` fuera), `resources/js/lib/palette-commands.ts`, `resources/js/components/ui/sidebar.tsx` (comentario del ancho), `resources/js/components/nav-group.tsx` (comentario)
- Test: `tests/js/lib/nav-sections.test.ts`, `tests/js/lib/tool-navigation.test.ts` → `area-navigation.test.ts`, los de cada `*-navigation`

**Interfaces:**
- Consumes: prop `pending` (Task 2).
- Produces: `navSections({ tenant, isStaff, isSuperadmin, inCourse, pending, home })`, con `pending: number | null`, que devuelve las secciones en el orden de Global Constraints. Exporta `peopleNavItems`, `talentNavItems`, `timeNavItems`, `payNavItems`, `listeningNavItems`, `companyNavItems(tenant)`, y cada una recibe `NavTenant | null`.

- [ ] **Step 1: Tests que fallan:**
  - Dueño con todos los módulos: las etiquetas en orden `[home, 'Personas', 'Talento', 'Tiempo', 'Pagos', 'Cumplimiento', 'Escucha', 'Empresa']` y los títulos de cada grupo exactamente como en el spec.
  - Pendientes con `badge` = `pending`, y sin la entrada cuando `pending === null`.
  - Sindicato: Agremiados en Personas, Compensación en Pagos, sin Cumplimiento.
  - Quien solo atiende quejas: solo sus Casos, igual que hoy.
  - Staff: Clientes, Consola, Ventas y Plataforma sin cambio.
  - Un grupo sin entradas no aparece.
- [ ] **Step 2:** `npx vitest run tests/js/lib` → FAIL.
- [ ] **Step 3:** Reagrupa reusando las funciones de cada herramienta (`vacationsNavItems`, `expensesNavItems`, `attendance`, …) sin cambiar su visibilidad. La entrada Pendientes usa el ícono `Inbox` y la ruta `tenant.pending.index` (Wayfinder). Los grupos siguen plegables como hoy (`NavGroup`) y sin ícono de grupo: el ícono va en cada entrada.
- [ ] **Step 4:** Vitest verde, `npm run check`, `types:check`.
- [ ] **Step 5:** Commit «Menú: grupos por área de RH y entrada Pendientes».

### Task 12: Una entrada «Ajustes» por herramienta

**Files:**
- Modify: `resources/js/lib/settings-tools.ts` (`family` → `group: 'Personas' | 'Talento' | 'Tiempo' | 'Pagos' | 'Cumplimiento' | 'Escucha'`; cada enlace lleva su `may: boolean` con el permiso con que hoy se ve en el submenú; se agregan Vacaciones › Importar, Reclutamiento › Ajustes y Privacidad, Ingresos › Ajustes y Quejas › Quiénes atienden), `resources/js/pages/tenancy/settings-tools.tsx` (agrupa por `group`), los `*-navigation.ts` (los hijos de ajustes se reemplazan por un hijo `{ title: 'Ajustes', href: toolSettings(slug, tool), also: [hrefs de sus enlaces] }`)
- Create: `app/Modules/Tenancy/Http/Controllers/ToolSettingsController.php` y su FormRequest, ruta `tenant.tool-settings.show` (`/admin/{tenant}/settings/tools/{tool}`), `resources/js/pages/tenancy/tool-settings.tsx` (encabezado «Ajustes de {herramienta}», tarjetas de enlaces filtradas por `may`)
- Modify: `RoutePermissions` (la ruta pide cualquiera de los permisos con que hoy se ven esos hijos: un mapa `tool → permisos`)
- Test: `tests/js/lib/settings-tools.test.ts`, los tests de cada navegación, `tests/Feature/Tenancy/ToolSettingsPageTest.php`, humo en Browser

- [ ] **Step 1: Tests que fallan:**
  - Un rol con `view-vacations` y sin `manage-vacations` ve el hijo «Ajustes» de Vacaciones; la página le muestra Políticas y no Configuración ni Importar (lo que hoy ve igual).
  - El submenú de Vacaciones es exactamente Resumen, Solicitudes, Calendario, Saldos, Ajustes.
  - `GET` a la página de ajustes sin ningún permiso de esa herramienta → 403; con una herramienta inexistente → 404; otra empresa → 404.
  - Configuración › Por herramienta (dueño) lista también las entradas nuevas, agrupadas con los grupos nuevos.
- [ ] **Step 2:** Correr → FAIL.
- [ ] **Step 3:** Implementa. «Ajustes» se enciende en las páginas de sus enlaces (`also`, `activeChild`), y la miga dice «{Herramienta} › Ajustes».
- [ ] **Step 4:** Verde, humo de `tenancy/tool-settings`.
- [ ] **Step 5:** Commit «Menú: los ajustes de cada herramienta en una entrada».

### Task 13: Migas con los grupos nuevos

**Files:** `resources/js/lib/leave/trail.ts`, `expenses/trail.ts`, `recruitment/trail.ts`, `hiring/onboarding-trail.ts`, `engagement/trail.ts`, `surveys/trail.ts`, `hooks/use-engagement-routes.ts`, `pages/organization/org-chart.tsx`, `org-chart-quality.tsx`, `pages/expenses/index.tsx`, `request.tsx`, `pages/compensation/scenarios.tsx`, y cualquier miga de Asistencia o de cumplimiento que nombre una familia; sus tests en `tests/js/lib/**/trail.test.ts` y Browser.

- [ ] **Step 1:** Los tests de cada miga esperan el grupo nuevo (Vacaciones/Asistencia → «Tiempo», Gastos/Compensación → «Pagos», Reclutamiento → «Talento», Ingresos/Organigrama → «Personas», Clima/Pulso/Encuestas → «Escucha») → FAIL.
- [ ] **Step 2:** Reemplaza los textos. Si hoy está repetido, saca el nombre del grupo de una sola constante exportada junto a `nav-sections.ts`.
- [ ] **Step 3:** Corre `grep -rn "Cumple la norma\|Escucha a tu gente\|Ordena tu operación" resources/js app tests | grep -v landing`: solo deben quedar la landing y `ToolContent`.
- [ ] **Step 4:** Commit «Migas: los grupos por área».

### Task 14: Barra del celular

**Files:** `resources/js/lib/mobile-tabs.ts`, `resources/js/components/mobile-tab-bar.tsx`, `tests/js/lib/mobile-tabs.test.ts`

- [ ] **Step 1:** Tests: dueño → `['panel', 'pending', 'more']`; sin fuentes → `['panel', 'more']`; quien solo atiende quejas → `['complaints', 'more']` (como hoy); `currentTab` en `/pending` → `pending` → FAIL.
- [ ] **Step 2:** `MobileTab` gana `{ key: 'pending'; title: 'Pendientes'; item: NavItem }` (con el conteo); salen `compliance` y `operation`.
- [ ] **Step 3:** Verde. Commit «Celular: Panel, Pendientes y Más».

### Task 15: Roles y permisos por los grupos nuevos

**Files:** `resources/js/lib/permission-areas-data.ts` (`SECTIONS` = General + los 7 grupos; cada `AREA.section` reasignado según el menú), `permission-areas-hiring.ts`, `components/tenancy/area-sections.tsx` (comentario), `tests/Fixtures/permissions/areas.json` si guarda secciones, `tests/js/lib/permission-areas.test.ts`, `PermissionAreasTest`

- [ ] **Step 1:** Test: el orden de las secciones y de las áreas es el del menú (Asistencia en Tiempo, Vacaciones en Tiempo, Gastos y Compensación en Pagos, …) → FAIL.
- [ ] **Step 2:** Reasigna. Commit «Roles: permisos agrupados como el menú».

### Task 16: Página de inicio por rol en el orden nuevo

**Files:** `app/Modules/Tenancy/Support/StartRoute.php` (`MENU` en el orden nuevo; su comentario), `tests/Fixtures/navigation/menu-order.json`, `menu-order.test.ts`, `StartRouteMenuOrderTest`

- [ ] **Step 1:** Actualiza el fixture al orden del menú nuevo (Panel, Empleados, Organigrama, Ingresos, Accesos, Reclutamiento, Asistencia, Vacaciones, Compensación, Gastos, NOM-035, NOM-037, Ley Silla, Clima, Pulso, Encuestas, Quejas, Centros de trabajo, Configuración; la bandeja no es un destino de inicio). Corre los dos tests de orden → FAIL.
- [ ] **Step 2:** Reordena `MENU`. Agrega un test: un rol de Contabilidad sin Panel aterriza en Gastos.
- [ ] **Step 3:** Commit «Inicio: el orden del menú nuevo».

### Task 17: «Ver todos» desde el Panel

**Files:** `resources/js/components/tenancy/dashboard-urgencies.tsx`, su test (Vitest o Feature del dashboard).

- [ ] **Step 1:** Test: con `pending` no nulo, la tarjeta muestra el enlace «Ver todos» a `tenant.pending.index`; sin `pending`, no → FAIL.
- [ ] **Step 2:** Implementa. Commit «Panel: enlace a Pendientes».

### Task 18: Humi sabe de los pendientes

**Files:** `app/Modules/Assistant/Tools/GetMyPending.php` (registro como las demás herramientas de Humi), su test, `app/Modules/Assistant/README.md`

**Interfaces:** consume `PendingInbox::counts(User)` por un contrato público. Si Assistant no puede importar `Tenancy\Support`, expón `Tenancy\Contracts\PendingCounts` (`counts(User): array<string,int>`) implementado por `PendingInbox`.

- [ ] **Step 1:** Tests: la herramienta responde los conteos por herramienta, con etiquetas en español («4 solicitudes de vacaciones por atender»); nunca un nombre, título de queja ni `href`; es vacía para quien no tiene fuentes → FAIL.
- [ ] **Step 2:** Implementa. `ModuleCoverageTest` sigue verde. Commit «Humi: tus pendientes».

### Task 19: Documentación y cierre

**Files:** `docs/design-system/componentes/Sidebar.md`, `docs/design-system/design-system.md`, `DESIGN.md` si nombra las familias del menú, `docs/design-system/propuestas-y-contradicciones.md`, y este spec, donde la construcción lo haya corregido.

- [ ] **Step 1:** Actualiza los docs: el menú por áreas, la bandeja, «Ajustes» por herramienta y la barra del celular.
- [ ] **Step 2:** Corre `/impeccable critique` y `/impeccable polish` sobre Pendientes, la página de ajustes y el menú. Revisa en el navegador en claro y oscuro a 320, 375, 768, 1024, 1350 y 2000 px, junto al diseño aprobado.
- [ ] **Step 3:** Corre `composer mutate:changed` hasta que pase (≥ 95; un mutante vivo pide un test, nunca bajar `--min`).
- [ ] **Step 4:** Corre la suite local completa antes de cualquier push (`composer ci:check`, por la regla del dueño de no empujar sin la suite verde).
- [ ] **Step 5:** Commit de docs. Reporta al usuario y pregunta «¿Creo el PR?».
