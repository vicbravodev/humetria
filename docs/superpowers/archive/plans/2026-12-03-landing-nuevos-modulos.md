# Cuatro herramientas nuevas en la landing — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** La landing vende Reclutamiento, Ingreso de personal, Gastos y viáticos y Encuestas, cada una con página, SEO y
película, bajo cuatro familias.

**Architecture:** Dos entregas. La primera hace seguro el regreso nocturno (consola de demos tolerante y revisiones
externas contra el commit servido). La segunda extiende lo que ya existe: una clase `ToolContent` por herramienta y sus
altas en las listas; la plantilla `pages/tool.tsx` no cambia.

**Tech Stack:** Laravel + Inertia/React (SSR), Pest, GitHub Actions, Remotion (`video/`), ElevenLabs, Cloudflare R2.

**Spec:** `docs/superpowers/specs/2026-12-03-landing-nuevos-modulos-design.md`

**Ramas:** la entrega 1 sale de `main` en su propia rama (`claude/landing-regreso-seguro`) y lleva el spec y este plan;
la entrega 2 sale de `main` cuando la 1 ya se fusionó. La entrega 1 no tiene interfaz: no espera al lienzo.

## Global Constraints

- TDD; los tests que fijan «nueve herramientas» o tres familias cambian porque el dueño cambió el comportamiento.
- Código, rutas y claves en inglés; textos es-MX. Sin dependencias nuevas. Sin supresiones de PHPStan ni de TS.
- Un commit = un comportamiento, sin atribución. El PR se abre solo cuando el dueño dice «crea el PR».
- Nada de la entrega 2 se programa sin el lienzo aprobado, y no se fusiona antes de que la entrega 1 esté en producción.
- Créditos de voz y subida a R2: se piden al dueño en su momento.
- Tests acotados mientras se trabaja; cada entrega cierra con `composer mutate:changed` en verde.

| Clave         | Nombre              | Dirección                     | Familia              | Capturas / película |
| ------------- | ------------------- | ----------------------------- | -------------------- | ------------------- |
| `recruitment` | Reclutamiento       | `reclutamiento-y-seleccion`   | `talent`             | `recruitment`       |
| `onboarding`  | Ingreso de personal | `ingreso-de-personal`         | `talent`             | `onboarding`        |
| `expenses`    | Gastos y viáticos   | `gastos-y-viaticos`           | `operations`         | `expenses`          |
| `surveys`     | Encuestas           | `encuestas`                   | `listening`          | `surveys`           |

Familias en orden: `compliance`, `listening`, `talent` («Talento», «Del candidato al primer día»), `operations`.

## Review Focus

1. Una solicitud guardada con una herramienta que el código no conoce: la consola la muestra tal cual, sin 500 (tarea 1).
2. Preparar la demo con `expenses.sat_enabled=true` no encola ninguna consulta al SAT (tarea 4).
3. Preparar la demo dos veces seguidas: no choca el UUID de CFDI ni quedan archivos o filas (tarea 4).
4. El menú con trece herramientas en 320 px: se llega a la última y a la guía desplazando (tarea 10).
5. Subir el número de `films_url` con un archivo faltante (claro u oscuro, mp4/webm/jpg): se comprueba antes (tarea 6).

---

# Entrega 1: el regreso nocturno queda seguro

### Task 1: La consola de demos tolera una herramienta desconocida

**Files:**
- Create: `app/Modules/Demos/Support/DemoToolsCast.php`
- Modify: `app/Modules/Demos/Models/DemoRequest.php` (cast y `@property`), `app/Modules/Demos/Http/Controllers/DemoRequestConsoleController.php:88`
- Test: `tests/Feature/Demos/DemoRequestConsoleTest.php`

**Interfaces:** Produces `DemoToolsCast implements CastsAttributes` — `get(): Collection<int, Tool|string>` (el `Tool` si
existe, si no la cadena guardada); `set()` guarda la lista de valores. La fila de la consola escribe `label()` o la cadena.

- [ ] **Step 1: Test que falla.** `it('shows a tool this version does not know as it is stored, in the list and the board')`:
  crea una solicitud, quita el check `demo_requests_tools_valid` dentro de la prueba, pone `tools` a
  `["nom_035","future_tool"]` con `DB::table`, y afirma 200 y `tools === ['NOM-035', 'future_tool']` en ambas vistas.
