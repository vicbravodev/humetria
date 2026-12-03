# Cuatro herramientas nuevas en la landing

Gastos, Reclutamiento, Ingreso y Encuestas personalizadas ya están construidas y la landing no las vende. Pasan a ser
servicios visibles, cada una con su página, su SEO y su película, con la misma estructura que las nueve actuales.

## Objetivos

- Trece herramientas en el menú, la sección de herramientas, el formulario de demo, el pie y el blog.
- Cuatro páginas nuevas indexables, pintadas en el servidor, medidas como las demás, con JSON-LD (software, preguntas,
  video, migas) y capturas reales de la empresa demo en claro y oscuro.
- Cuatro películas narradas nuevas y el video principal regrabado.
- El roadmap público deja de anunciar como futuro lo que ya existe.

No entra: página propia para Humi o SSO, rediseño de la plantilla de herramienta, precios, funciones nuevas en los módulos (solo la
tolerancia de la consola de Demos y los valores nuevos de `Tool`).
Fracasa si una página promete algo que el código no hace o las nuevas se ven de segunda frente a las nueve.

## Decisiones del dueño (2026-12-03)

1. Las cuatro llevan página.
2. Todas salen con película.
3. Cuarta familia en el menú: **Talento**.
4. El roadmap se corrige como parte de este trabajo.

## Enfoques

- **A (elegido): extender lo que existe.** Una clase en `App\Http\ToolContent` por herramienta y sus altas en las listas;
  la plantilla `pages/tool.tsx` no cambia. Es la «estructura similar» que se pidió.
- **B: plantilla nueva o más corta para las nuevas.** Menos material que producir, pero dos niveles de página y dos
  plantillas que mantener. Descartado.

## Las cuatro herramientas (propuesta mía)

| Clave (Demos) | Nombre           | Dirección                  | Familia            | Planes (catálogo v2)           |
| ------------- | ---------------- | -------------------------- | ------------------ | ------------------------------ |
| `recruitment` | Reclutamiento    | `/reclutamiento-y-seleccion` | Talento          | Jornada, Cumplimiento, Integral |
| `onboarding`  | Ingreso de personal | `/ingreso-de-personal`     | Talento            | Jornada, Cumplimiento, Integral |
| `expenses`    | Gastos y viáticos | `/gastos-y-viaticos`      | Personas y sueldos | Integral                       |
| `surveys`     | Encuestas        | `/encuestas`               | Escucha a tu gente | ninguno: por cotización        |

Familias, en orden: Cumple la norma (4), Escucha a tu gente (3), Talento (2, «Del candidato al primer día»), Personas y
sueldos (4). Talento estrena color (`family-talent` y su `-soft`, claro y oscuro, texto ≥ 4.5:1), que se elige en el lienzo.
La página no menciona planes ni precios salvo que las nueve actuales lo hagan.

## Qué dice cada página, y qué no puede decir

Fuente de cada afirmación: el README del módulo y sus criterios. El texto se revisa en el lienzo.

- **Reclutamiento** (`docs/normas/reclutamiento`, `nmx-r-025`): requisición, vacante y página de empleos de la empresa,
  proceso con entrevistas y scorecard, oferta, contratación; privacidad y retención de candidatos (ARCO). La IA apoya y
  nunca decide (C-10, C-11). No promete posiciones en Google ni «certificación» en igualdad.
- **Ingreso** (C-13 a C-18 de reclutamiento): expediente, documentos y su revisión, contrato del art. 25 LFT listo para
  firmar, acuse con la llave. El acuse **no sustituye** la firma en papel (C-16).
- **Gastos** (`docs/normas/gastos`): anticipos y reembolsos, aprobación por la línea de mando, contabilidad, CFDI leído y
  consultado ante el SAT, tablero. Humetría **no mueve dinero**; el estado del SAT informa y no bloquea (C-10).
- **Encuestas** (README de `Surveys`): constructor, anónimas o identificadas, enlace personal, abierto, QR y tableta,
  resultados con mínimo por grupo. Nunca «anónima» sin decir que existe el modo identificado.

Preguntas frecuentes, «antes y después», para quién, relacionadas y dirección en la guía de cada una: mismo esquema
`@phpstan-type Page` de `App\Http\ToolPages`.

## Capturas

