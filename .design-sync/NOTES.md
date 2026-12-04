# /design-sync notes — Humetría

- **Humetría is an app, not a library.** `node .design-sync/build-dist.mjs` (cfg.buildCmd) plays the library build: it
  writes `.ds-sync/pkg/` (package.json named `humetria`, `dist/index.js`, `dist/index.d.ts` + `dist/types/`,
  `dist/styles.css`, `fonts/`) from `resources/js/components/ui` and `resources/js/components/humetria` only. It never
  writes under `resources/`. The converter then runs with `--entry ./.ds-sync/pkg/dist/index.js --node-modules ./node_modules`.
- **Run `composer worktree:setup` first on a fresh clone/worktree**: `resources/js/lib/results.ts` imports Wayfinder's
  generated `@/routes/...` (gitignored, made by `npm run build`), and Figtree is self-hosted by the app build
  (`public/build/assets/figtree-*.woff2`, from `laravel-vite-plugin/fonts` + Bunny). build-dist stops with
  `[BUILD_DIST]` when the routes are missing.
- **Tailwind is compiled by build-dist**, with `@tailwindcss/node` + `@tailwindcss/oxide`, over `resources/js/**` and
  `.design-sync/previews/**`. A class used only in a preview exists only after build-dist runs again: after editing
  previews, run build-dist, then the converter (or the driver). Utility classes the app never uses are NOT in
  `bundle.css` (the design agent must use existing classes or inline styles: see conventions).
- `use-phone-field.ts` uses Vite's `import.meta.glob` for the flags: build-dist inlines the 3x2 SVGs from
  `country-flag-icons` as data URLs (adds ~bundle weight).
- `tsc` emits declarations with 3 known type errors (shadcn `sidebar`/`skeleton`/`spinner` CSS-var and Lucide prop
  types); emit continues (`noEmitOnError: false`). Types like `PageFact` stay as names in the per-component `.d.ts`.
- Name clashes pinned in `componentSrcMap`: `ChoiceField` (also `components/compensation/choice-field.tsx`) and
  `RowMenu` (also `components/interventions/row-menu.tsx`) → the `humetria/` ones.
- Group `general` = `components/ui` (shadcn); `humetria` = `components/humetria`.
- Overlay components use `overrides.<Name>: {cardMode: single, viewport}` so the open state renders in the card.
- Guidelines published: `docs/design-system/*.md` (incl. `propuestas-y-contradicciones.md`, which says itself it is not a
  rule) and `docs/design-system/humi/03-ui-spec.md`. Per-component docs: `docs/design-system/componentes/<Name>.md`
  (`docsDir`).
- Chromium for the render check: the cached `chromium-1248` (playwright 1.64.1, installed in `.ds-sync`).

## Previews (first sync, 2026-11-25)

- 108 authored previews in `.design-sync/previews/` (core set, then every standalone piece, as the owner chose); the ~95 left (all
  shadcn sub-parts like `DialogTitle`, shown inside their parent) ship on the floor card.
- `Logo` loads `/brand/<file>.svg` from `public/`: build-dist inlines `public/brand/*.svg` as data URLs in the bundle
  (esbuild onLoad on `humetria/logo.tsx`); the app file is untouched.
- Tooltip users (`LevelBar`, `BarMeter`, `Tooltip`) are wrapped in `TooltipProvider` inside their previews; the app
  mounts one at its root. No global `cfg.provider`.
- Inertia `Link` and `<Form>` render without a page context: `CountTabs`, `Pagination`, `UrgencyList`, `FormSheet`,
  `FormDialog` and `AreaFilter` take plain props (`{ action, method }` for a form).
- `usePage()` throws outside Inertia's app. `PlanLimitNotice`, `SupportLink` and `RouteHumiCard` read shared props
  (`support.email`, `tenant.trade_name`, `tenant.can.use_assistant`): build-dist rewrites their `usePage` import to a
  `humetria-page` shim that falls back to `globalThis.HumetriaPage.props`; their previews set it at module top. The app
  files are untouched and behave the same in the app.
- `InstallGuide` reads `navigator.userAgent` on mount: its preview redefines it per cell (iPhone, Android, in-app
  browser). Works because cells render in order.