- [ ] **Step 2:** `php artisan test --compact tests/Feature/Demos/DemoRequestConsoleTest.php` → falla con `ValueError`.
- [ ] **Step 3:** Implementa el cast, declara `mutates(DemoToolsCast::class)` en el test.
- [ ] **Step 4:** `php artisan test --compact tests/Feature/Demos` y PHPStan → verde sin tocar otras aserciones.
- [ ] **Step 5:** Commit «La consola de demos muestra una herramienta que no conoce en lugar de fallar».

### Task 2: Cada revisión externa usa los archivos del commit que revisa

**Files:**
- Modify: `.github/workflows/synthetic.yml`, `.github/workflows/promote.yml`, `docs/operations/despliegue.md`
- Test: `tests/Unit/ProductionDeploymentTest.php`, `tests/Unit/PromoteWorkflowTest.php`

**Interfaces:** `check-landing.mjs` no cambia; cambia desde qué checkout se corre.

- `synthetic.yml`: paso `Qué commit sirve producción` (lee `app-revision` con el mismo `sed` de `promote.yml`), luego
  `actions/checkout` (mismo pin) con `ref` a ese sha y el mismo `sparse-checkout`. Sin revisión legible: `ref` vacío
  (`main`), para que la alarma siga sonando con producción caída.
- `promote.yml`: antes de «Revisar staging antes de promover», checkouts de `outputs.target` en `path: target` y de
  `outputs.previous` (si no está vacío) en `path: previous`, ambos antes de «Promover» (si fallan, no se ha tocado nada).
  Staging y «Comprobar producción» corren `target/scripts/synthetic/check-landing.mjs`; el regreso corre el de `previous/`.

- [ ] **Step 1: Tests que fallan:** `synthetic.yml checks production with the files of the commit it serves`;
  `checks each version with its own files`: los dos checkouts existen con esos `ref`, van antes de `Promover`, y cada
  `run` apunta a su carpeta. Las aserciones existentes que fijan la ruta del script se actualizan: cambió el comportamiento.
- [ ] **Step 2:** `php artisan test --compact tests/Unit/ProductionDeploymentTest.php tests/Unit/PromoteWorkflowTest.php` → falla.
- [ ] **Step 3:** Edita los workflows; escribe en `despliegue.md` que cada versión se revisa con sus propios archivos.
  Comprueba que `deploy.yml` hace checkout del commit que publica; si no, mismo arreglo con su test.
- [ ] **Step 4:** Mismo comando más `tests/Unit/OperationsDocsTest.php tests/Unit/CiCodeChangedTest.php` → verde.
- [ ] **Step 5:** Commit «Producción, staging y el regreso se revisan con los archivos de su propio commit».

**Cierre de la entrega 1:** `composer mutate:changed` en verde; preguntar «¿Creo el PR?».

---

# Entrega 2: las cuatro herramientas

### Task 3: Lienzo aprobado (sin código)

- [ ] Lienzo en Claude Design con el design system «Humetría»: menú con cuatro familias (≥ 1024 px y 320 px), sección de
  herramientas, hero, las cuatro páginas completas con su texto (esquema `Page` de `App\Http\ToolPages`), color
  `family-talent` y `-soft` en claro y oscuro (≥ 4.5:1), cuatro iconos, textos de privacidad y de planes, roadmap, y los
  guiones de las cuatro películas y la línea del hero sin número.
- [ ] Entregar el enlace y esperar el visto bueno. Los textos aprobados son la fuente de las tareas 5 a 11.

### Task 4: La empresa demo cuenta Gastos y Encuestas

**Files:**
- Create: `database/seeders/Demo/Stories/{ExpensesStory,SurveysStory}.php`
- Modify: `database/seeders/Demo/DemoWorkspaceRunner.php` (`stories()`: «Gastos», «Encuestas», tras «Ingreso»), `docs/operations/demo.md`
- Test: `tests/Feature/Demo/DemoStoriesTest.php`, `tests/Feature/Demo/DemoResetTest.php`

**Interfaces:** `implements DemoStory { tell(DemoContext $context): void }`; solo Actions, Models y Enums de los módulos.

- Secuencia de Gastos, con las Actions reales: `SaveCategory` → `SavePolicy` → `SaveCenters` → `SubmitRequest` (persona)
  → `DecideAsManager` (su jefe) → `ReleaseAdvance` (contabilidad) → `AddProofLine` → `AttachReceipt` → `SubmitProof` →
  `ReviewLine` y `MarkPaid` (contabilidad). Nadie aprueba lo suyo y quien decide en contabilidad necesita una persona
  activa con su correo o ser el dueño de respaldo (`AccountingStep`): copiar los actores de la prueba de camino feliz.