La empresa demo ya tiene historia de Reclutamiento e Ingreso. Faltan Gastos y Encuestas: se agregan
`ExpensesStory` y `SurveysStory` en `database/seeders/Demo` (la demo recibe la concesión de `custom_surveys`). Mismas
convenciones de nombre en `public/images/tools` (`{herramienta}-NN-{pantalla}-{light|dark}.webp`, `-mobile` para celular).

## Películas

- Cuatro piezas nuevas en `video/src/presentations/{recruitment,onboarding,expenses,surveys}`, con el estándar de
  `video/docs/MOTION-KIT.md`: cuatro capítulos, voz Angie `eleven_v4`, claro y oscuro, `qa-layout` en verde.
- El hero (`hero/script.json`) dice «nueve herramientas»: se regraba esa línea **sin número** (para no regrabar con la siguiente herramienta), se revisan sus escenas y se renderiza.
- Los guiones se aprueban en el lienzo **antes** de gastar créditos de voz (estimado: alrededor de 1,600; se confirma con
  `estimate_only`). El dueño oye las tomas antes del render final.
- Se suben a una carpeta nueva de R2 (`films/2`, copiando lo que no cambió) y sube el default de `films_url`. La subida
  se pide al dueño en su momento y debe ocurrir antes del merge, porque staging ya las pedirá. Antes, comprobar si
  Dokploy fija `FILMS_URL`: si lo hace, cambiar el default no basta y hay que cambiar la variable.

## Qué cambia en la app

- Demos: `Demos\Enums\Tool` y una migración que ensancha el check `demo_requests_tools_valid`, fechada después de
  `2027_02_21_100000`. El código anterior lee `tools` con `AsEnumCollection`: tras un regreso nocturno, una solicitud con
  un valor nuevo haría fallar (500) la consola de demos. Por eso va primero, ver «Entrega».
- `ToolPages` (`SLUGS`, `CONTENT`) y cuatro clases `ToolContent`; `IndexablePages`, `SsrPages`, `public/sitemap.xml`,
  lista pública de `RouteSecurityTest` (`Analytics::measuredRoutes()` ya se deriva de `ToolPages`).
- `Blog\Support\BlogTools`: las cuatro claves.
- Frontend: `landing-tools.ts`, `landing-families.ts`, menú, sección de herramientas, formulario de demo, pie; los textos
  «nueve» de TypeScript salen de `TOOLS.length` (menú, sección, preguntas); descripción SEO de la home en `lang/es/seo.php`.
- Roadmap: se quitan «Reclutamiento» y «Expediente y onboarding»; «Integraciones» queda en API y directorio con
  Microsoft 365 y Google Workspace (el SSO ya existe). La descripción SEO del roadmap se revisa igual.
- Iconos: cuatro nuevos en `components/humetria/tool-icon.tsx` (`ToolIconName`) y su copia en
  `video/src/presentations/blog-cover/icons.ts`; se dibujan en el lienzo (decisión mía).
- También enumeran las nueve: `hero-film.tsx`, `tools-menu-panel.tsx`, `footer-tools.tsx`, el mapa de capturas de
  `tools-section.tsx`, `FamilyKey` y `FAMILY_CLASS`, `BlogTools` (guarda la familia: `talent` debe vestir el blog),
  `video/src/Root.tsx`, `tests/Ssr/fixtures/landing-expected.json`, `LandingTest`, ambos `ToolPagesTest`,
  `DesignSystemTest` (tokens `family-*`).
- Demo: `docs/operations/demo.md` y sus tests; `DemoWorkspaceRunner` corre las dos historias nuevas (el borrado ya descubre solo
  las tablas con `tenant_id`) y cada preparación concede `custom_surveys`.
- `ExpensesStory` **no consulta al SAT** (en producción `EXPENSES_SAT_ENABLED=true` y preguntaría por CFDI
  inventados): apaga `expenses.sat_enabled` solo mientras adjunta (`AttachReceipt` lo lee ahí y es el único que encola
  `VerifyCfdi`) y lo restaura en un `finally`, sin tocar el módulo; un test afirma que preparar la demo no encola la
  consulta. Las facturas quedan «no consultado»: no se pinta «Vigente» sobre algo que nadie consultó. El RFC receptor es
  el del centro de la persona. El reinicio ya borra los archivos (`expense_files` está en `billing.storage_disks`).