- `NewVersionBanner` is `position: fixed`: its preview frame uses `transform: translateZ(0)` to keep it in the cell.
- `GlideChips`' hover chip needs the app's `<LazyMotion features={domMax}>`; a preview importing `motion/react` gets a
  second framer-motion copy, so only the current chip is shown.
- `DayCalendar`, `RangeCalendar`, `MonthGrid` live in `components/ui/picker.tsx`; previews pin `min`/`max` so the
  screenshot does not move with today's date. `DateRangePicker` is never shown open (no `open` prop).
- `SidebarMenuButton` with `tooltip` needs `TooltipProvider`; the `Sidebar` preview is a static copy of the app's
  sidebar (inset variant, real group names) at 1000x640.
- `PosterPage` needs `lg` (controls left, sheet right): `viewport: 1280x900`. `PosterQr`/`PosterPage` previews inline
  real QR SVGs made once with the installed `qr` package.
- `RowMenu` has no `open` prop: its preview opens it on mount with a native keydown Enter on `[data-slot="row-menu"]`.
- Radix focuses the first field of an open `Dialog`/`Sheet`; the `ui` previews pass
  `onOpenAutoFocus={(e) => e.preventDefault()}`; the humetria form ones keep the app's focus (selected text shows).
- Classes missing from the compiled CSS met while authoring: `text-[10px]`, `max-w-[360px]`,
  `grid-cols-[minmax(140px,180px)_112px_minmax(0,1fr)]`: previews switched to existing classes or inline styles.
- `StackedTable` turns rows into cards only below `md`; its card captures at desktop width, so only the table shows.
- `Select` stays in grid mode: no open-dropdown cell.

## Frames (added before the first publish)

- build-dist also exports 9 frame files (`FRAMES` list): `AppSidebarLayout` (the whole panel frame), `AppSidebar`,
  `AppSidebarHeader`, `AppBreadcrumbs`, `MobileTabBar`, `CompanyMark`, `PersonFrame`, `WorkerFrame`, `PortalTabBar`.
  Group `marcos` comes from the stub `.design-sync/docs/marcos.md` (docsMap); `WorkerFrame`/`PortalTabBar` keep the
  path group `worker-access` because their source is found under that folder.
- Every `@inertiajs/react` import in the bundle goes through a wrapper whose `usePage` falls back to
  `globalThis.HumetriaPage = { url, props }` (shape: `resources/js/types/global.d.ts` sharedPageProps). Previews set it at
  module top: an owner of «Aceros del Norte» with every module and permission, `brand: null`. `AppSidebarLayout` stories
  set `sidebarOpen` in their own body (AppShell reads it once on mount). Humi, first-steps, command palette and
  impersonation docks render without errors.
- Phone frames: the card area is ~340 px of a 390 px viewport, and fixed bars attach to the viewport, so the previews
  wrap them in a box with `transform: translateZ(0)` and draw the phone with CSS `zoom` (0.9–0.94).