- Secuencia de Encuestas: `CreateSurvey` → `SaveDraft` → `CreateApplication` → `LaunchApplication` → `SubmitResponse`
  → `CloseApplication`. La anónima cerrada lleva al menos 40 respuestas (textos desde 10, recomendación desde 30).
- Gastos: módulo y centros encendidos, política, un anticipo en revisión, uno liquidado, un reembolso pendiente y pagado;
  comprobantes CFDI con el RFC del centro y UUID nuevo en cada preparación. Mientras adjunta:
  `config()->set('expenses.sat_enabled', false)` y restaurar en `finally`.
- Encuestas: concede `custom_surveys` (como lo hace la consola), una encuesta anónima cerrada sobre el mínimo, una
  identificada y una aplicación abierta.

- [ ] Tests que fallan: `tells expenses with requests in each tab`; `never queues a SAT check while preparing the demo`
  (SAT encendido, `Queue::fake([VerifyCfdi::class])`, `assertNotPushed`, y el config vuelve a `true`);
  `leaves every invoice not consulted` (`sat_status` null); `grants custom surveys and tells a closed anonymous survey`;
  `prepares twice without leftovers`. Ningún correo sale a las personas ficticias.
- [ ] `php artisan test --compact tests/Feature/Demo` → falla; implementar; verde; un commit por historia.

### Task 5: Capturas

**Files:** Create `public/images/tools/{recruitment,onboarding,expenses,surveys}-NN-{pantalla}-{light|dark}.webp` y `-10-…-mobile.webp`.

- [ ] Con la demo preparada, capturar al mismo tamaño que las de `org-chart-*`: por herramienta, tres pasos y las de sus
  bloques de `features` aprobados en el lienzo, claro y oscuro, y una de celular. Commit.

### Task 6: Películas

**Files:** Create `video/src/presentations/{recruitment,onboarding,expenses,surveys}/{script.json,scenes.tsx,index.tsx}`,
`video/voice/manifest.<id>.angie.json`, `chapters.<id>.json`; Modify `video/src/Root.tsx`,
`video/src/presentations/hero/{script.json,scenes.tsx,index.tsx}`.

- Nombres: `humetria-{recruitment,onboarding,expenses,surveys}`. Estándar: `video/docs/MOTION-KIT.md`.

- [ ] Guiones tal como se aprobaron; `estimate_only` y pedir el gasto de créditos.
- [ ] Voz, `voice-master.mjs`, escenas, `npm run types:check`, `qa-layout.mjs <Composición> <id> dark` en verde por pieza.
- [ ] El dueño oye las tomas; `render-film.mjs`, `chapters.mjs`; anotar `timing`, `duration` y fecha. Un commit por pieza.
- [ ] Preguntar si Dokploy (staging y producción) fija `FILMS_URL`; con permiso, subir a `films/2` según `video/README.md`,
  «Subirla a R2», **antes** de que ninguna página las pida. Comprobar con `curl -I` los seis archivos (`.mp4 .webm .jpg`,
  y `-light`) de cada película (las 11 actuales más las 4 nuevas): todos 200.
- [ ] `config/app.php` (`films_url` → `films/2`): test del default, falla, cambiar (o la variable, si Dokploy la fija),
  verde, commit.

### Task 7: Reclutamiento de punta a punta, con la familia Talento

**Files:**
- Create: `database/migrations/2027_02_22_100000_widen_demo_request_tools_for_new_modules.php` (fecha: la siguiente a la última que haya en `main`), `app/Http/ToolContent/Recruitment.php`
- Modify: `app/Modules/Demos/Enums/Tool.php`, `app/Http/{ToolPages,IndexablePages,SsrPages}.php`, `public/sitemap.xml`,
  `app/Modules/Blog/Support/BlogTools.php`, `resources/js/components/landing/{landing-tools,landing-families,tools-section,footer-tools,hero-families,landing-hero}.ts(x)`,
  `components/humetria/tool-icon.tsx`, `types/blog.ts`, `lib/blog-family.ts`,
  `components/landing/tools-menu-panel.tsx` (la cuarta columna según el lienzo; hoy `sm:grid-cols-3` en 880 px), `resources/css/app.css`,
  `video/src/presentations/blog-cover/{index.tsx,icons.ts}`, `tests/Ssr/fixtures/landing-expected.json`