- Pregunta frecuente de planes (`landing-faq.tsx`), decisión mía: se reescribe según el catálogo v2. Reclutamiento e
  Ingreso en los tres planes, Gastos en Integral, Encuestas por cotización (Integral deja de decir «todo» sin matiz). Esa
  respuesta es la única mención de planes; las páginas nuevas siguen a las actuales.
- «Jornada de 40 horas» e «Igualdad laboral» (cruza con la evidencia NMX-R-025 de Reclutamiento, sin prometer
  certificación) del roadmap, decisión mía: cada una se compara con lo que ya existe y queda solo lo que falte
  (se quita si no falta nada); el texto final se ve en el lienzo.
- Alarma externa: `synthetic.yml` (cada 15 minutos) y la revisión tras un regreso (`promote.yml`) comparan
  **producción** contra `tests/Ssr/fixtures` de `main`. Con trece en la fixture, producción con nueve fallaría desde el
  merge hasta la promoción (y sin fin si regresa). Cada revisión usa la fixture del commit que ese entorno sirve: lee su
  `app-revision` y trae la fixture de ese sha (`synthetic.yml` hoy solo baja la de `main`). La de staging (`deploy.yml`)
  revisa el commit recién publicado y se comprueba que siga cuadrando. Entra antes que la fixture nueva.
- Textos actuales que dejan de ser ciertos (decisión mía, se ven en el lienzo): `compliance-section.tsx` y la pregunta
  «¿Quién puede ver las respuestas?» prometen que RH nunca ve respuestas individuales y grupos de «5 o más». Pasan a
  nombrar las excepciones identificadas (Guía I y encuestas creadas así) y el mínimo que fija la empresa (5 por
  omisión, sin prometer ocultar con 1). El subtítulo «Confidencial por diseño» de Escucha se revisa con ese criterio, y
  el de «Personas y sueldos» nombra Gastos. El título «Nueve herramientas, un solo lugar» sale de la cuenta.
- Más lugares que enumeran herramientas o familias: `hero-families.tsx`, `landing-hero.tsx`, `resources/css/app.css`
  (`.family-talent`), `types/blog.ts` (`BlogFamily`), `video/src/presentations/blog-cover/index.tsx` (`FAMILY`,
  `BLOG_TOOLS`), `video/src/presentations/hero/{scenes,index}.tsx`, `docs/blog/README.md`, `docs/operations/ssr.md`,
  `docs/brand-kit/copys.md`; tests `ArticleParserTest`, `DemoRequestTest`, `SsrPagesTest`.
- Docs: `DESIGN.md`, `docs/design-system/` (color de familia), `docs/operations/ssr.md`; `/design-sync` al final.
- Humi ya tiene lector para los cuatro módulos.

## Proceso

1. Lienzo en Claude Design con los componentes de «Humetría»: menú con cuatro familias, sección de herramientas, las
   cuatro páginas con su texto, guiones de las películas, roadmap; claro y oscuro, celular y escritorio. Se construye
   solo con el visto bueno del dueño.
2. TDD. Los tests que fijan nueve herramientas cambian porque el dueño cambió el comportamiento esperado.
3. Cierre: `/impeccable critique` y `polish`, revisión en navegador a 320–2000 px, `composer mutate:changed` en verde.
4. Entrega: **pendiente de que el dueño elija**.
   - **Dos PRs (recomendado):** el primero, solo (a) que la consola de demos tolere un valor de `tools` que no conoce
     (se prueba guardando uno y abriendo la consola; ni `Tool` ni migración, porque `ToolPagesTest` ata `Tool` a
     `ToolPages::SLUGS`) y (b) el arreglo de la alarma externa. Ya promovido a producción una noche, todo lo demás.
     Cuesta una noche, y los dos arreglos quedan probados en producción antes de necesitarlos.
   - **Un PR:** la alarma se arregla igual dentro de él. Si la promoción de esa noche falla la revisión (hasta 10
     minutos en producción) y regresa, y en ese rato llegó una solicitud con una herramienta nueva, la consola de demos
     (solo superadmin) da 500 hasta volver a promover. La solicitud no se pierde.
   - En ambas, un regreso a mano a una versión anterior a la tolerancia también da 500.

## A criterio de quien construya

Reparto de commits, qué pantallas capturar, escenas de cada película dentro del estándar y el orden de las trece en las
listas (por familia).