- `CompanyMark` with a company brand is not shown (would need `brand` in that file's page props).

## Re-sync 2026-11-28

- main added the shared prop `demoGuide` (the demo's guide). Every preview that builds `HumetriaPage.props` and the
  conventions snippet set `demoGuide: null`: left `undefined`, a frame reads `guide.finished` and `AppSidebarLayout` renders
  an empty root. A new shared prop in `resources/js/types/global.d.ts` needs the same line in those previews and in
  `conventions.md`.
- `Humi` and `HumiAvatar` have authored previews; `HumiCrown` and `HumiEyes` (its parts) ship on the floor card.
- `cardMode: column` for `ArcMeter`, `ChoiceField`, `Humi`, `PosterQr`, `RouteInspectionCard`, `StageBar`, `ToolIcon`, and
  `single` (`OverTheApp`) for `NewVersionBanner`: the render check flagged them `[GRID_OVERFLOW]`.

## Re-sync 2026-11-28 (rama de estabilización del DS)

- `WorkerFrame` moved to `components/worker-frame.tsx` (beside `PersonFrame`): build-dist's `FRAMES` list names it there. A
  frame file that moves stops build-dist with ENOENT: fix its path in `FRAMES`.
- New pieces with authored previews: `BottomSheet` (`single`, 420x560), `ChosenChip`, `ClearFiltersAction` (sets
  `HumetriaPage.url` with `?q=…&area=…`), `Kbd`, `KpiCard` (`column`), `OptionCard`, `OptionCardGroup` (`column`), `Quote`,
  `StepNumber`. Gone from shadcn's sidebar: `SidebarGroupAction`, `SidebarGroupContent`, `SidebarInput`,
  `SidebarMenuAction`, `SidebarMenuSkeleton`, `SidebarRail`, `SidebarSeparator`.
- `FormSheet` has `wide` (880 px from 1024 px, fields and what they do side by side): story `WideWithPreview`; its viewport
  is 1200x640 so `lg` applies.
- The page container is `gap-8 px-4 py-6 md:px-10 md:py-8` (ConsolePagesDesignTest); `conventions.md` follows it.
- `guidelinesGlob` names each guideline file: `docs/design-system/auditoria-*.md` is an audit record (findings closed in
  this branch), not a rule, and a `*.md` glob would publish it. A new guideline in `docs/design-system/` goes into that list.
- The live design system held a hand-made `KpiCard` (README + preview) from the move out of claude.ai/design; the owner
  agreed to replace it with the code's (`--take-over`).

## Re-sync 2026-11-29 (main tras #188, acabado fino y movimiento)

- New pieces from #188 with authored previews: `CountingFigure`, `DiscardChangesDialog` (`single`, 720x420), `MovingList`,
  `SteadyText`. On the floor card on purpose: `MotionProvider` (a provider, draws nothing), `OptionalMark` (shown inside
  `Label` with `optional`) and `PhoneSheet` (the phone side of `BottomSheet`, whose preview shows it).
- `CountingFigure` counts on mount: captured mid-count it differs every run and clears its grade. Its preview passes
  `ready={false}`, which holds the final text at rest.
- Publishing needs every sent file read first; `bundle.js` (~4 MB) does not fit one context: split it with
  `split -b 460000` in the scratchpad and read the parts in parallel subagents (plus one for CSS, types, guidelines, notes).

## Known render warns

- Floor-card components flagged `[RENDER_BLANK]`/`[RENDER_THIN]` with no authored preview (e.g. `InputOTPSeparator`,
  `SidebarMenuSkeleton`, `PickerButton`, `IconTile`, `DocumentPreview`, `PersonHeading`, `PosterPage`,
  `QuestionHeading`, `ReportLinkBar`): unauthored, not failures.

## Re-sync risks

- A new shared Inertia prop (`global.d.ts` sharedPageProps) the frame reads breaks the frame previews and the
  conventions snippet until it is added there (see Re-sync 2026-11-28).

- build-dist parses exports with regexes (`export default function X`, `export function|const X`, `export { … }`): a
  component exported another way is silently left out. Compare `entry: N exports` against the last run.
- Wayfinder routes and fonts come from `npm run build`; a stale `public/build` ships stale fonts.
- The app runs React 19; the bundle vendors it (the artifact page's own React is 18).

## Re-sync 2026-11-30 (rama marca compartida; publicado después desde main, ver abajo)

- Stopped before publishing on purpose: the branch merges origin/main (#184–#200) first, and the final /design-sync runs
  after that merge. Anchor was `ANCHORED` (remote true); the driver verdict was `ok` with these previews built and graded.
- build-dist inlined `/brand/${x}.svg` only for a bare identifier; Logo's `tone` uses `/brand/${tone === 'light' ? light : dark}.svg`,
  which stayed a dead `/brand/…` URL in the bundle. The regex now takes any expression inside `${…}`.
- New authored previews: `Seal` (linked, image only, fixed `tone`), and the expenses pieces main brought: `DayBars`,
  `TrendLine`, `SegmentedBar` (`column`), `SegmentedControl`, `Switch`, `SwitchField` (`column`), `SaveBar` (`column`),
  `PesosInput`, `GroupedList`, `GroupHeading`, `ListRow`, `StackedMxn` (its «MXN» shows only below `md`, so the desktop
  capture shows the amount alone: expected).
- `Logo` gained a `FixedTone` cell. `CompanyMark` gained brand cells (`BrandLogo`, `BrandLogoOnDark` — the white plate of
  CompanyLogoImage when there is no dark logo —, `BrandWithoutLogo`): each cell sets `HumetriaPage.props.brand` in its own
  body before CompanyMark reads it (the logo is an inline SVG data URL). A dark page in a preview is a `dark` box with
  `bg-background`.
- `brand` (shared prop) is optional and may now carry `appIcon`/`shortName`; `brand: null` stays valid for the frames and
  the conventions snippet, so nothing else changed there.
- `components/login-form.tsx` (shared login form) is NOT exported: it is not in build-dist's `FRAMES` list. Adding it is a
  decision for the owner (it posts to Fortify routes and would need plain props or the page shim).

## Re-sync 2026-11-30 (main tras #203 marca compartida y #204 menú por área; publicado, versión 14)

- Run from a fresh worktree on main: `composer worktree:setup` first (vendor, .env, `npm run build` for Wayfinder routes and fonts),
  then stage `.ds-sync/` and install `esbuild ts-morph @types/react playwright@1.64.1` there (Tailwind comes from the app).
- 20 components graded: the 7 frames changed by #204 (menu by RH area: Personas, Tiempo, Pagos, Cumplimiento, Escucha, Empresa)
  plus 13 new (Seal and the expenses pieces). No preview edits were needed.
- The artifact moved under us once between LIST and `_files.json` (the type's own files updated): re-LIST until both versions match.
- Publishing needs every sent file read in full. `bundle.js` (~4.35 MB): `split -b 460000`, `fold -w 400` each part, one reader
  subagent per part (a reader given several parts falls back to grep and does not read them whole); one more each for `bundle.css`,
  for `index.d.ts` + `_ds_sync.json` + the previews, and for the READMEs and guidelines.

## Re-sync 2026-12-03 (rama asistencia-ui-ux-review, con main hasta #246; publicado `1796360822-3875`)

- `/design-sync` no se puede invocar desde un agente (la skill es solo para el usuario): las vistas previas se prepararon
  antes y el dueño corrió la skill. Se publicaron 30 archivos, sin borrar nada; `check` quedó `CLEAN` (500 de 500).
- Piezas desde la versión 14 (`c7a1de84b`): nuevas con preview escrita `SettingOverride` (heredada, propia, bloqueada, solo
  lectura), `SlashAddress` (caja angosta: corta solo tras una diagonal) y `PosterCompany` (lee `brand` de la página: cada
  celda lo pone antes, como `CompanyMark`; el logo es un SVG inventado en línea). `WeekRibbonBar` es la barra de un día de
  `WeekRibbon` y va en la tarjeta del piso a propósito (su preview es la de `WeekRibbon`).
- Cambiadas, con celda nueva: `StackedTable` (`CardsBelowXl`, `below="xl"`: tarjetas hasta 1280 px, así que la captura de
  escritorio sí las muestra), `FileDropZone` (`look="outline"` junto al principal), `PrintButton` (`href`: abre el documento
  impreso). Cambiadas que sus previews ya muestran sin tocarlas: `InputOTP` (casillas separadas con `gap-2`), `FormDialog` y
  `FormSheet` (no cierran si el servidor rechaza con aviso: `@/lib/flash-toast` entra al bundle), `ConfirmDialog` (regresa el
  foco), `DialogFooter` (`max-sm:-bottom-6`), `SwitchField` (`onCheckedChange`), `PosterQr` (usa `SlashAddress`), `WeekRibbon`.
- Props compartidas nuevas de main: `filmsUrl` (ningún marco la lee), `conversations` y `conversationNotices` (opcionales;
  `useConversationsUnread` lee `deferredProps?.…`, que el shim deja `undefined`: el menú no muestra la entrada). No hizo falta
  tocar los marcos ni el snippet de `conventions.md`. `FRAMES` no cambió de ruta.
- Las piezas hechas a mano en claude.ai que no están en el código (`CampaignCard`, `Cover`, `EncuestaEscritorio`,
  `EncuestaMovil`, `Field`, `Icon`, `PanelRH`, `Progress`, `RadioGroup`, `ReportHeader`, los README de `assets/`, etc.) se
  quedan: el plan en modo patch las deja como están (`leftAloneNotFromThisBuild`), no hace falta preguntar mientras
  `remove` sea 0.
- `InputOTP` y `FileDropZone` van con `cardMode: column` (`[GRID_OVERFLOW]`).
- Lectura previa a publicar: `bundle.js` en partes de `split -b 460000` + `fold -w 400`, un lector por parte. Hay tramos
  densos (banderas y SVG en base64): decirle al lector que lea en bloques de 200 líneas (100 si Read lo rechaza) y que la
  parte entera cabe en su contexto.