- Test: `tests/Feature/ToolPagesTest.php`, `IndexablePagesTest.php`, `RouteSecurityTest.php`, `SsrPagesTest.php`,
  `Demos/{DemoRequestTest,DemoRequestStorageTest}.php`, `tests/Unit/{DesignSystemTest,Blog/ArticleParserTest}.php`,
  `tests/Browser/{ToolPagesTest,LandingTest}.php`

**Interfaces:** Produces `Tool::Recruitment = 'recruitment'` (etiqueta = nombre de la tabla), ruta `tools.recruitment`,
`FamilyKey 'talent'`, `.family-talent`, `ToolIconName` `recruitment`. La migración admite ya los cuatro valores nuevos
(mismo patrón que `constrainTools` de `2027_01_26_100000`; `down()` falla si hay filas con ellos).

- [ ] Tests que fallan: fila `recruitment` en los datasets de `ToolPagesTest`; `stores each of the new tools`;
  `refuses an unknown tool in the database`; token `family-talent` con contraste; familia `talent` en el hero y el blog.
- [ ] Correr esos archivos → fallan. Implementar con el texto del lienzo; `Page.film` = `humetria-recruitment`.
  Regenerar wayfinder y `npm run build`.
- [ ] Verde, incluida la prueba de humo Browser de `/reclutamiento-y-seleccion`. Commit.

### Task 8: Ingreso de personal · Task 9: Gastos y viáticos · Task 10: Encuestas

Cada una repite la tarea 7 con su fila de la tabla (sin migración, familia ni token), su clase
`App\Http\ToolContent\{Onboarding,Expenses,Surveys}`, su caso de `Tool` y su icono, test primero y un commit.

- Límites del texto (spec, «Qué dice cada página»): Ingreso, el acuse no sustituye la firma en papel; Gastos, no mueve
  dinero y el SAT informa sin bloquear; Encuestas, nunca «anónima» sin nombrar el modo identificado, y su `title` y `h1`
  no compiten con `/clima-laboral`.
- [ ] Task 8: test, falla, implementa, verde, commit.
- [ ] Task 9: test, falla, implementa, verde, commit.
- [ ] Task 10: test, falla, implementa, verde, commit. Además, prueba Browser a 320 px:
  `the tools menu reaches all thirteen tools and the guide on a phone`.

### Task 11: Cuentas, planes y privacidad dicen la verdad

**Files:** Modify `components/landing/{tools-section,tools-menu-panel,hero-film,landing-faq,compliance-section,landing-families}.ts(x)`,
`lang/es/seo.php`; Test `tests/Browser/LandingTest.php`, test de SEO de la home en `tests/Feature`.

- Todo número de herramientas sale de `TOOLS.length` (en letra, con un mapa en `lib/`, con su test en `tests/js/lib`);
  `hero-film.tsx` describe sin número.

- [ ] Tests que fallan: la landing dice «trece»; la pregunta de planes nombra Reclutamiento e Ingreso en los tres, Gastos
  en Integral y Encuestas por cotización; la sección de confidencialidad nombra Guía I, encuestas identificadas y «5 por
  omisión»; no queda «RH nunca ve respuestas individuales» sin su excepción.
- [ ] Falla; textos del lienzo; verde; commits separados: cuentas, planes, privacidad.

### Task 12: Roadmap

**Files:** Modify `components/landing/roadmap-content.ts`, `lang/es/seo.php`; Test: la prueba Browser/Feature del roadmap.

- [ ] Test que falla: no aparecen «Reclutamiento» ni «Expediente y onboarding» como futuros; «Integraciones» no dice SSO.
  «Jornada de 40 horas» e «Igualdad laboral» quedan según el lienzo, tras comparar con Asistencia y la evidencia NMX.
- [ ] Falla; implementa; verde; commit.

### Task 13: Cierre

- [ ] Docs: `DESIGN.md`, `docs/design-system/`, `docs/operations/ssr.md`, `docs/blog/README.md`, `docs/brand-kit/copys.md`.
- [ ] `grep -rniE "nueve|nine" resources/js app lang docs/operations docs/blog` sin restos sobre herramientas.
- [ ] `composer test:ssr`; `/impeccable critique` y `polish`; navegador claro y oscuro a 320, 375, 768, 1024, 1350 y 2000.
- [ ] Poner el lienzo al día; `/design-sync` (o decir en el PR que queda pendiente).
- [ ] `composer mutate:changed` en verde; preguntar «¿Creo el PR?».
