# Auditoría del design system — 26 de noviembre de 2026

**Base auditada:** `origin/main` en `d202f996` (merge del PR #173, `claude/design-system-consolidado`), revisada en un worktree aparte el 2026-11-26. Esta versión reemplaza la anterior, que se hizo sobre una rama 114 commits detrás de main.

**Alcance:** todo el frontend de la app (`resources/js`): el marco y el sidebar, la configuración y el acceso, y las páginas de los seis grupos de módulos de abajo. Se comparó contra el DS del repo (`docs/design-system/`: `design-system.md`, `tokens.json`, `tokens-shadcn.md`, `componentes/*.md`, `propuestas-y-contradicciones.md`) y contra el DS publicado.

**Fuera de alcance:** el sitio público (landing, blog, páginas de herramientas), los correos, los videos de Remotion y el backend. No se editó código: este documento solo reporta.

**Criterio de severidad** (se aplica por regla, no por gusto):

- **alta:** falla de WCAG (contraste de control < 3:1, texto < 4.5:1, operación por teclado, foco sin estilo visible o ring al 50 %); área táctil < 44 px en una acción principal, en la encuesta o en el portal de la persona; portal o encuesta fuera de su marco (WorkerFrame/PersonFrame/SurveyShell) o que cambia de marco entre estados; riesgo comunicado sin RiskLevel.
- **media:** pieza del DS que falta o se duplica a mano (PageHeader, Notice, EmptyState sin siguiente paso, FormSheet para formularios largos, ConfirmDialog al borrar, CountTabs, Pagination); área táctil < 44 px en un control secundario del panel; color o tipografía fuera de tokens/escala visible; ancho de página indebido.
- **baja:** pulido (espaciado, radios, tamaños de KPI dentro de rango, textos), consistencia menor. También cuentan como pulido la opacidad sobre un token del DS (`bg-muted/50`, `bg-accent/40`) y la franja de acento (`border-l-*`): el color sigue siendo del token. El tracking fuera del token sí es tipografía (media).

Las contradicciones del DS se cuentan aparte (sección 3) y no entran en los conteos de hallazgos.

Cada hallazgo propuesto como **alta** se confirmó abriendo el archivo en el worktree de main. Los nueve defectos existen, pero uno (el id repetido de `telework/route-before`) bajó a baja en la revisión: quedan **8 altas** (ver «Descartados al verificar», al final).

Las áreas táctiles de 40 y 36 px se cuentan como alta por la regla de 44 px del DS (`design-system.md:15` y `:62`) aplicada a la encuesta y al portal, no por un criterio WCAG AA (2.5.8 pide 24 px; los 44 px de 2.5.5 son AAA).

---

## 1. Veredicto

El sidebar ya no «se ve distinto» en main: el encabezado pinta `CompanyMark` (`app-sidebar.tsx:78` y `:87`), `Sidebar.md` coincide con el DS publicado, y la comparación viñeta por viñeta (sección 4) da «cumple» en medidas, plegado, activo, hover, submenú y `MobileTabBar`. En el marco no hay altas: quedan tres medias en el sidebar (contador del submenú, pastilla «Consola», barra de `NextObligationCard`), ocho en configuración, seguridad, acceso y la página de error, pulido y decisiones de documentación. En total hay **160 hallazgos: 8 altas, 103 medias y 49 bajas**. Las 8 altas son de dos tipos: **portales fuera de `WorkerFrame`** (4 altas en cinco lugares; tres de ellos cambian de marco según haya datos o no) y **foco y área táctil puntuales** (botones de 40 px en la encuesta NOM-035 y de 36 px en una foto del portal, por debajo de la regla de 44 px del DS; un anillo de foco al 50 %; y el lector de QR, que no mueve ni retiene el foco). Lo medio se repite por patrón: encabezados propios en lugar de `PageHeader`, altas largas en diálogos en lugar de `FormSheet`, estados vacíos sin siguiente paso, y `Notice`, `Badge`, `RowMenu` y `ChoiceField` rehechos a mano. Varias de esas desviaciones nacen de que el DS no decide (tipografía de 17/22/26 px, `KpiCard`, contenedor de página, si `risk-*` vale para avisos y plazos): por eso la Ola 1 son decisiones, no código.

---

## 2. Qué corrigió main respecto a la auditoría anterior

Main corrigió **8** de los hallazgos de la auditoría anterior. La tabla sale de la columna Origen de las tablas de hallazgos: **Siguen** son las filas `previo` y **Nuevos** las filas `nuevo`, y Siguen + Nuevos da el total de la sección 8. **Cambiaron** es un subconjunto de Siguen (siguen, pero distintos) y no se suma aparte.

| Grupo | Corregidos en main | Siguen | Cambiaron (dentro de Siguen) | Nuevos | Total |
|---|---:|---:|---:|---:|---:|
| Marco de la app y sidebar | 3 | 17 | 0 | 3 | 20 |
| NOM-035 | 2 | 25 | 0 | 6 | 31 |
| NOM-037 y Ley Silla | 0 | 31 | 1 | 1 | 32 |
| Escucha | 2 | 24 | 5 | 0 | 24 |
| Operación | 1 | 18 | 2 | 8 | 26 |
| Administración y portal | 0 | 23 | 1 | 4 | 27 |
| **Total** | **8** | **138** | **9** | **22** | **160** |

Aparte de lo que corrigió main, tres filas previas salieron de las tablas en esta revisión: los usos de `risk-*` en avisos y plazos de NOM-037 y Ley Silla, de clima y quejas, y el bloque de `nom035-route-before`. El DS no tiene la regla en la que se apoyaban; pasaron a la sección 3 como decisión pendiente. No son correcciones de main.

Lo corregido:

- **Sidebar:** el encabezado pinta `<CompanyMark className="h-16" humetriaClassName="h-7" />` y, plegado, `kind="symbol"` (`app-sidebar.tsx:78/87`).
- **`Sidebar.md`:** ya dice `CompanyMark` arriba, activo en `card` con anillo de 1 px y peso 500, grupos `NavGroup`; coincide con `ui/sidebar.tsx:471`.
- **`PersonFrame`:** el encabezado del portal pinta `CompanyMark` con safe-area y `NewVersionBanner` (`person-frame.tsx:64`).
- **Radio de tarjeta:** `Card.md`, `design-system.md:63` y `tokens.json` dicen `radius-xl` (14 px), igual que `ui/card.tsx` y la utilidad `card`. Lo cerraron dos grupos.
- **Marcas en marcos públicos e informes:** `SurveyShell`, `PublicShell`, los `PortalShell`, `PersonShell`, `ReportHeader` y `shared-report` ya usan `CompanyMark`, y Humetría solo aparece como sello. Lo cerraron NOM-035 y Escucha.
- **«Composición y espacio»:** la sección ya está en `design-system.md:67`, con el contenedor de página y la regla diálogo / panel lateral / página.

Cambiaron sin cerrarse: los `PortalShell` de NOM-037, Escucha y Vacaciones ya firman con `CompanyMark`, pero siguen siendo marcos propios; `report-figure` bajó de 34 a 28 px. `tenant-logo-dialog` ya estaba en la auditoría anterior (pie y `Spinner` a mano, para `FormDialog`); con #171 pasó a ser el diálogo de marca blanca y ahora va como hallazgo de `FormSheet`.

---

## 3. Contradicciones del DS

Estas no cuentan como hallazgos: el código sigue a una fuente y choca con otra, o el DS no decide. Cada una pide una decisión de Victor.

| Tema | Qué dice cada fuente | Qué hace el código | Decisión para Victor |
|---|---|---|---|
| Grupos del sidebar | `Sidebar.md` (main) y el DS publicado: grupos con `NavGroup` | `nav-group.tsx` y `lib/nav-sections.ts` | **Sin contradicción en main.** Nada que decidir. |
| Radio de tarjeta | `Card.md`, `design-system.md:63`, `tokens.json` y DS publicado: `radius-xl` (14 px) | `ui/card.tsx` y `card`: 14 px | **Resuelto en main.** Solo quedan tarjetas hechas a mano en 10 px (bajas). |
| Filas del sidebar en pantallas bajas | `design-system.md:62` y `Sidebar.md:7`: `touch-min` 44 px. `Sidebar.md:12`: con 900 px de alto o menos, filas de 36 px | `app-sidebar.tsx:100` baja a `h-9` (36 px) | Elegir 44 o 36. Si gana 44, quitar `h-9` o extender el área táctil con un pseudo-elemento. |
| Empresa sin logo en el sidebar | `Sidebar.md:5`: `CompanyMark` con el logo «o sus iniciales». `design-system.md:148`: sin logo, iniciales **y nombre** | El encabezado pinta iniciales y nombre (`company-initials-mark.tsx:17-30`) y justo debajo `TenantSwitcher` repite iniciales y nombre (`tenant-switcher.tsx:26/38`) | Elegir qué pinta el encabezado sin logo (solo iniciales, o nada) y alinear las dos fuentes. |
| Contador del grupo plegado (hueco del DS) | `Sidebar.md:6`: plegado, el grupo «muestra la suma de los contadores», sin decir el color. `Sidebar.md:8` habla del contador de un elemento, no del grupo | `nav-group.tsx:42` lo pinta neutro (`bg-sidebar-accent text-sidebar-foreground`) | No es un choque: falta documentarlo. Decidir si el contador del grupo va neutro o en `primary` sobre `accent`, y escribirlo en `Sidebar.md:6`. |
| Celular (marco del panel) | Ninguna fuente choca: `MobileTabBar` y el sidebar plegado cumplen | — | **Sin contradicción en main.** |
| «Atrás» en el portal | `design-system.md` («Marcos › Portal»): `CompanyMark` a la izquierda, «Mi portal» o «Atrás» a la derecha | `person-frame.tsx:54-65`: con `back`, «Atrás» va a la izquierda y la marca a la derecha | Decidir el lado (izquierda como iOS, o derecha como dice el doc) y alinear. |
| Paleta ⌘K | `CommandPalette.md:8`: abre al 18 % del alto | `command-palette.tsx:107`: `top-[12vh]`, `rounded-[14px]`; kbd con `rounded-[5px] h-[18px]` | Corregir el doc o el código (`top-[18vh]`, `rounded-xl`). |
| Descripción de `PageHeader` (17 px) | `tokens.json`: body 16/24 y body-lg 18/28; no hay 17 | `page-header.tsx:37`: `text-[17px] leading-6`, copiado en `results-overview`, `policy-accordion`, `report-incise`, `supporting-row`, `write-publish` y los botones grandes del portal (`punch-button`, `week-confirm-button`) | Agregar un paso `lead` 17/24 a la escala, o llevar `PageHeader` a body-lg. |
| Otros pasos tipográficos (22/30, 26/34) | Escala 13/14/16/18/20/24/30/36. `propuestas-y-contradicciones.md` («Escala del portal»): títulos de 24 px. El README publicado de `WorkerFrame` usa `text-[26px] leading-[34px]` de ejemplo | `SheetTitle` en 22/30 (`correction-sheet.tsx:44`); títulos del portal y la encuesta en 26/34 en decenas de archivos | Elegir: 24/32 (`PersonHeading`) y corregir el README de `WorkerFrame`, o crear un token de 26. Los hallazgos de títulos de 26 px dependen de esto. |
| Título de `ReportHeader` | `ReportHeader.md`: título 44/52. `tokens.json` llega a display 36/44 | `report-header.tsx:46`: `md:text-[44px] md:leading-[52px]` | Agregar 44/52 como paso del informe, o llevar `ReportHeader.md` a display. |
| `KpiCard` y `text-kpi` | `KpiCard.md` y el DS publicado documentan `KpiCard`; `tokens.json` tiene `kpi` 32/40 | No hay `KpiCard` en `components/humetria` ni `--text-kpi` en `app.css`; cada módulo arma su cifra (28 a 48 px) | Crear `KpiCard` y `text-kpi`, o quitar `KpiCard` del DS. Los hallazgos de tamaño de KPI (bajas) dependen de esto. |
| Alto de las pestañas | `design-system.md:62`: `touch-min` 44 px como alto de pestañas. `Tabs.md:9` y `propuestas-y-contradicciones.md`: 38 px | `count-tabs.tsx:54`: 38 px visibles y área táctil extendida a 44 | Documentar «38 px visibles, 44 px de área táctil» en `design-system.md:62`. |
| Contenedor de página | `design-system.md:71`: `gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16` y `w-full` | Casi todo el panel y la consola usa `md:py-8` sin `w-full`; solo unas pocas páginas siguen la regla | Elegir `md:py-8` (lo que hace la app) o `md:pt-8 md:pb-16`. Las bajas de contenedor dependen de esto en la parte de `pt/pb`; los `gap-6`, `gap-7`, `gap-9` y `gap-10` son desvíos de todas formas. |
| Humi: movimiento y áreas | `design-system.md:15` y `:123`: 44 px siempre y el movimiento «nunca se mueve solo». `humi/03-ui-spec.md:72` y `:109`: parpadeo suave opcional y 44 px solo en móvil | Bucles `humi-bob`, `humi-look` y `humi-blink` (`app.css:693-708`); botones de 32 a 40 px desde md/xl | Escribir la excepción de Humi en `design-system.md`, o añadir `touch-hit` y quitar los bucles. |
| `risk-*` fuera de la escala de riesgo | `design-system.md:44` y `:241`: el riesgo se muestra siempre con `RiskLevel`, nunca con un `Badge` de color; ninguna línea limita `risk-*` a `RiskLevel`. `Badge.md:6`: `success` y `destructive` usan tonos de `risk-bajo` y `risk-alto`. `UrgencyList` usa `border-risk-alto` (`humetria/urgency-list.tsx:20`). `design-system.md:254` pide `risk-medio-bg` para el aviso del informe 7.7 | `risk-*` en avisos, plazos y acuerdo: `telework/route-before.tsx:16`, `seating/route-before.tsx:11`, `telework/supporting-row.tsx:34`, `accident-timeline.tsx:29`, `tenancy/nom035-route-before.tsx:17`, `delete-user.tsx:25`; en clima `distribution-bar.tsx:8-12`, `share-bands.tsx:5`, `recommendation-bands.tsx:8`, `trend-sparkline.tsx:34`; en quejas `before-card.tsx:21,24`, `due-bar.tsx:27`, `inbox-due.tsx:29`, `case-deadline.tsx:29`, `coverage-receivers.tsx:13,16` | ¿Se permite `risk-*` para avisos y plazos? Si no, primero escribir la regla en el DS y alinear `Badge.md`, `UrgencyList` y `design-system.md:254`; solo entonces estos usos cuentan como hallazgos. |

---

## 4. Sidebar y marco en detalle

**Resumen.** Main cerró lo que hacía que el sidebar se viera distinto (3 hallazgos previos). No hay altas en el marco. La tabla de abajo compara cada viñeta de `Sidebar.md` con el código de main: casi todo cumple; quedan tres hallazgos (contador del submenú, radio de la tarjeta de la empresa, hover de un padre abierto), una contradicción (filas de 36 px) y dos huecos de documentación (color del contador del grupo; grupos de staff).

**`Sidebar.md` contra el código** (rutas bajo `resources/js/`):

| `Sidebar.md` | Qué pide | Resultado | Evidencia |
|---|---|---|---|
| :5 | `CompanyMark` arriba: logo o iniciales; fuera de una empresa, Humetría | Cumple; sin logo, contradicción | `components/app-sidebar.tsx:78` y `:87`. Sin logo: sección 3, «Empresa sin logo en el sidebar» |
| :5 | `TenantSwitcher`, tarjeta de 56 px | Cumple el alto; radio fuera de token (hallazgo baja) | `components/tenant-switcher.tsx:26` (`min-h-14`) y `:38` (`h-14`); `rounded-[10px]` en las dos |
| :6 | Primer grupo sin título; los demás, `NavGroup` | Cumple | `components/app-sidebar.tsx:103-118`; `components/nav-main.tsx:89-108` |
| :6 | `NavGroup`: fila de 44 px, ícono de la familia, texto 600, chevron que gira 90° | Cumple | `components/nav-group.tsx:34` (`h-11`, `font-semibold`, ícono `size-5`) y `:47` (`rotate-90`) |
| :6 | Guía de 1 px en `sidebar-border` | Cumple | `components/nav-group.tsx:51` (`ml-[21px] border-l border-sidebar-border`) |
| :6 | Empieza abierto si contiene la página actual | Cumple | `components/nav-group.tsx:30`; `components/nav-main.tsx:90-95` |
| :6 | Plegado, muestra la suma de los contadores | Cumple la suma; el color no está documentado (hueco) | `components/nav-main.tsx:103`; `components/nav-group.tsx:39-46`. Sección 3, «Contador del grupo plegado» |
| :7 | Elemento de 44 px, ícono de 20 px en `muted-foreground`, texto 16/400 | Cumple (salvo pantallas bajas, ver :12) | `components/ui/sidebar.tsx:471` (`text-base font-normal`, `[&>svg]:size-5`, `text-muted-foreground`) y `:480` (`h-11`) |
| :7 | Activo: `card`, anillo de 1 px en `sidebar-border`, 500, ícono en `sidebar-primary` | Cumple | `components/ui/sidebar.tsx:471` |
| :7 | Hover en `secondary` | Cumple; un padre abierto cambia a `sidebar-accent` (hallazgo baja) | `components/ui/sidebar.tsx:471` (`hover:bg-secondary`; `data-[state=open]:hover:bg-sidebar-accent`) |
| :8 | Contador de un elemento en `primary` sobre `accent` (`SidebarMenuBadge`) | Cumple en los elementos; el padre de un submenú lo rehace (hallazgo media) | `components/nav-main.tsx:79-81`; `components/ui/sidebar.tsx:574-582` (`bg-accent text-primary`). A mano: `components/nav-submenu.tsx:41-46` |
| :9 | `variant="inset"`: panel con `radius-xl`, borde `sidebar-border` y `shadow-raised` | Cumple | `components/app-sidebar.tsx:63`; `components/ui/sidebar.tsx:307` |
| :10 | `collapsible="icon"`, ⌘B (Ctrl+B), cookie `sidebar_state` | Cumple | `components/app-sidebar.tsx:64`; `components/ui/sidebar.tsx:26`, `:32`, `:85` y `:99` |
| :10 | Plegado: 44 × 44 px y nombre en tooltip | Cumple | `components/ui/sidebar.tsx:471` (`size-11!`) y `:535`; `components/nav-main.tsx:65` |
| :10 | Plegado: se ocultan los títulos de grupo y `NextObligationCard` | Cumple | `components/nav-main.tsx:89` (sin `NavGroup` plegado); `components/next-obligation-card.tsx:20` |
| :11 | `NavUser` abre su menú hacia arriba | Cumple | `components/nav-user.tsx:48` (`side="top"`) |
| :12 | Con 900 px de alto o menos, filas de 36 px | Contradicción con `touch-min` 44 px | `components/app-sidebar.tsx:100`. Sección 3, «Filas del sidebar en pantallas bajas» |
| :13 | En el celular, `MobileTabBar`; el sidebar solo como `Sheet` desde «Más» | Cumple | `components/mobile-tab-bar.tsx:20` y `:50`; `components/ui/sidebar.tsx:180-182` |
| Submenú :19 | Padre sin fondo propio, con `aria-expanded` | Cumple (el hover abierto es el hallazgo de :7) | `components/nav-submenu.tsx:36-37` (`CollapsibleTrigger` de Radix pone `aria-expanded`) |
| Submenú :19 | Abierto: ícono en `sidebar-primary`, 600, chevron hacia abajo | Cumple | `components/nav-submenu.tsx:37` |
| Submenú :19 | Empieza abierto en cualquiera de sus páginas | Cumple | `components/nav-submenu.tsx:34`; `components/nav-main.tsx:47-56` |
| Submenú :19 | Sidebar plegado: el padre es un enlace a su primera página | Cumple | `components/nav-main.tsx:31` y `:46`; el `href` del padre es el del primer hijo (`lib/attendance-navigation.ts:16` y `:20`; igual en `lib/complaints-navigation.ts`) |
| Submenú :20 | Guía de 1 px a 22 px; hijos a 9 px | Cumple | `components/ui/sidebar.tsx:640` (`ml-[22px] border-l pl-[9px]`) |
| Submenú :21 | Hijo: píldora de 40 px, 14/20, 400 en `muted-foreground`; hover `sidebar-accent`; paso de 44 px con área táctil completa | Cumple | `components/ui/sidebar.tsx:684` (`h-10 text-sm leading-5`, `after:-inset-y-0.5`) y `:640` (`gap-1`) |
| Submenú :22 | Hijo activo: `sidebar-accent`, 600, marca de 2 px en `sidebar-primary`, `aria-current="page"` | Cumple | `components/ui/sidebar.tsx:686`; `components/nav-submenu.tsx:68-70` |
| Submenú :22 | Una página interna enciende al hijo del que cuelga | Cumple | `lib/app-navigation.ts:239-241` (`activeChild`, por prefijo) |
| (no está) | Grupos de staff: Consola, Ventas y Plataforma | `Sidebar.md` se quedó atrás: no los nombra, pero `design-system.md:161` sí | `lib/nav-sections.ts:66-81`. Basta copiar a `Sidebar.md` la línea de `design-system.md:161`; no hay decisión pendiente |

**Revisadas sin hallazgos (componentes):** `company-mark`, `company-initials-mark`, `company-logo-image`, `nav-main`, `nav-group`, `lib/nav-sections`, `lib/app-navigation`, `lib/mobile-tabs`, `app-shell`, `app-sidebar-header`, `app-breadcrumbs`, `app-content`, `app-error-boundary`, `mobile-tab-bar` + `mobile-tab-control`, `theme-menu` + `theme-switch`, `impersonation-banner`, `setup-frame`, `reset-link-form`, `reset-link-sent` y los layouts (`app-layout`, `app-sidebar-layout`, `frames`, `frame-modules`, `deferred-layout`, `auth-layout`).

**Páginas del grupo (11), todas con hallazgo:** `dashboard` (contenedor); `error` (`Logo`); `auth/login` y `auth/verify-email` (`Notice` a mano y `auth-heading`); `auth/confirm-password`, `auth/forgot-password`, `auth/reset-password` y `auth/two-factor-challenge` (por `auth-heading`); `settings/profile` (`profile-form`, `delete-user`), `settings/security` (`update-password-form`, llaves de acceso, 2FA) y `settings/appearance` (`theme-choice`), las tres además por `layouts/settings/layout.tsx`.

| Sev. | Origen | Pantalla | Archivo:línea | Regla | Qué hace | Corrección |
|---|---|---|---|---|---|---|
| media | previo | Sidebar: contador del submenú | `components/nav-submenu.tsx:41-46` | `Sidebar.md:8`: contador en primary sobre accent (`SidebarMenuBadge`) | Rehace el badge a mano en `bg-sidebar-accent`, texto heredado y `font-medium` | `SidebarMenuBadge` |
| media | nuevo | Sidebar: pastilla «Consola» (staff) | `components/app-sidebar.tsx:81` | `Badge.md`: variante `warning` existe para «Consola» | `<span>` a mano `h-[26px] rounded-full bg-warning…`, sin punto | `<Badge variant="warning">Consola</Badge>` |
| media | previo | Sidebar: Siguiente obligación | `components/next-obligation-card.tsx:29-37` | `ProgressBar` del DS | Barra dibujada a mano con `width` inline | `ProgressBar` |
| media | previo | Configuración: ancho | `layouts/settings/layout.tsx:55` | Formularios a 880 px, a la izquierda | La tarjeta crece con `flex-[999_1_480px]` hasta llenar el marco | `max-w-[880px]` o excepción en `PageWidthTest` |
| media | previo | Configuración: títulos de sección | `components/settings/theme-choice.tsx:24` | Escala: h3 20/28 | h2 en 18/26; igual en `update-password-form.tsx:25`; `profile-form.tsx` usa `gap-[22px]` (:26) y `pt-[18px]` (:98) | `text-xl`; `gap-5/6`; `pt-4/5` |
| media | previo | Seguridad: códigos de recuperación | `components/two-factor/recovery-codes-list.tsx:48` | Figtree 400/500/600, nada de 700 | `font-bold` | `font-semibold` |
| media | previo | Seguridad: diálogo de 2FA | `components/two-factor/grid-scan-icon.tsx:5` | Sin sombra en tarjetas; `IconTile` para el ícono en mosaico | Pieza del starter kit con `shadow-sm` y rejilla dibujada | `IconTile` |
| media | previo | Seguridad: quitar llave de acceso | `components/passkeys/passkey-item.tsx:51-82` | Borrar → `ConfirmDialog` | `Dialog` armado a mano | `ConfirmDialog`; `delete-user` es candidato a `FormDialog` |
| media | previo | Acceso (login y demás) | `components/auth-heading.tsx:22` | h1 30/38; radios por token | h1 en `text-[28px]`; mosaico `size-[52px] rounded-[14px]` (:17); `auth-promises.tsx` título `text-[32px]` (:49), `rounded-[18px]` (:22), `gap-[18px]` (:52) | `text-3xl`, `rounded-xl/2xl`, `IconTile` |
| media | previo | Verificar correo / Login | `pages/auth/verify-email.tsx:20-26` | Avisos de estado → `Notice` | `<p role="status">` a mano; `login.tsx:34` igual | `Notice` |
| media | previo | Página de error dentro de la encuesta | `pages/error.tsx:51` | `design-system.md:148`: firma `CompanyMark`, nunca `Logo` directo | Con `survey=true` pinta `Logo` aunque ya lee `tenant` (:42); en el panel (:57) también | `CompanyMark` con la empresa cuando la hay |
| baja | previo | Perfil: zona de riesgo | `components/delete-user.tsx:25` | Escala de 4 px; variantes del `Button` | `py-[18px]`; el botón (:41) imita a mano un outline destructivo. El borde `border-risk-alto-bg` no se cuenta: depende de la decisión de `risk-*` (sección 3) | `py-4/5`; variante del `Button` |
| baja | previo | Sidebar: tarjeta de la empresa | `components/tenant-switcher.tsx:26` | Radios por token | `rounded-[10px]` en :26 y :38 | `rounded-lg` |
| baja | previo | Sidebar: etiqueta de grupo y piezas sin uso | `components/ui/sidebar.tsx:402` | `text-caption`; foco `outline-2`; `ease-out` | `text-[13px] leading-[18px]`; `SidebarGroupAction` (:423) y `SidebarMenuAction` (:558) con `ring-2`; `SidebarRail` (:288) `ease-linear`, sin uso | `text-caption`; quitar o alinear las piezas sin uso |
| baja | previo | Sidebar: hover de un padre abierto | `components/ui/sidebar.tsx:471` | Hover en `secondary` | `data-[state=open]:hover:bg-sidebar-accent`; `nav-user.tsx:27` igual | Quitar el override o documentarlo |
| baja | previo | Panel (dashboard) | `pages/dashboard.tsx:39` | Contenedor `gap-8 … md:pt-8 md:pb-16` | `gap-9` y `md:py-10`; `gap-9` otra vez en :47 | `gap-8` |
| baja | previo | Configuración (submarco) | `layouts/settings/layout.tsx:22` | Contenedor; tarjeta `p-6` | `md:py-8`; tarjeta `p-5 md:p-7` (:55) | `p-6` |
| baja | previo | Seguridad: llaves de acceso | `components/passkeys/passkey-item.tsx:77` | Elipsis «…» | `'Eliminando...'`; `passkey-register.tsx:103` `'Registrando...'` | «Eliminando…», «Registrando…» |
| baja | nuevo | Diálogo de empresa en pausa | `components/tenant-blocked-dialog.tsx:51` | El panel tutea | «Su acceso se pausó.» junto a «contacta» (:55) | «Tu acceso se pausó.» |
| baja | nuevo | Error al pintar (AppErrorFallback) | `components/app-error-fallback.tsx:19` | Firma `CompanyMark` | Pinta `Logo` de Humetría en el panel y en la encuesta | Documentar la excepción. Se queda en baja con razón: `AppErrorBoundary` envuelve a la app de Inertia desde fuera (`app.tsx:104`), así que ahí no hay props ni empresa que firmar. `error.tsx` sí lee `tenant` (:42), y por eso su `Logo` es media |

---

## 5. Hallazgos por grupo

### 5.1 NOM-035: campañas, resultados, intervenciones, difusión

**Resumen.** 24 páginas. Main cerró 2 hallazgos previos (radio de tarjeta y marca en los marcos). Las dos altas son `portal-support`, que vive fuera de `WorkerFrame`, y los botones de la encuesta que bajan a 40 px desde md, por debajo de la regla de 44 px del DS (`Button size="lg"` no extiende el área táctil: confirmado en `ui/button.tsx:26`). Lo demás es estructura: `DisclosureHeader` en lugar de `PageHeader`, altas largas en diálogos, estados vacíos sin acción y tipografía propia. Color, foco, tono, cabeceras `muted`, `CountTabs` y paginación cumplen.

**Revisadas sin hallazgos:** `campaigns/trauma`, `disclosure/contents`, `disclosure/page`, `disclosure/policy`.

**Páginas con hallazgo (20):** por su archivo, `campaigns/index`, `campaigns/show`, `results/portal-support`, `results/screenings`, `results/shared-report`, `disclosure/dissemination`, `disclosure/dossier`, `disclosure/policy-version`, `disclosure/poster`, `disclosure/results`, `disclosure/share-results` e `interventions/index`; por sus componentes, `campaigns/survey` (`survey-navigation`, `guide-intro`, `survey-question`, `survey-step`), `results/report` (`report-details-dialog`, `report-header`, `report-kpi`…), `results/show` (`results-overview`, `risk-summary`, `trauma-summary`, `program-card`), `interventions/show` (`program-summary`, `program-rows`, `row-menu`, `action-menu`, `follow-up-dialog`), `disclosure/index` (`disclosure-header`), `disclosure/content-write` (`disclosure-header`, `center-picker`), `disclosure/policy-write` (`policy-write-review`, `publish-dialog`, `center-picker`) y `disclosure/portal-policy` (`portal-policy-intro`).

| Sev. | Origen | Pantalla | Archivo:línea | Regla | Qué hace | Corrección |
|---|---|---|---|---|---|---|
| alta | previo | Encuesta NOM-035 | `components/campaigns/survey/survey-navigation.tsx:38`; `guide-intro.tsx:88` | Área táctil ≥ 44 px en la encuesta | «Siguiente», «Enviar respuestas» y «Empezar» bajan a `md:h-10` (40 px) sin extensión | Quitar `md:h-10` o subir a `md:h-11` |
| alta | previo | `results/portal-support` (portal) | `pages/results/portal-support.tsx:27-62` | Portal dentro de `WorkerFrame` | `<main max-w-[560px]>` propio con `Initials`, «Confidencial» y sello en texto plano; `tests/Unit/PageWidthTest.php:63` la fija como portal («the support message, on a phone») | `WorkerFrame`, como `portal-policy.tsx` |
| media | previo | Difusión: selector de centros | `components/disclosure/center-picker.tsx:83` | 44 px en control secundario | «Quitar {centro}» `size-6` sin `touch-hit` | `touch-hit` |
| media | previo | Intervenciones, difusión | `components/interventions/area-checklist.tsx:37`; `copy-dialog.tsx:43`; `disclosure/publish-dialog.tsx:59`; `covered-items-field.tsx:18` | Opción elegida: borde 2 px y 500; `OptionRows`/`ChoiceField` | Rehacen el estilo con borde de 1 px y sin peso | `OptionRows` o `ChoiceField` |
| media | previo | Nueva evaluación | `components/campaigns/new-evaluation-dialog.tsx:44` | `design-system.md:112-113`: flujo largo o de varios pasos → página propia, y nombra «una evaluación nueva»; `:114-117` ya la anota como deuda | `Dialog` crudo de dos pasos | Página propia |
| media | previo | Informe 7.7 | `components/results/report-details-dialog.tsx:40` | 3+ campos → `FormSheet` | Seis campos en `DialogContent` con scroll interno | `FormSheet` |
| media | previo | Intervenciones, difusión | `interventions/progress-dialog.tsx:38`; `follow-up-dialog.tsx:38`; `disclosure/record-dialog.tsx:37`; `signatures-dialog.tsx:29`; `paper-dialog.tsx:30` | 3+ campos → `FormSheet` | `FormDialog` de 4 a 5 campos | `FormSheet` |
| media | nuevo | Sortear reemplazos | `components/campaigns/replacements-dialog.tsx:35-78` | 1-2 campos → `FormDialog` | `Dialog`, `Form`, pie y `Spinner` a mano | `FormDialog` |
| media | previo | `campaigns/index` | `pages/campaigns/index.tsx:57-63` | `EmptyState` con siguiente paso | «Sin centros de trabajo» sin `action` | Enlace para agregar un centro |
| media | previo | Intervenciones, difusión | `pages/interventions/index.tsx:38`; `components/interventions/program-rows.tsx:52`; `pages/disclosure/results.tsx:29`; `dissemination.tsx:46` | `EmptyState` con siguiente paso | Ninguno lleva `action` | Agregar fila, ir a la política, ir a NOM-035 |
| media | nuevo | `campaigns/show` (personas) | `components/campaigns/people-table.tsx:82-93` | `EmptyState` | Vacío a mano, sin ícono ni acción (sube de baja a media: `EmptyState` faltante) | `EmptyState` con «Quitar filtros» |
| media | previo | Difusión, tamizajes, compartir | `components/disclosure/disclosure-header.tsx:19-31`; `pages/results/screenings.tsx:55-62`; `pages/disclosure/share-results.tsx:33-36` | `PageHeader` en toda página | `DisclosureHeader` duplica `PageHeader` con otro estilo; h1 a mano | `PageHeader` |
| media | previo | Intervenciones | `components/interventions/row-menu.tsx:38-59`; `action-menu.tsx:40-89` | `RowMenu` del DS | `DropdownMenu` a mano | `components/humetria/row-menu.tsx` |
| media | previo | Campañas, resultados | `campaigns/trauma-card.tsx:17`; `results/trauma-summary.tsx:33`; `results/program-card.tsx:39` | `IconTile`/`ToneTile` | Cuadros `size-9 rounded-[10px]` a mano | `ToneTile` e `IconTile` |
| media | previo | Tamizajes, informe | `components/results/screened-row.tsx:41-45`; `report-incise.tsx:27` | Estado en `Badge` | Chips a mano; uno rectangular | `Badge` |
| media | previo | Varias | `campaigns/closed-summary.tsx:29`; `results/risk-summary.tsx:18`; `interventions/program-summary.tsx:30`; `results/report-section.tsx:31`; `report-annex.tsx:98`; `disclosure/policy-write-review.tsx:51`; `portal-policy-intro.tsx:21`; `campaigns/survey/guide-intro.tsx:33`; `survey-done.tsx:21`; `campaigns/work-center-card.tsx:40`; `pages/interventions/index.tsx:50` | Escala h1/h2/h3/h4/body-lg | 22/32, 28/36, 26/34 y h2/h3 18/26 en 600 | Paso de la escala que toca (26/34 depende de la sección 3) |
| media | previo | Encuesta NOM-035 | `campaigns/survey/survey-question.tsx:57,76`; `survey-step.tsx:43`; `guide-intro.tsx:38` | `question` 20/30 y body-lg 18/28 | Opciones bajan a 16/22 en escritorio; instrucción en 17/26 en el celular (desde md ya usa body-lg 18/28) | body-lg en todos los anchos |
| media | previo | Difusión, informe | `disclosure-header.tsx:21`; `pages/results/screenings.tsx:57`; `results/report-header.tsx:41`; `report-caption.tsx:6` | caption 13/18, 500, 0.02em | 600 con 0.06em; `report-header` ya usa 500 y solo se sale por el tracking 0.06em y las mayúsculas; `report-caption` en 12 px (sube de baja a media: tipografía fuera de escala, igual que en Compensación) | `text-caption` |
| media | nuevo | Borrador: paso Contacto | `components/campaigns/contact-channel-row.tsx:16-31` | caption 13 mínimo; radios 8/10/14; estilo de opción elegida solo en controles | Fila informativa con borde de 2 px y casilla falsa; conteo en 12 px | Mostrarla como dato (fila o `Badge`) |
| media | previo | Cartel, informe compartido | `pages/disclosure/poster.tsx:84-89`; `results/shared-report.tsx:50` | `PrintButton`; verbo + objeto | Botón a mano; «Imprimir» sin objeto | `PrintButton` «Imprimir el cartel/informe» |
| media | previo | Expediente, versión de política | `pages/disclosure/dossier.tsx:27`; `policy-version.tsx:31` | Lectura 880 px, expediente 960 | Llenan el marco | `max-w-[960px]` / `max-w-[880px]` |
| baja | previo | Varias | `campaigns/progress-card.tsx:28`; `closed-summary.tsx:47`; `results/results-overview.tsx:63`; `interventions/program-summary.tsx:47`; `programs-summary.tsx:28`; `results/area-card.tsx:43`; `report-kpi.tsx:36`; `focus-card.tsx:53` | `kpi` 32/40 | Cifras de 40, 44 y 46 px (baja de media a baja: el criterio pone el tamaño de KPI en pulido; depende de `KpiCard`, sección 3) | Token `kpi` |
| baja | previo | Encuesta | `survey-navigation.tsx:38`; `guide-intro.tsx:88`; `guide-sent.tsx:57`; `survey-flow.tsx:93` | Radio del Button | `rounded-[10px]` | Quitarlo |
| baja | previo | `campaigns/index` | `components/campaigns/campaign-card.tsx:28` | Tarjetas sin sombra | `shadow-xs` | Quitar |
| baja | previo | Envío de invitaciones | `components/campaigns/sending-progress.tsx:38` | `shadow-float` para lo que flota | `shadow-raised` | `shadow-float` |
| baja | previo | Resultados, informe | `results/report-kpi.tsx:30`; `focus-card.tsx:27`; `area-card.tsx:28`; `report-summary.tsx:67`; `report-domains.tsx:36`; `report-incises.tsx:25`; `report-annex.tsx:43`; `risk-scale.tsx:7` | `card` (14 px) | `rounded-lg border bg-card` a mano | Utilidad `card` |
| baja | previo | Difusión pública | `components/disclosure/public-complaint-card.tsx:17` | Radios hasta 14 px | `rounded-2xl` | `rounded-xl` |
| baja | previo | Varias | `pages/results/screenings.tsx:53`; `disclosure/share-results.tsx:32`; `dossier.tsx:27`; `campaigns/show.tsx:61` | Contenedor de página | `gap-7`, `gap-6`, `md:py-8` | Contenedor estándar |
| baja | nuevo | Informe | `components/results/report-header.tsx:37` | Logo ≤ 48 px | `CompanyMark h-14` (56 px) | `h-12` |
| baja | nuevo | Borrador: paso Contacto | `components/campaigns/contact-step.tsx:28-35` | Notice define su acción | Botón con colores sobreescritos a mano | Variante en `Notice` o en Button |
| baja | nuevo | (sin uso) | `components/disclosure/person-shell.tsx:11-40` | Un componente por pieza | Nadie lo importa; duplica `PersonFrame` | Borrarlo |

### 5.2 NOM-037 (teletrabajo) y Ley Silla

**Resumen.** 45 páginas. Main no cerró ninguno de los hallazgos previos; solo cambió `portal-shell.tsx`, que ahora firma con `CompanyMark` pero sigue siendo un marco propio. Es el grupo con más altas (3): el portal de NOM-037 vive fuera de `WorkerFrame` y `portal-section` cambia de marco según haya pendientes (`:27` `WorkerFrame`, `:60` `PortalShell`); un trigger con foco `ring-ring/50`, que pinta la lista del panel y la del portal; y un botón de 36 px en el portal (debajo de la regla de 44 px del DS). El id repetido de `route-before` bajó a baja: no cruza nombres accesibles. El resto: encabezados a mano, tablas imitadas con grids, altas incrustadas en lugar de `FormSheet` y piezas del DS duplicadas.

**Revisadas sin hallazgos:** `telework/dossier`, `telework/certificate`, `seating/dossier`, `seating/certificate`.

**Páginas con hallazgo (41):** por su archivo, `telework/index`, `telework/route`, `telework/inspection`, `telework/queue`, `telework/supporting-documents`, `telework/documents`, `telework/reviews`, `telework/notices`, `telework/acknowledgements`, `telework/trainings`, `telework/portal-section`, `telework/portal-checklist`, `telework/portal-notices`, `telework/portal-document`, `seating/index`, `seating/route`, `seating/inspection`, `seating/seats`, `seating/documents`, `seating/center`, `seating/plan`, `seating/survey`, `seating/regulation`, `seating/reports` y `seating/assessments`; por sus componentes, `telework/checklist` (`question-group`, `question-row`), `telework/center` (`center-progress-card`, `compliance-row`, `roster-person-row`), `telework/committee` (`committee-panel`, `committee-members-table`), `telework/notice` (`accident-header`, `accident-timeline`, `accident-action-chips`), `telework/review` (`review-*-dialog`, `review-decision-fields`, `review-answer`), `telework/settings` (`settings-form`, `review-period-field`), `telework/teleworker` (`end-telework-dialog`, `end-telework-fields`), `telework/applies` (`applies-intro`), `telework/write` (`write-publish`, `write-review`), `telework/written-document` (`written-sheet`), `seating/assessment` (`assessment-score-card`, `assessment-checklist`, `assessment-result`, `assessment-score-field`), `seating/position` (`position-people`, `figure-one-result`), `seating/portal` (`portal-tasks`, `portal-heading`), `seating/portal-answers` (`portal-question`, `portal-consent`, `portal-done`, `portal-frame`), `seating/portal-acknowledgment` (`portal-done`, `portal-frame`) y `seating/portal-report` (`portal-seat-report`, `portal-frame`).

| Sev. | Origen | Pantalla | Archivo:línea | Regla | Qué hace | Corrección |
|---|---|---|---|---|---|---|
| alta | previo | Portal NOM-037 (sección, lista, avisos, documento) | `components/telework/portal/portal-shell.tsx:17-35`; `pages/telework/portal-section.tsx:27` y `:60`; `pages/telework/portal-checklist.tsx:24`; «Volver» en `portal-notices.tsx:41` y `portal-document.tsx:25` | Portal en `WorkerFrame`; no cambia de marco | Marco propio con «Personal»; la misma página alterna `WorkerFrame` y `PortalShell` | Borrar `PortalShell`; `WorkerFrame` con `back` |
| alta | previo | Lista de verificación (panel y portal) | `components/telework/question-group.tsx:34` (por `checklist-sections`, en `pages/telework/checklist.tsx` y `portal-checklist.tsx`) | Foco sólido; ring al 50 % es alta | `focus-visible:ring-ring/50` | `outline-2 outline-offset-[-2px] outline-ring` |
| alta | previo | Portal: fotos del aviso | `components/telework/photo-picker.tsx:35` | Regla de 44 px del DS en el portal | «Quitar {foto}» `size-9` sin `touch-hit` | `Button size="icon"` o `touch-hit` |
| media | nuevo | Portal NOM-037 | `components/telework/portal/portal-shell.tsx:19` (`<header>`) y `:34` (`<footer>`) | Fijo arriba/abajo respeta `safe-area-inset-*` | Encabezado y pie sin safe-area | Se resuelve con `WorkerFrame` |
| media | previo | Portal: avisos | `components/telework/portal/portal-notice-dialog.tsx:35-73` | En el portal, la tarea sube en hoja desde abajo | 5 campos en `Dialog` centrado, sin «Cancelar» | Hoja desde abajo con acción fija |
| media | previo | 9 páginas del panel | `pages/telework/index.tsx:44-47`; `queue.tsx:29`; `route.tsx:51-54`; `inspection.tsx:40-43`; `supporting-documents.tsx:35`; `components/telework/accident-header.tsx:19`; `pages/seating/index.tsx:36-39`; `route.tsx:53-56`; `inspection.tsx:37-40` | `PageHeader` | h1 a mano con `max-w-[760px]` | `PageHeader` |
| media | previo | Inicio NOM-037 y Ley Silla | `pages/telework/index.tsx:84-93` + `center-route-row.tsx:22`; `pages/seating/index.tsx:73-82` | `Table`/`StackedTable` | Grid con cabecera `aria-hidden` | `StackedTable` |
| media | previo | Listas paginadas | `pages/telework/documents.tsx:39`; `reviews.tsx:29`; `notices.tsx:24`; `acknowledgements.tsx:66`; `trainings.tsx:45` | Las listas llenan el marco | `max-w-[880px]`; filas como tarjetas | Quitar el tope; `Table` |
| media | previo | Altas incrustadas | `pages/seating/seats.tsx:78`; `documents.tsx:41`; `center.tsx:97`; `plan.tsx:62,77-78,92-97`; `survey.tsx:56`; `components/telework/document-upload-form.tsx:32` | 3+ campos → `FormSheet` | Tarjetas `card p-6` bajo la lista | `FormSheet` |
| media | previo | Fin del teletrabajo, acuses | `components/telework/end-telework-dialog.tsx:29-73`; `ack-paper-dialog.tsx:40-106` | 3+ campos → `FormSheet` | `Dialog` crudo de 5 y 4 campos | `FormSheet` |
| media | previo | Revisión, avisos | `review-ask-dialog.tsx:32`; `notice-review-dialog.tsx:31`; `review-visit-dialog.tsx:29`; `review-remote-check-dialog.tsx:25` | 1-2 campos → `FormDialog` | `Dialog` a mano | `FormDialog` |
| media | previo | `seating/plan` | `components/seating/agreements-table.tsx:41-46` | Acciones con `Button` | `<a>` que copia clases de botón, `h-10` | `Button asChild` |
| media | previo | Portal | `pages/telework/portal-notices.tsx:44`; `telework/portal/portal-home.tsx:31`; `checklist-intro.tsx:15`; `seating/portal-heading.tsx:18`; `portal-done.tsx:28`; `portal-question.tsx:44` | h2 24, `question` 20/30 | Títulos 26/34; pregunta 22/30 en 600 | Escala o `QuestionHeading` |
| media | previo | Portal Ley Silla: preguntas | `components/seating/portal-question.tsx:29-63` | `FlowProgress`, `QuestionHeading`, `OptionRows` | Progreso, h1 y radios a mano | Piezas de `components/humetria` |
| media | previo | Portal | `seating/portal-frame.tsx:36`; `portal-tasks.tsx:36`; `telework/portal/portal-home.tsx:22`; `pages/telework/portal-notices.tsx:35`; `portal-document.tsx:19`; `components/telework/checklist-form.tsx:37` | Columna `max-w-md` | `max-w-2xl` | `max-w-md` o `WorkerFrame` |
| media | previo | Documentos, capacitaciones, comisión, asientos | `pages/telework/documents.tsx:49-53`; `training-list.tsx:19-25`; `committee-panel.tsx:49-56`; `seats-table.tsx:26-29` | `EmptyState` con siguiente paso | Texto imperativo sin `action` | `action` si `canManage` |
| media | previo | Comisión, puesto | `telework/committee-members-table.tsx:71-87`; `seating/position-people.tsx:71-86` | Quitar → `ConfirmDialog` | Un clic, sin confirmar | `ConfirmDialog` o `RowMenu` |
| media | previo | Reglamento | `pages/seating/regulation.tsx:43` | `PrintButton` | Botón a mano | `PrintButton` |
| media | previo | Reglamento | `components/seating/regulation-notice.tsx:6-12` | `Notice` | Aviso a mano | `Notice` warning |
| media | previo | Varias | `review-decision-fields.tsx:41`; `roster-area.tsx:31`; `supporting-row.tsx:52`; `write-publish.tsx:42`; `seating/portal-seat-report.tsx:59`; `portal-consent.tsx:58`; `portal-done.tsx:31`; `write-review.tsx:49`; `applies-intro.tsx:14` | Escala 13/14/16/18/20/24/30/36 | 14 como `text-[14px]`; 17, 28 y 34 px | `text-sm`, body-lg, h1, display |
| media | previo | Lista, revisión | `telework/question-row.tsx:28`; `review-answer.tsx:16` | Solo Figtree | `font-mono` | `tabular-nums` |
| media | previo | Ajustes | `components/telework/settings-form.tsx:50` | `Badge` | Píldora a mano | `Badge variant="secondary"` |
| media | previo | 9 formularios | `training-fields.tsx:15`; `document-kind-field.tsx:7`; `review-decision-fields.tsx:10`; `end-telework-fields.tsx:9`; `review-period-field.tsx:7`; `accident-action-chips.tsx:26`; `checklist-question.tsx:52`; `seating/assessment-score-field.tsx:7`; `lib/seating/choice-class.ts:3` | `ChoiceField`/`OptionRows`/`PillChoice` | Opción elegida rehecha a mano | Piezas del DS |
| baja | previo | Documento escrito | `components/telework/written-sheet.tsx:11` | Tarjetas sin sombra, 14 px | `rounded-md … shadow-float` | `card` o `CertificateSheet` |
| baja | previo | `telework/route` | `components/telework/route-before.tsx:15-18` | HTML válido: un id por documento | Un `<h2 id="before">` por centro dentro del `map`: con 2+ centros con avisos, el id se repite. El nombre accesible no se cruza (todas las secciones dicen «Antes de seguir»), pero ninguna nombra su centro (baja de alta a baja tras la revisión) | `useId()` o una sola sección; si se separan, que cada una nombre su centro |
| baja | previo | Ruta, comisión, plan | `telework/route-before.tsx:16`; `seating/route-before.tsx:11`; `route-inputs-card.tsx:9`; `committee-seats.tsx:10`; `measure-column.tsx:27` | `radius-xl`, `p-6` | `rounded-2xl`, `p-[22px]` | `rounded-xl p-6` |
| baja | previo | Varias | `document-row.tsx:27`; `review-row.tsx:19`; `notice-row.tsx:14`; `ack-summary.tsx:30`; `compliance-row.tsx:9`; `training-row.tsx:15`; `roster-person-row.tsx:21`; `assessment-score-card.tsx:20`; `assessment-checklist.tsx:50`; `figure-one-result.tsx:46`; `write-review.tsx:36` | Padding de 24 px | `px-[22px]`, `p-[13px]`, `gap-[18px]` | Escala de 4 px |
| baja | previo | Contenedores | `pages/telework/index.tsx:42`; `seating/index.tsx:34`; `supporting-documents.tsx:32`; `route.tsx:50`; `inspection.tsx:39`; `seating/plan.tsx:54`; `reports.tsx:37`; `assessments.tsx:45`; y 7 más con `md:py-8` | Contenedor de página | `gap-6/7/10`, `md:py-8/10` | `gap-8` |
| baja | previo | Centro, requisitos, evaluación | `center-progress-card.tsx:33`; `requirements-summary.tsx:20`; `assessment-score-card.tsx:26`; `assessment-result.tsx:22` | `kpi` 32/40 | 44, 36, 48 y 30 px | `kpi` |
| baja | previo | Documentos, escribir | `supporting-row.tsx:42`; `write-review.tsx:47` | Lucide 1.75 px | `strokeWidth` 3 y 2.5 | Quitar |
| baja | previo | Revisiones, lista | `review-row.tsx:19`; `question-group.tsx:41` | 100-150 ms `ease-out` | Transición por defecto | `duration-100 ease-out` |
| baja | previo | Portal | `pages/telework/portal-notices.tsx:41` frente a `portal-document.tsx:25` | El portal trata de «usted» | «mi» en una, «su» en otra | «Volver a su teletrabajo» o «Atrás» |

### 5.3 Escucha: clima y pulso, denuncias, canal público, difusión pública, Humi

**Resumen.** 26 pantallas. Main cerró 2 hallazgos previos (marca en los marcos públicos y radio de tarjeta). La única alta: el portal de clima. `portal-climate` usa `SurveyShell` (`:24`) y `portal-feedback` alterna `WorkerFrame` (`:33`) y `PortalShell` (`:47`). En media: cuatro copias del cascarón público, `ComplaintsHeader` en lugar de `PageHeader`, formularios de quejas en `Dialog` crudo, borrado sin confirmar en Humi, letra < 16 px en la encuesta y varias piezas rehechas. `audience-review` y `launch-form` (cambiados en main) están limpios.

**Revisadas sin hallazgos:** `engagement/items` (su único hallazgo, `share-bands`, era de `risk-*` y pasó a la sección 3), y los archivos nuevos `audience-review` y `launch-form`.

**Páginas con hallazgo (25):** por su archivo, `engagement/portal-climate`, `engagement/portal-feedback`, `engagement/comments`, `engagement/managers`, `engagement/manager`, `engagement/commitments`, `engagement/show`, `complaints/channel`, `complaints/evidence`, `complaints/handlers`, `complaints/index`, `complaints/procedure`, `complaints/show`, `disclosure-public/center`, `disclosure-public/centers`, `disclosure-public/inactive` y `assistant/index`; por sus componentes, `engagement/index` (`climate-first-time`, `mode-options`, `survey-history-row`), `engagement/results` (`group-map-table`, `recommendation-card`, `loop-action-card`), `engagement/trend` (`trend-card`, `signed-columns`), `engagement/survey` (`survey-shell`, `open-question`, `recommend-question`, `survey-navigation`…), `complaints/poster` (`complaints-header`), `complaints-public/form` (`public-shell`, `form-intro`, `choice-card`, `receipt-card`), `complaints-public/follow-up` (`public-shell`, `follow-up-thread`, `follow-up-view`, `follow-up-form`, `follow-up-paused`) y `complaints-public/unavailable` (`public-shell`).

| Sev. | Origen | Pantalla | Archivo:línea | Regla | Qué hace | Corrección |
|---|---|---|---|---|---|---|
| alta | previo | Portal de clima | `pages/engagement/portal-climate.tsx:24`; `portal-feedback.tsx:33,47`; `components/engagement/portal/portal-shell.tsx:18` | Portal en `WorkerFrame` en todos sus estados | `SurveyShell` en uno; `PortalShell`/`WorkerFrame` según datos en el otro | `WorkerFrame` con `back`; borrar `PortalShell` |
| media | previo | Marcos públicos | `complaints-public/public-shell.tsx:28-80`; `engagement/survey/survey-shell.tsx:20-43`; `engagement/portal/portal-shell.tsx:18-35`; `pages/disclosure-public/inactive.tsx:11-21` | Un solo marco público | Cuatro copias que difieren hasta en el tamaño de `CompanyMark` | Un `SurveyShell` parametrizable |
| media | previo | Quejas (6 páginas: `complaints/channel`, `handlers`, `index`, `poster`, `procedure`, `show`; `evidence` ya usa `PageHeader`) | `components/complaints/complaints-header.tsx:24-50` | `PageHeader` | Encabezado propio; `CasesTabs` dentro de las acciones | `PageHeader` y pestañas en su fila |
| media | previo | Quiénes atienden, canal | `complaints/designate-dialog.tsx:47-121`; `channel-procedure.tsx:61-75` | 3+ campos → `FormSheet` | `Dialog` crudo con scroll | `FormSheet` |
| media | previo | Caso | `complaints/close-case-dialog.tsx:39-102`; `share-case-dialog.tsx:38-68` | `FormDialog`; `OptionRows` | Diálogos a mano sin «Cancelar» | `FormDialog` + `OptionRows` |
| media | previo | Caso: cerrar | `complaints/close-case-dialog.tsx:61` | Contorno de opciones en `border-input` | Fila con `border` (≈1.3:1). Se deja en media: el radio nativo de adentro conserva su borde ≥ 3:1 y es el que identifica el control (WCAG 1.4.11); la fila es decoración | `border-input` u `OptionRows` |
| media | previo | Humi: historial | `assistant/humi-history.tsx:42-46`; `humi-history-list.tsx:39-46` | Borrar → `ConfirmDialog` | Borra en el acto | `ConfirmDialog` o toast con Deshacer |
| media | previo | Encuesta de clima | `survey/open-question.tsx:48`; `recommend-question.tsx:34`; `survey-done.tsx:21`; `ready-to-send.tsx:32`; `intro-chip.tsx:13`; `survey-intro.tsx:27` | En la encuesta, ≥ 16 px | 13, 14 y 15 px | body o body-lg |
| media | previo | Clima, quejas | `pages/engagement/comments.tsx:77`; `managers.tsx:54,62`; `commitments.tsx:74`; `commitments-board.tsx:55`; `complaints/handlers-table.tsx:28`; `inbox-empty.tsx:22,30` | `EmptyState` con siguiente paso | Sin `action` | Ver avance, Nuevo compromiso, Designar, Quitar filtros |
| media | previo | Portal, difusión, canal, encuesta | `portal-climate.tsx:29`; `portal-participation.tsx:23,37`; `disclosure-public/centers.tsx:26`; `center.tsx:52`; `form-intro.tsx:24`; `follow-up-view.tsx:38`; `follow-up-form.tsx:60`; `step-*.tsx`; `survey-intro.tsx:30`; `survey-done.tsx:24`; `ready-to-send.tsx:43`; `survey-note.tsx:15`; `survey-navigation.tsx:36,51,60`; `recommend-question.tsx:45` | Escala de tokens | 26, 22, 17 y 19 px | h2, h3, body-lg (26 depende de la sección 3) |
| media | previo | Participación por grupo | `components/engagement/cut-participation.tsx:49` | 44 px en control secundario | `sm:h-[38px]` sin la extensión de `CountTabs` | Extensión `before:` o `CountTabs` |
| media | previo | Seguimiento público | `complaints-public/follow-up-thread.tsx:46-73` | `Pagination`; foco del DS | Paginación propia con foco del navegador | `Pagination` |
| media | previo | Canal, quejas, Humi | `receipt-card.tsx:82`; `follow-up-paused.tsx:12`; `confidential-banner.tsx:16`; `designate-dialog.tsx:87`; `humi-failure.tsx:23` | `Notice` | Cajas de aviso a mano | `Notice` |
| media | previo | Designar, canal, pulso | `designate-choice.tsx:18`; `choice-card.tsx:20`; `pulse/mode-options.tsx:20` | `ChoiceField`/`OptionRows` | Tres variantes propias | Piezas del DS |
| media | previo | Caso, bandeja | `complaints/due-bar.tsx:17-31`; `case-steps.tsx:7-34` | `ProgressBar`/`StageBar` | Barras propias | Piezas del DS |
| media | previo | Clima primera vez | `components/engagement/climate-first-time.tsx:27` | `EmptyState` | Contenedor copiado a mano | `EmptyState` con pasos y `action` |
| media | previo | Participación por grupo | `cut-participation.tsx:37-57` | `CountTabs`/`Tabs` y patrón `tablist` completo | `role="tab"` a mano, sin flechas ni `tabpanel`; operable con Tab (sube de baja a media: `CountTabs` duplicado, igual que `record-tabs` en Operación) | `CountTabs`/`ToggleGroup`, o quitar los roles |
| baja | previo | Resultados, tendencia, encuesta | `recommendation-card.tsx:50`; `loop-action-card.tsx:24`; `trend-card.tsx:48-49`; `ready-to-send.tsx:29` | `kpi` 32/40 | Cifras de 32 a 40 px a mano (baja de media a baja: tamaño de KPI es pulido; la falta de `KpiCard` es la decisión de la sección 3) | `kpi` / `KpiCard` |
| baja | previo | Comentarios, jefes, quejas | `pages/engagement/comments.tsx:55`; `manager.tsx:61`; `managers.tsx:37`; `engagement/show.tsx:36`; `pages/complaints/channel.tsx:55`; `evidence.tsx:41`; `handlers.tsx:40`; `index.tsx:47`; `procedure.tsx:40`; `show.tsx:68` | Contenedor de página | `gap-6`, `md:py-8` | Contenedor estándar |
| baja | previo | Historial, tendencia, Humi | `survey-history-row.tsx:33`; `signed-columns.tsx:40`; `humi-history-list.tsx:35,43`; `humi-context-chip.tsx:19`; `humi-thread.tsx:84`; `humi-message-actions.tsx:8`; `humi-card-frame.tsx:32` | `outline-2 outline-offset-2` | `ring-2` al 100 % o sin offset (visible) | Foco del DS |
| baja | previo | Encuesta | `survey-navigation.tsx:36,60`; `recommend-question.tsx:45` | Radios de token | `rounded-[10px]` | `rounded-md`/`rounded-lg` |
| baja | previo | Mapa por grupo | `results/group-map-table.tsx:36-44` | Cabecera `muted` | Cabecera transparente; primera columna sin título | Documentar excepción; título `sr-only` |
| baja | previo | Humi página completa | `pages/assistant/index.tsx:12-17` | Migas del marco | Sin `breadcrumbs` | `[{ title: 'Humi' }]` |
| baja | previo | Humi composer | `assistant/humi-composer.tsx:84` | Variantes de Button | «Detener» con `bg-foreground` | `outline` o `secondary` |

### 5.4 Operación: asistencia, vacaciones, organización, compensación

**Resumen.** 38 páginas. Main cerró 1 hallazgo previo (la sección «Composición y espacio»). Dos altas: el lector de QR del portal es un `div role="dialog" aria-modal` que no mueve el foco ni lo retiene, así que el foco queda en la página de atrás, oculto bajo la capa (WCAG 2.4.3 y 2.4.11, y el contrato de `aria-modal`; `qr-scanner.tsx:50-55`, montado directo en `punch-scan-first.tsx:21`, sin `Dialog` de Radix), y los dos `PortalShell` de Vacaciones y Organización, con cambio de marco dentro de `leave/portal-team` (`:27` `WorkerFrame`, `:41` `PortalShell`). En media: `CompensationHeader` en lugar de `PageHeader`, el escenario sin h1, `RowMenu`, `Notice`, `Badge` y pestañas rehechos, estados vacíos sin acción y títulos del portal en 26 px.

**Revisadas sin hallazgos:** `attendance/index`, `attendance/policy`, `attendance/schedules`, `attendance/setup`.

**Páginas con hallazgo (34):** por su archivo, `attendance/corrections`, `leave/portal`, `leave/portal-team`, `leave/portal-statement`, `leave/settings`, `leave/balances`, `leave/calendar`, `leave/import`, `leave/policies`, `leave/policy`, `leave/requests`, `leave/statement`, `organization/portal-team`, `organization/employees`, `organization/employee-import`, `organization/org-chart`, `organization/org-chart-quality`, `compensation/scenario` y los ocho de `CompensationHeader` (`compensation/index`, `compensation/benefit-create`, `compensation/benefits`, `compensation/overrides`, `compensation/tabulator`, `compensation/report`, `compensation/scenario-compare`, `compensation/shared-report`); por sus componentes, `attendance/punch` (`qr-scanner`, `punch-*`), `attendance/week` (`week-heading`, `week-gate`, `week-total`, `correction-type-field`), `attendance/kiosk` (`kiosk-status`, `kiosk-code-panel`), `attendance/center` (`zone-far-notice`), `attendance/report` (`report-figure`), `compensation/scenarios` (`scenario-row-actions`), `leave/index` (`summary-kpis`, `summary-notice`) y `leave/employee` (`record-tabs`, `record-current`, `record-requests`, `record-leave-form`).

| Sev. | Origen | Pantalla | Archivo:línea | Regla | Qué hace | Corrección |
|---|---|---|---|---|---|---|
| alta | nuevo | Portal: Marcar (lector de QR) | `components/attendance/qr-scanner.tsx:50-55` (abierto desde `punch-scan-first.tsx:21`) | WCAG 2.4.3 (orden del foco) y 2.4.11 (foco oculto tras la capa); contrato de `aria-modal` | `role="dialog" aria-modal` a mano: no mueve el foco al abrir ni lo retiene. «Cerrar» (:83-90) sí se alcanza con Tab; Escape tampoco cierra, aunque WCAG no lo exige | `Dialog` de ui a pantalla completa |
| alta | previo | Portal: equipo, constancia, Mi equipo | `components/leave/portal-shell.tsx:10-35`; `organization/portal-shell.tsx:10-35`; `pages/leave/portal-team.tsx:27,41`; `portal-statement.tsx:25-27`; `organization/portal-team.tsx:31-33` | Portal en `WorkerFrame`; no cambia de marco | Dos marcos propios; `leave/portal-team` alterna marcos | `WorkerFrame` con `back` |
| media | previo | Compensación (8 páginas: `compensation/index`, `benefit-create`, `benefits`, `overrides`, `tabulator`, `report`, `scenario-compare`, `shared-report`; las tres de datos del contrato por `contract-data-frame.tsx:27`) | `components/compensation/compensation-header.tsx:19-36` | `PageHeader` | Encabezado propio; `scenarios.tsx:45` sí usa `PageHeader` | `PageHeader` |
| media | previo | Escenario | `pages/compensation/scenario.tsx:33-35`; `scenario-name-field.tsx:14-35` | La página lleva h1 | Sin h1; el título es un input de 28 px | h1 con `PageHeader` |
| media | nuevo | Reporte de impacto | `components/compensation/report-scenario-table.tsx:48,53-54` | Figtree sin 700 | `font-bold`; además `border-l-4` y `bg-accent/40`, que por sí solos serían baja (franja y opacidad son pulido, como en `correction-list-item`): la media es solo por el peso | `font-semibold`, `bg-accent`, `Badge` |
| media | nuevo | Escenarios, prestaciones, empleados | `scenario-row-actions.tsx:31-90`; `benefit-row-actions.tsx:46-58`; `organization/employee-row-actions.tsx:42-54` | `RowMenu` | Tres menús a mano | `RowMenu` |
| media | nuevo | Compensación | `report-verdict.tsx:25`; `report-figure.tsx:25`; `report-years.tsx:40`; `report-fixed-tip.tsx:26`; `compare-distance.tsx:45`; `scenario-name-field.tsx:17` | caption 13/18, 500, 0.02em | 600 con 0.06em | `text-caption` |
| media | previo | Vacaciones, compensación, zona | `leave/summary-notice.tsx:35-37`; `compensation/left-out-notice.tsx:12`; `attendance/zone-far-notice.tsx:14-16` | `Notice` | Copias a mano | `Notice` |
| media | previo | Empleados, tabulador, festivos, expediente | `organization/employees-empty.tsx:29,34`; `compensation/tabulator-empty.tsx:15`; `overrides-empty.tsx:15`; `leave/holidays-table.tsx:46`; `record-requests.tsx:25`; `record-current.tsx:48` | `EmptyState` con siguiente paso | Sin `action`; `scenarios-empty` sí la lleva | `action` con el botón del encabezado |
| media | previo | Registrar ausencia, compartir, política | `leave/record-leave-form.tsx:38`; `compensation/share-dialog.tsx:36-43`; `leave/assignment-line.tsx:57-58` | `FormSheet` / `FormDialog` | Alta larga en `FormDialog`; los otros en `Dialog` crudo | `FormSheet`; `FormDialog` |
| media | previo | Portal (10 títulos) | `pages/leave/portal.tsx:70`; `portal-team.tsx:52`; `organization/portal-team.tsx:36`; `attendance/week-heading.tsx:25`; `punch-progress.tsx:56`; `punch-done.tsx:67`; `punch-agreement.tsx:55`; `week-gate.tsx:16`; `punch-offline-saved.tsx:54`; `qr-denied.tsx:24` | `PersonHeading` (24/32) | `text-[26px] leading-[34px]` a mano | `PersonHeading` (depende de la sección 3) |
| media | previo | Su semana, kiosco | `attendance/week-heading.tsx:5-10,28-35`; `kiosk-status.tsx:12` | `Badge` | Chips a mano (sube de baja a media: pieza duplicada) | `Badge` |
| media | nuevo | Reporte de impacto | `compensation/report-part.tsx:45-48` | `Badge` | Píldora a mano, oculta en el celular (sube de baja a media) | `Badge` o texto meta visible |
| media | previo | Expediente, organigrama | `leave/record-tabs.tsx:22-56`; `organization/org-view-switch.tsx:10,37` | `Tabs`/`CountTabs` | Tablists a mano; conteo activo en `accent` (sube de baja a media: `CountTabs` duplicado) | `Tabs` o `CountTabs` |
| media | previo | Ajustes de vacaciones | `pages/leave/settings.tsx:53` | `SettingRow` (`design-system.md:232`) | No lo usa (sube de baja a media: pieza del DS que falta, como `Notice`, `Badge` o `RowMenu`) | `SettingRow` |
| media | nuevo | Constancia de vacaciones | `components/leave/statement-sheet.tsx:23` (`leave/statement` y `leave/portal-statement`) | h1 30/38, tracking −0.01em (`tokens.json`) | `text-3xl leading-10` (30/40) y `tracking-[-0.015em]` | El paso h1 de la escala |
| baja | previo | Costo del escenario, distancia, organigrama | `scenario-cost-aside.tsx:46`; `compare-distance.tsx:42`; `org-mobile-person.tsx:11` | Tarjetas sin sombra; sin franja | `shadow-raised`, `border-l-4`, `border-2` (baja de media a baja: sombras y radios son pulido, igual que en otros grupos) | Quitar |
| baja | nuevo | Lector de QR | `qr-status-line.tsx:25-26`; `qr-viewfinder.tsx:6-9,23,38-39`; `qr-denied.tsx:32` | Sombras, radios, trazo y tokens | `shadow-lg`, `rounded-2xl/3xl`, `strokeWidth={3}`, `bg-muted/50` | `shadow-float`, `rounded-xl` |
| baja | nuevo | Reporte: resumen | `compensation/report-verdict.tsx:37-44` | Máximo 3 KPI | Cuatro cifras | Tres, o excepción |
| baja | previo | Kiosco | `attendance/kiosk-status.tsx:19` | Nada se mueve solo | `animate-pulse` | Quitar |
| baja | previo | KPI de varios módulos | `leave/summary-kpis.tsx:26,30,51,63`; `portal-balance.tsx:50`; `week-total.tsx:27`; `scenario-cost-aside.tsx:50`; `benefit-cost-aside.tsx:25`; `report-figure.tsx:30`; `report-years.tsx:45` | `kpi` 32/40 | 40, 28 y 26 px | `kpi` / `KpiCard` |
| baja | previo | Correcciones, importar | `correction-type-field.tsx:29`; `report-mark-field.tsx:29`; `import-changes.tsx:59` | Opción elegida en 500; tokens sin opacidad | `font-semibold`; `bg-muted/60` | `font-medium`; quitar |
| baja | previo | Contenedores | `pages/organization/employees.tsx:74`, `employee-import.tsx:39-40` (más `gap-[18px]`), `org-chart.tsx:47`, `org-chart-quality.tsx:58`; `pages/leave/balances.tsx:47`, `calendar.tsx:57`, `import.tsx:27`, `policies.tsx:56`, `policy.tsx:34`, `requests.tsx:49`, `settings.tsx:53`, `statement.tsx:27`; `attendance/corrections.tsx:43` | Contenedor de página | `gap-6`, `md:py-8` | Contenedor estándar; excepción para el organigrama |
| baja | previo | Kiosco, semana, marca, expediente, empleados | `kiosk-code-panel.tsx:52`; `week-gate.tsx:12`; `qr-status-line.tsx:25`; `punch-done.tsx:63`; `punch-offline-saved.tsx:50`; `record-tabs.tsx:26`; `org-view-switch.tsx:37`; `employee-form-fields.tsx:103` | Radios 8/10/14; tarjeta `p-6` y escala de 4 px | `rounded-3xl`, `rounded-2xl`, `rounded-[14px]`; `p-[22px]` en `leave/assignment-table.tsx:40` (`leave/policies`) y `py-[18px]` en `organization/import-instructions.tsx:38` y `union-import-instructions.tsx:23` (`organization/employee-import`) | `rounded-xl`/`rounded-lg`; `p-6`, `py-4/5` |
| baja | previo | Correcciones, marcas sin conexión | `correction-list-item.tsx:68-69`; `offline-mark-list-item.tsx:54-55` | Sin franja de acento | `border-l-[3px]` en la fila elegida | Decidir excepción o solo `bg-accent` |
| baja | previo | Resolver corrección | `attendance/correction-decision.tsx:64` | El portal trata de «usted» | Placeholder que tutea a la persona | «avise a su supervisor» |

### 5.5 Administración, consola, portal de la persona

**Resumen.** 37 páginas. Main no cerró ningún hallazgo previo. No hay altas: el portal de la persona cumple en lo crítico (`WorkerFrame` en todos los estados, `PortalTabBar`, «usted», botón principal de 56 px, foco `outline-2`). Lo medio son altas largas en diálogos, estados vacíos sin acción, `RowMenu`, `Notice`, `Badge` e `Initials` rehechos, y tres hallazgos de la marca blanca (#171): el diálogo de marca debería ser `FormSheet` (ya estaba, como `FormDialog`, y cambió), «Quitar» logo no confirma y las filas de Canales miden menos de 44 px (estos dos, nuevos).

**Revisadas sin hallazgos:** `tenancy/accept-invitation`, `tenancy/audit`, `tenancy/blocked`, `tenancy/company`, `tenancy/no-access`, `tenancy/onboarding`, `tenancy/overview`, `tenancy/plan`; `billing/statement` (solo `md:py-8`, que depende de la decisión de contenedor); `demos/door`, `demos/room`; `sso/settings`; `worker-access/enter`, `worker-access/not-me`, `worker-access/proof`.

**Páginas con hallazgo (22):** por su archivo, `tenancy/users`, `tenancy/members`, `tenancy/companies`, `tenancy/privacy`, `tenancy/roles`, `tenancy/invite-member`, `tenancy/nom035-dossier`, `tenancy/nom035-inspection` y `tenancy/nom035-route`; por sus componentes, `tenancy/index` (diálogos de la consola, `tenant-logo-dialog`, `tenant-row-actions`), `tenancy/work-centers` (`work-centers-empty`, `work-centers-list`, `work-center-row-actions`, `work-center-facts`, `work-center-areas`), `tenancy/channels` (`company-channels-form`, `whatsapp-channel-row`), `tenancy/applies` (`applies-nom035`, `applies-result`), `tenancy/member-permissions` y `tenancy/role-editor` (`level-control`, `sensitive-confirm`), `billing/account` (`account-dialog`, `subscription-dialog`, `add-charge-dialog`…), `billing/accounts` (`accounts-empty`, `account-dialog`), `demos/index` (`demo-requests-toolbar`, `demo-request-detail`), `worker-access/access` (`access-table`), `worker-access/home` (`home-account`, `home-sections`, `home-greeting`, `home-day-card`), `worker-access/key` (`key-shared-account-note`) y `worker-access/link` (`link-first-use`).

| Sev. | Origen | Pantalla | Archivo:línea | Regla | Qué hace | Corrección |
|---|---|---|---|---|---|---|
| media | previo | Cuentas | `components/billing/account-dialog.tsx:36` | 3+ campos → `FormSheet` | `Dialog` crudo con scroll | `FormSheet` |
| media | previo | Consola: empresas | `components/tenancy/create-tenant-dialog.tsx:29` (y `edit-tenant-dialog.tsx:27`) | 3+ campos → `FormSheet` | `Dialog` crudo | `FormSheet` |
| media | previo | Cuenta: plan y traslado | `billing/subscription-dialog.tsx:37`; `transfer-company-dialog.tsx:34` | `FormSheet` | `sm:max-w-4xl` con scroll | `FormSheet` ancho o página |
| media | previo | Cargos y pagos | `billing/add-charge-dialog.tsx:32`; `record-payment-dialog.tsx:28` | 3+ campos → `FormSheet` | `FormDialog` de 5 y 4 campos | `FormSheet` |
| media | previo | Consola: marca de la empresa | `components/tenancy/tenant-logo-dialog.tsx:35` | 3+ campos → `FormSheet` | Dos logos y un color en `Dialog` crudo; pie a mano (:76-84) | `FormSheet` |
| media | nuevo | Consola: quitar logo | `components/tenancy/tenant-logo-slot.tsx:51` | Borrar → `ConfirmDialog` | DELETE en el acto | `ConfirmDialog` |
| media | previo | Consola: activar, Humi, invitar dueño | `tenancy/activate-tenant-dialog.tsx:41`; `humi-settings-dialog`; `invite-owner-dialog.tsx:30` | `FormDialog` | Pie y `Spinner` a mano | `FormDialog` |
| media | previo | Centros de trabajo | `tenancy/work-centers-empty.tsx:7` | `EmptyState` con siguiente paso | Sin botón | `CreateWorkCenterDialog` como `action` |
| media | previo | Cuentas | `billing/accounts-empty.tsx:11`; `account-companies-empty.tsx:7` | `EmptyState` con siguiente paso | Sin «Crear cuenta» ni «Vincular empresa» | `action` |
| media | previo | Usuarios, centros, accesos, cuentas | `pages/tenancy/users.tsx:28`; `work-centers-list.tsx:33`; `access-table.tsx:47`; `accounts-empty.tsx:7` | Vacío por búsqueda con «Quitar filtros» | Solo «prueba con otro…» | `action` «Quitar búsqueda» |
| media | previo | Expediente NOM-035 | `pages/tenancy/nom035-dossier.tsx:55` | `EmptyState` con siguiente paso | Manda a «la ruta» sin enlace | Enlace a la ruta |
| media | previo | NOM-035 de la empresa (3) | `pages/tenancy/nom035-inspection.tsx:34`; `nom035-route.tsx:75`; `nom035-dossier.tsx:40` | `PageHeader` | h1 a mano | `PageHeader` |
| media | previo | Usuarios de la empresa | `pages/tenancy/members.tsx:52` | Búsqueda en servidor; `CountTabs` | Miembros e invitaciones mezclados; dos `Pagination` | `SearchField` + `CountTabs` |
| media | previo | Solicitudes de demo | `components/demos/demo-requests-toolbar.tsx:15` | Búsqueda en servidor | Sin `SearchField` | `SearchField` |
| media | previo | Miembros, empresas, centros | `member-row-actions.tsx:24`; `tenant-row-actions.tsx:64`; `work-center-row-actions.tsx:42` | `RowMenu` | Menús a mano | `RowMenu` |
| media | previo | Roles, permisos, cuenta, llave | `tenancy/sensitive-confirm.tsx:31`; `billing/modules-note.tsx:12`; `worker-access/key-shared-account-note.tsx:6` | `Notice` | Avisos a mano | `Notice` |
| media | previo | Portal: Cuenta | `components/worker-access/home-account.tsx:44` | `Initials` | Span a mano | `Initials kind="person"` |
| media | previo | Portal, centros, privacidad | `worker-access/home-sections.tsx:43`; `work-center-areas.tsx:4`; `pages/tenancy/privacy.tsx:34` | `Badge` | Píldoras a mano | `Badge` |
| media | previo | Selector de empresas | `pages/tenancy/companies.tsx:19` | Las listas llenan el marco | `max-w-[880px]`, `gap-9`, `md:py-10` | Decidir lista o lectura; `gap-8` |
| media | previo | Centros, aplica, portal | `work-center-facts.tsx:16,24`; `applies-nom035.tsx:30`; `home-day-card.tsx:69`; `link-first-use.tsx:31` | Escala | 22/30, 17 y 28 px | Tokens de la escala |
| media | previo | Roles, permisos, invitar | `components/tenancy/level-control.tsx:39` | 44 px en control secundario | `sm:min-h-9` sin extensión | `min-h-11` o extensión |
| media | nuevo | Canales de comunicación | `components/tenancy/company-channels-form.tsx:47`; `whatsapp-channel-row.tsx:39` | 44 px en filas de casilla | Fila a la altura del texto | `min-h-11` en la fila |
| media | nuevo | Portal: Inicio | `worker-access/home-greeting.tsx:29` | h1: tracking −0.01em (`tokens.json`) | `tracking-tight` (−0.025em) (sube de baja a media: tipografía fuera del token; el `p-5` de `home-day-card` pasó a la fila de radios y `p-6`) | `tracking-[-0.01em]` |
| baja | previo | NOM-035, roles, invitar | `nom035-route.tsx:74`; `nom035-inspection.tsx:33`; `roles.tsx:49`; `invite-member.tsx:27`; `nom035-dossier.tsx:28` | Contenedor de página | `md:py-10`, `gap-6` | Contenedor estándar |
| baja | previo | Varias | `worker-access/state-message.tsx:41`; `applies-result.tsx:27`; `work-center-card.tsx:33`; `dashboard-week.tsx:8`; `demo-request-detail.tsx:34`; `tenancy/nom035-route-before.tsx:17`; `worker-access/home-day-card.tsx:43` | Radios y `p-6` | `rounded-2xl`, `rounded-[10px]`, `p-[22px]`, `gap-[22px]`; `p-5` en la tarjeta del día. El fondo `risk-alto-bg` de `nom035-route-before` no se cuenta: depende de la decisión de `risk-*` (sección 3) | Escala |
| baja | previo | Lanzador de primeros pasos | `first-steps/first-steps-launcher.tsx:21` | Movimiento confirma, no decora | `hover:scale-105` | Quitar o `active:scale-[0.97]` |
| baja | nuevo | Canales | `company-channels-form.tsx:90` | Escala de 4 px | `pt-[18px]`, `gap-7` (:38) | `pt-4/6`, `gap-6/8` |

---

## 6. Patrones repetidos (corregir una vez, en la pieza compartida)

| Patrón | Dónde aparece | Una sola corrección |
|---|---|---|
| **Portal fuera de `WorkerFrame`** | `PortalShell` de NOM-037, Escucha, Vacaciones y Organización; `portal-support`; `portal-climate` con `SurveyShell`; `PersonShell` sin uso | Borrar los cuatro `PortalShell` y `PersonShell`; todo el portal en `WorkerFrame` con `back`. Cierra 4 altas (5 lugares) y la media de safe-area. |
| **Encabezados propios** | `DisclosureHeader`, `ComplaintsHeader`, `CompensationHeader`, h1 a mano en NOM-037, Ley Silla, NOM-035 de la empresa, tamizajes | `PageHeader` (y decidir su 17 px). Al cambiar a `PageHeader` también se arregla el caption 600/0.06em. |
| **Altas largas en diálogos** | Billing, consola, quejas, NOM-037, intervenciones, difusión, informe 7.7, vacaciones | `FormSheet`. Los de 1-2 campos armados a mano pasan a `FormDialog`. |
| **`EmptyState` sin siguiente paso** | Los seis grupos | Pasar `action`; para vacíos por filtro, «Quitar filtros». Se puede hacer `action` obligatoria por tipo. |
| **Piezas rehechas a mano** | `Notice` (≈15 lugares), `Badge` (≈10), `RowMenu` (8), `ChoiceField`/`OptionRows` (≈15), `ProgressBar`/`StageBar`, `IconTile`, `Initials`, `PrintButton`, `SettingRow`, `CountTabs` | Sustituir por la pieza; si falta una variante (lista en `Notice`, enviar tras cerrar en `RowMenu`), agregarla a la pieza. |
| **Tipografía fuera de escala** | 17, 22, 26 y 28 px en todos los grupos | Primero la decisión de la sección 3; luego tokens (`lead`, `PersonHeading`). |
| **KPI a mano** | 28 a 48 px en los seis grupos | `KpiCard` y `text-kpi` en `components/humetria`. |
| **Contenedor de página** | `gap-6/7/9/10`, `md:py-8/10` en decenas de páginas | Decisión `md:py-8` vs `md:pt-8 md:pb-16` (sección 3); después un componente `PageContainer` o una utilidad. Las bajas de contenedor dependen de esa decisión. |
| **Radios y paddings arbitrarios** | `rounded-[10px]`, `rounded-2xl`, `p-[22px]`, `gap-[18px]` | Barrido con búsqueda; candidato a regla de lint. |

---

## 7. Plan en olas

**Ola 1 — Decisiones del DS (sección 3).** Tomadas por Victor el 2026-11-26 y escritas en `design-system.md`,
`tokens.json`, `tokens-shadcn.md`, `componentes/` y `humi/03-ui-spec.md`:

| # | Decisión |
|---|---|
| 1 | Filas del sidebar en pantallas bajas: 36 px a la vista, 44 px de área táctil (`touch-hit`). |
| 2 | Empresa sin logo: en el sidebar, `CompanyMark` pinta solo las iniciales. |
| 3 | Contador del grupo plegado: neutro (`sidebar-accent` con `sidebar-foreground`). |
| 4 | «Atrás» del portal a la izquierda; `CompanyMark` pasa a la derecha en una tarea. |
| 5 | Paleta ⌘K al 12 % del alto. |
| 6 | Paso `lead` 17/24 para la frase de `PageHeader`. |
| 7 | Paso `title-portal` 26/34 para el portal y la encuesta; `SheetTitle` en `h2` 24/32. |
| 8 | Paso `report-title` 44/52, solo en `ReportHeader`. |
| 9 | Se construye `KpiCard` con `text-kpi` 32/40. |
| 10 | Pestañas: 38 px a la vista, 44 px de área táctil. |
| 11 | Contenedor de página: `md:py-8`. |
| 12 | Humi: en reposo solo parpadea; botones con `touch-hit`. |
| 13 | `risk-*` permitido para urgencia (plazos, avisos, borrados); un nivel de riesgo, siempre con `RiskLevel`. |

Lo que estaba pendiente antes de decidir:
1. Filas del sidebar en pantallas bajas: 44 o 36 px.
2. Empresa sin logo: qué pinta el encabezado del sidebar.
3. Contador del grupo plegado: documentar su color en `Sidebar.md:6` (neutro, como hoy, o primary).
4. Lado del «Atrás» en el portal.
5. Paleta ⌘K: 12 % o 18 %.
6. Descripción de `PageHeader`: token 17/24 o body-lg.
7. Pasos 22/30 y 26/34: tokens nuevos o llevar el código a la escala (y corregir el README de `WorkerFrame`).
8. Título de `ReportHeader`: 44/52 en la escala o display.
9. `KpiCard` y `text-kpi`: crearlos o quitarlos del DS.
10. Pestañas: documentar 38 px visibles y 44 de área táctil.
11. Contenedor de página: `md:py-8` o `md:pt-8 md:pb-16`.
12. Humi: escribir su excepción o recortarla.
13. `risk-*` para avisos y plazos: permitirlo, o escribir la regla y alinear `Badge.md`, `UrgencyList` y `design-system.md:254`.

**Ola 2 — Todas las altas (8), incluidas las del portal.**
- Portal: `results/portal-support`; portal de NOM-037 (`PortalShell` en `portal-section`, `portal-checklist`, `portal-notices` y `portal-document`); portal de clima (`portal-climate`, `portal-feedback`); portal de vacaciones y organización (`leave/portal-team`, `portal-statement`, `organization/portal-team`). Todo a `WorkerFrame`.
- Portal: `photo-picker` a 44 px.
- Portal: lector de QR sobre `Dialog` de Radix.
- Encuesta NOM-035: quitar `md:h-10` de los botones.
- Panel y portal: foco de `question-group` (la lista de verificación de `telework/checklist` y `portal-checklist`).

**Ola 3 — Piezas compartidas.** `PageHeader` en lugar de los tres encabezados de módulo; `KpiCard`; `Notice`, `Badge`, `RowMenu`, `ChoiceField`/`OptionRows`, `ProgressBar`/`StageBar`, `IconTile`, `Initials`, `PrintButton`, `SettingRow`, `Pagination`, `CountTabs`; un solo marco público (`SurveyShell` parametrizable).

**Ola 4 — Formularios y estados vacíos.** Altas largas a `FormSheet` (Billing, consola, quejas, NOM-037, Ley Silla, intervenciones, difusión, informe 7.7, vacaciones, marca blanca); diálogos cortos a `FormDialog`; `ConfirmDialog` en todo borrado (llaves de acceso, comisión, puesto, Humi, logo); `action` en cada `EmptyState`; áreas táctiles secundarias del panel (`center-picker`, `cut-participation`, `level-control`, Canales); anchos de página (configuración, expediente, versión de política, listas de NOM-037, selector de empresas).

**Ola 5 — Pulido.** Tipografía según la Ola 1, contenedores, radios y paddings, sombras, trazos de íconos, transiciones, tono («usted» en el portal, «tú» en el panel), elipsis, ids repetidos (`telework/route-before`) y piezas sin uso (`PersonShell`, piezas de `ui/sidebar`).

---

## 8. Conteo por grupo y severidad

Las contradicciones y huecos del DS no entran en estos conteos: son las 16 filas de la sección 3 (13 piden decisión, 2 sin contradicción en main y 1 resuelta).

| Grupo | Alta | Media | Baja | Total |
|---|---:|---:|---:|---:|
| Marco de la app y sidebar | 0 | 11 | 9 | 20 |
| NOM-035: campañas, resultados, intervenciones, difusión | 2 | 19 | 10 | 31 |
| NOM-037 y Ley Silla | 3 | 20 | 9 | 32 |
| Escucha: clima y pulso, denuncias, difusión pública, Humi | 1 | 16 | 7 | 24 |
| Operación: asistencia, vacaciones, organización, compensación | 2 | 14 | 10 | 26 |
| Administración, consola, portal de la persona | 0 | 23 | 4 | 27 |
| **Total** | **8** | **103** | **49** | **160** |

Severidades normalizadas respecto de lo que propusieron los auditores y de la revisión:

- **Pasaron a la sección 3:** paleta ⌘K (`command-palette.tsx:107`) y «Atrás» del portal (`person-frame.tsx:54-65`), como contradicciones; el contador del grupo plegado (`nav-group.tsx:42`), como hueco por documentar en `Sidebar.md:6`; y los usos de `risk-*` en avisos y plazos (antes 3 medias: NOM-037 y Ley Silla, clima y quejas, ruta NOM-035), porque la regla «`risk-*` solo con `RiskLevel`» no está en el DS.
- **Subieron a media:** caption fuera de escala en NOM-035; vacío a mano de `people-table`; `Badge` y pestañas a mano en Operación (`week-heading`, `kiosk-status`, `report-part`, `record-tabs`, `org-view-switch`); las pestañas a mano de `cut-participation` en Escucha (la misma pieza duplicada que `record-tabs`); `SettingRow` en `leave/settings` (pieza del DS que falta); `tracking-tight` en `home-greeting` (tipografía fuera del token).
- **Bajaron a baja:** tamaño de KPI en NOM-035 y en Escucha (el criterio pone el tamaño de KPI en pulido; la falta de `KpiCard` es decisión de la Ola 1); sombras de tarjeta en Compensación; `delete-user.tsx:25` (vuelve a baja: la subida dependía de la regla de `risk-*`); el id repetido de `telework/route-before` (de alta a baja: no cruza nombres accesibles).
- **Se quedaron con razón escrita:** el contorno de las opciones de `close-case-dialog.tsx:61` en media (el radio nativo conserva su borde ≥ 3:1); `app-error-fallback.tsx:19` en baja frente a `error.tsx:51` en media (el fallback vive fuera de la app de Inertia y no tiene empresa que firmar); `report-scenario-table` en media solo por `font-bold` (la franja y la opacidad son pulido, como `correction-list-item` y `bg-muted/50`).
- **Nuevos al completar la cobertura de páginas:** `leave/statement-sheet.tsx:23` (h1 en 30/40 con −0.015em, media). Los paddings de `assignment-table`, `import-instructions` y `union-import-instructions` se sumaron a una baja que ya existía.

## Descartados al verificar

Ninguno se descartó: los nueve defectos propuestos como alta existen en main. Uno bajó de severidad:

- `telework/route-before.tsx:15-18`: el `id="before"` sí se repite dentro del `map`, pero todas las secciones llevan el mismo encabezado («Antes de seguir»), así que el nombre accesible no se cruza. Queda en baja: HTML inválido, y las secciones no nombran su centro.

Las 8 altas, confirmadas en el worktree de main:

- `survey-navigation.tsx:38` y `guide-intro.tsx:88`: `md:h-10` confirmado; `Button size="lg"` (`ui/button.tsx:26`) no extiende el área táctil, a diferencia de `sm`.
- `portal-support.tsx:27-62`: `<main max-w-[560px]>` propio; `tests/Unit/PageWidthTest.php:63` la fija como portal. (`app/Http/PageFrame.php:29` solo la pone en `STANDALONE_NAMES`, la lista de páginas con marco propio, junto a la landing y el blog: no prueba que sea portal.)
- `telework/portal-section.tsx:27` (`WorkerFrame`) y `:60` (`PortalShell`); `portal-checklist.tsx:24` también usa `PortalShell`.
- `question-group.tsx:34`: `focus-visible:ring-ring/50`, en la lista del panel y en la del portal.
- `photo-picker.tsx:35`: `size-9` sin `touch-hit`.
- `engagement/portal-climate.tsx:24` (`SurveyShell`) y `portal-feedback.tsx:33/47`.
- `qr-scanner.tsx:50-55`: ni el componente ni `hooks/use-qr-scanner.ts` manejan el foco, y `punch-scan-first.tsx:21` lo monta directo, sin `Dialog`. Incumple WCAG 2.4.3 y 2.4.11 y el contrato de `aria-modal`; no 2.1.1, porque «Cerrar» (:83-90) se alcanza con Tab.
- `leave/portal-team.tsx:27/41`, `portal-statement.tsx:25` y `organization/portal-team.tsx:31` con `PortalShell`.
