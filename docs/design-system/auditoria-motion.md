# Auditoría de movimiento (Motion, View Transitions y CSS)

Fecha: 2026-11-28. Solo lectura de código e investigación; no se corrió ningún test ni se midió nada en dispositivos.
Versiones instaladas: `motion` 14.10.1, `@inertiajs/react` 3.9.1 (Inertia v3, no v2), `tw-animate-css` 1.4.0, `sonner` 2.0.8,
React 19, Tailwind v4.

## Veredicto

**Estamos bien en disciplina y cortos en cobertura: 7.5 / 10.** La base ya es la de un producto serio (curvas fuertes con
token, salidas más rápidas que las entradas, menús que nacen de su disparador, transición de página con View Transitions,
`prefers-reduced-motion` global, pruebas que lo hacen cumplir). Lo que falta no es «más animación»: es llevar la misma
gramática a donde hoy no llega (portal, encuesta y acceso cambian de pantalla de golpe; las pestañas saltan; las filas
aparecen y desaparecen sin explicar a dónde se fueron; guardar no confirma en el lugar) y cerrar una docena de
inconsistencias. Motion, la librería, hoy se usa casi solo en la landing: en el panel carga 47.5 KB gzip para una sola
ficha que se desliza en el celular.

El criterio que ordena todo el reporte (precisión de Victor): **Humetría es un SaaS, no una landing.** En el panel y el
portal la animación explica (de dónde viene algo, a dónde se fue, qué cambió, que tu acción se registró) y es rápida, casi
invisible. Si no explica nada, no va. Cada patrón de abajo lleva su veredicto: **SaaS sí**, **solo landing** o **no: slop**.

Este reporte es un delta contra la gramática que ya existe (`docs/design-system/design-system.md:124-137`, `DESIGN.md:183`
y `:361`, `docs/design-system/decisiones.md:27-28`). Donde un deseo choca con una regla aceptada (≤ 300 ms, sin rebote,
sin propiedades de layout, «nunca se mueve solo», diálogos centrados), no lo doy por hecho: va a «Decisiones para Victor».

## 1. Inventario

### 1.1 Lo que ya hace cumplir el sistema

| Qué | Dónde | Duración y curva |
| --- | --- | --- |
| Tokens de curva | `resources/css/app.css:165-167` | `ease-out` (0.23, 1, 0.32, 1), `ease-in-out` (0.77, 0, 0.175, 1), `ease-drawer` (0.32, 0.72, 0, 1). **No hay tokens de duración.** |
| Transición de página (panel) | `resources/js/lib/page-transition.ts`, `resources/js/app.tsx:96-99`, `app.css:342-395`, `layouts/app/app-sidebar-layout.tsx:25,33` | Sale 120 ms, entra 220 ms subiendo 4 px, `ease-out`. Solo GET a otra ruta; envíos, recargas parciales y misma ruta no animan. Sidebar, barra superior, barra de pestañas, Humi y primeros pasos son capas aparte que no parpadean. |
| Movimiento reducido global | `app.css:397-415` | Quita escalas y desplazamientos de `tw-animate-css`; la página solo se desvanece. |
| Diálogo | `components/ui/dialog.tsx:39,58` | Entra 200 ms desde `scale(0.96)`, sale 150 ms, centrado. Fijado por `tests/Unit/ShadcnAdjustmentsTest.php:162`. |
| Panel lateral | `components/ui/sheet.tsx:37,59` | 300 ms / 200 ms, `ease-drawer`. Fijado por `ShadcnAdjustmentsTest.php:100`. |
| Menú, select, popover, tooltip | `ui/dropdown-menu.tsx:43`, `ui/select.tsx:66`, `ui/popover.tsx:31-33`, `ui/tooltip.tsx:43` | Nacen de su disparador (`origin-(--radix-…-transform-origin)`), 200 ms (tooltip 150) / 100 ms. Fijado por `ShadcnAdjustmentsTest.php:144`. |
| Presión | `ui/button.tsx:8`, `ui/calendar.tsx:41`, tarjetas del portal (`worker-access/home-sections.tsx:30`, `account-link.tsx:21`, `seating/portal-task-card.tsx:26`) | `scale(0.97)` (0.99 en tarjetas), 150 ms. |
| Casilla | `ui/checkbox.tsx:22` | La palomita entra 150 ms desde `scale(0.5)`. |
| Calendario | `app.css:441-463` | Semanas entran 200 ms, salen 150 ms, 12 px. |
| Sidebar que se despliega | `app.css:420-436` (`unfold`) | 200 / 150 ms, anima **altura**. |
| Informe (excepción con nombre) | `app.css:620-650`, `components/results/*`, `humetria/bar-meter.tsx:50`, `hooks/use-count-up.ts` | Barras 850 ms, bloques 600 ms, cuadros 380 ms, cifras 1.2 s; una sola vez, nunca con movimiento reducido ni en papel. |
| Humi | `app.css:668-815` | Entrada 240 ms, panel 260 / 200 ms, botón 200 ms; con movimiento reducido solo desvanece 160 ms. |
| Toasts | `ui/sonner.tsx`, `app.css:240-242` | Sonner; se quitó el desvanecido de opacidad porque a media transición el texto cae a 2.5:1 (lo detecta axe). |
| Navegación instantánea | `nav-main.tsx:76`, `nav-submenu.tsx:67`, `app-sidebar.tsx:75`, `user-menu-content.tsx:70` | `prefetch` de Inertia en el menú. |

Uso de clases en `resources/js` (2 091 `.tsx`): `duration-150` × 72, `duration-200` × 43, `duration-100` × 29,
`duration-300` × 12, `duration-700` × 1, `duration-1000` × 1; `ease-out` × 116; `transition-colors` × 92;
`transition-all` × 3; `motion-reduce:` × 33; `motion-safe:` × 19.

### 1.2 Dónde se usa Motion (la librería)

20 archivos importan `motion/react`; 15 son de la landing.

| Superficie | Archivos | Qué hace |
| --- | --- | --- |
| Design system | `components/humetria/glide-chips.tsx:4,31,47` | `layoutId`: la ficha que se desliza entre elementos. Resorte `duration 0.45, bounce 0.12`. |
| Panel (solo celular) | `components/mobile-tab-bar.tsx:30-56` | `LazyMotion domMax` + `MotionConfig reducedMotion="user"` + nonce, para `GlideChips`. |
| Portal | `components/worker-access/portal-tab-bar.tsx:46-108` | Igual. |
| Landing | `pages/landing.tsx:27`, `pages/tool.tsx:42`, `pages/guide.tsx:27`, `landing/motion-frame.tsx` | Proveedores `LazyMotion domMax strict`. |
| Landing | `landing/tools-menu-panel.tsx:33-41`, `landing/resources-menu.tsx:59-67` | Menús: entran 220 ms, salen 150 ms (`AnimatePresence`). |
| Landing | `landing/tool-page-step-stage.tsx:56-72` (350 ms), `landing/tool-page-pick.tsx:76-92` (250 ms), `landing/privacy-demo.tsx:39-45` (180 ms, con `blur(4px)`) | Cambio de contenido con `AnimatePresence mode="wait"`. |
| Landing | `hooks/use-animated-pesos.ts:12`, `landing/pricing-cost.tsx:28` | Cifra con resorte sobreamortiguado en un motion value (sin re-render). |
| Landing | `hooks/use-scroll-fill.ts:13` | `useScroll` para la línea de «cómo funciona». |
| Landing | `landing/loop-video.tsx:31`, `tool-film-player.tsx:14`, `tool-page-steps.tsx:16` | `useReducedMotion` para detener video y pasos. |

No se usa en ningún lado: prop `layout` de Motion, `LayoutGroup`, `drag`, `whileTap`, `whileInView`, `AnimatePresence` en el panel,
`mode="popLayout"`.

**Peso (medido en el build local de hoy, `public/build`, no en producción):** todo Motion con `domMax` vive en un chunk
compartido, `glide-chips-*.js`: 142 020 bytes, 47 514 gzip. Lo importan de forma estática `layouts/app-layout.tsx` (por
`MobileTabBar`, que es `md:hidden`: en escritorio se descarga y no se usa), la landing, las páginas de herramienta y guía y
`pages/worker-access/home.tsx`.

**CSP:** verificado en el código de la librería. El `nonce` de `MotionConfig` solo se consume en
`node_modules/framer-motion/dist/es/components/AnimatePresence/PopChild.mjs:99-150`, es decir, **Motion solo inyecta un
`<style>` con `AnimatePresence mode="popLayout"`**. El resto lo escribe por CSSOM (`element.style`), que la CSP no bloquea.
Los seis proveedores ya pasan el nonce (`@/lib/csp-nonce`). Ojo en SSR: `style-src` no lleva `'unsafe-inline'`
(`app/Http/Middleware/SecurityHeaders.php:154`), así que un `initial={{ opacity: 0 }}` renderizado por el servidor llega
como atributo `style` y el navegador lo descarta; no lo probé, pero es la razón por la que la landing revela con atributos
`data-reveal` y no con `initial`.

### 1.3 Por superficie

**Panel (`/admin`).** Transición de página sí. Diálogos, panel lateral y menús con la gramática. Carga: la barra de
progreso de Inertia y `Spinner` dentro del botón que envía (295 usos en 145 archivos, 111 atados a `processing`); eso es
correcto para un envío. `Skeleton` solo en Humi, `tenancy/humi-settings-dialog.tsx:48`, `demos/demo-metrics.tsx:25` y el
sidebar. Un solo controlador usa `Inertia::defer` y ninguna página usa `<Deferred>`. `optimistic` de Inertia se usa una
vez (`hooks/use-first-steps-actions.ts:34`). Pestañas (`humetria/count-tabs.tsx:54`, `humetria/section-tabs.tsx:41`): solo
cambian de color, el indicador salta.

**Portal (`/me`).** Barra de pestañas con ficha que se desliza. Entradas de pantalla con `animate-in` de 200 ms
(`worker-access/home-screen.tsx:67`, `state-message.tsx:41`, `attendance/punch-done.tsx:60-63`, `week-gate.tsx:12`,
`seating/portal-done.tsx:24`). Escáner y «Verificando» (`app.css:496-560`). **No tiene transición de página:**
`view-transition-name: page` solo existe en `app-sidebar-layout.tsx:33` y `root` tiene `animation: none`
(`app.css:350-353`), así que el portal, la encuesta, el acceso y `auth/*` cambian de golpe. `design-system.md:199` promete
lo contrario para la app instalable. Hojas inferiores (`attendance/correction-sheet.tsx:40`, `week-dispute-sheet.tsx:32`,
`punch-offline-sheet.tsx:38`, `leave/request-sheet.tsx:32`, `leave/requests-workspace.tsx:51`): entran bien, no se pueden
arrastrar para cerrar.

**Encuesta.** Casi sin movimiento, y está bien: opción con transición de borde (`campaigns/survey/survey-question.tsx:74`),
arco de avance (`survey-arc.tsx:33`, 200–300 ms). El paso cambia por `key` sin transición
(`campaigns/survey/survey-step.tsx:52`, `engagement/survey/survey-step.tsx:25`). Nada avanza solo.

**Landing.** Revelado al hacer scroll por CSS y `IntersectionObserver` (`hooks/use-scroll-reveal.ts`,
`app.css:1069-1220`: 400–900 ms, hasta 1 200 ms en una barra), entrada del titular 700 ms, menús y demos con Motion,
videos que respetan movimiento reducido. Seguro para SSR: sin JavaScript todo es visible.

### 1.4 Inconsistencias (cada una verificada en su línea)

| # | Qué | Dónde | Regla que rompe |
| --- | --- | --- | --- |
| 1 | Resorte de 450 ms con rebote 0.12 en panel y portal | `humetria/glide-chips.tsx:4` | ≤ 300 ms y «sin rebotes» (`design-system.md:128-129`). Se ve bien; o se nombra como excepción o se baja a `bounce: 0`. |
| 2 | Curva con rebote en la landing | `app.css:1176-1179` (`reveal-pop`, 1.56 de sobrepaso) | «Nada de rebotes». |
| 3 | El escáner anima `top` y rebota al encontrar (0.6 → 1.08 → 1, 320 ms) | `app.css:496-537` | Propiedad de layout en bucle infinito, justo en el celular de gama baja; sobrepaso. |
| 4 | Curvas por palabra clave de CSS en vez del token | `app.css:514`, `:703`, `:707` (`ease-in-out`), `:711` (`ease-out`) | En CSS crudo la palabra clave es la curva débil del navegador, no el token `var(--ease-*)`. |
| 5 | Curva propia del informe sin token | `app.css:621-624` (0.2, 0.7, 0.2, 1) | Tercera curva de salida sin nombre. |
| 6 | `transition-all` | `ui/input-otp.tsx:47`, `ui/sidebar.tsx:288`, `two-factor/two-factor-recovery-codes.tsx:106` | La auditoría anterior ya lo pedía en cero. La de 2FA va de `h-0` a `h-auto`: la altura no se anima, salta. |
| 7 | `ease-linear` | `ui/sidebar.tsx:288`, `landing/film-chapters.tsx:55` | «Nada de `ease-linear`». El del video sigue el tiempo real: excepción legítima, sin nombre. |
| 8 | Barras que animan `width` | `humetria/progress-bar.tsx:30`, `humetria/flow-progress.tsx:33`, `landing/film-chapters.tsx:55` | Layout en vez de `transform`. Ninguna de las dos lleva curva; `progress-bar` tampoco `motion-reduce`. |
| 9 | Sidebar anima `width`, `left`, `margin`, `padding` 300 ms | `ui/sidebar.tsx:217,227,402,471`, `app-sidebar.tsx:76` | Layout. Es el default de shadcn y una acción rara; lo dejaría, con nombre. |
| 10 | `duration-700` | `humetria/arc-meter.tsx:68` | > 300 ms fuera del informe: el arco se usa en tarjetas de clima, teletrabajo, el kiosco y Marcar; la encuesta ya lo baja a 300 (`survey-arc.tsx:33`). |
| 11 | Dos contadores distintos | `hooks/use-count-up.ts` (estado de React, re-render por cuadro, 1.2 s) y `hooks/use-animated-pesos.ts` (motion value, sin re-render) | Misma idea, dos mecanismos. |
| 12 | Seis proveedores `LazyMotion domMax` copiados | `mobile-tab-bar.tsx`, `portal-tab-bar.tsx`, `landing/motion-frame.tsx`, `pages/landing.tsx`, `pages/tool.tsx`, `pages/guide.tsx` | Mismo bloque (features + `reducedMotion` + nonce) repetido; el siguiente olvidará el nonce. |
| 13 | Humi flota y mira en bucle | `app.css:702-708` (`humi-bob` 3.4 s, `humi-look` 1.6 s) | «Nunca se mueve solo». `humi-look` es estado «pensando» (legítimo); `humi-bob` es decoración: decisión. |
| 14 | Tooltips sin retraso inicial | `app.tsx:101` (`delayDuration={0}`) | Emil Kowalski recomienda retraso en el primero y cero en los siguientes; aquí todos son inmediatos. Menor. |
| 15 | Duraciones como números sueltos | 151 usos de `duration-*` | No hay token: nada impide un `duration-500` mañana fuera de `ui/sheet.tsx`. |

Movimiento reducido: no encontré una animación de desplazamiento o escala que lo ignore. `Skeleton` (`ui/skeleton.tsx:7`),
`Spinner` (`ui/spinner.tsx:10`), `attendance/qr-status-line.tsx:34` y `kiosk-status.tsx:19` siguen girando o pulsando con
movimiento reducido; son indicadores de estado (esenciales en el sentido de WCAG 2.3.3) y los dejaría.

## 2. Qué dicen las fuentes

Verificado (la página cargó y dice esto):

- **Inertia v3, View Transitions:** soporte oficial con la opción `viewTransition` (booleano o función que recibe el
  `ViewTransition`), en `router.visit`, en `<Link viewTransition>` y global con `defaults.visitOptions`; cae a cambio normal
  donde no hay API; para elementos compartidos basta el mismo `view-transition-name` en las dos páginas.
  https://inertiajs.com/docs/v3/the-basics/view-transitions
- **Inertia v3, props diferidas:** `<Deferred data fallback>` con bandera `reloading` para atenuar datos viejos.
  https://inertiajs.com/docs/v3/data-props/deferred-props
- **Inertia v3, optimista:** `router.optimistic(...)`, `form.optimistic(...)`; revierte solo en 422 u otro fallo.
  https://inertiajs.com/docs/v3/the-basics/optimistic-updates
- **View Transitions, mismo documento:** la página queda congelada mientras se prepara; una transición a la vez (una nueva
  salta la anterior al final); un nombre duplicado cancela la transición; la vista vieja es una foto.
  https://developer.chrome.com/docs/web-platform/view-transitions/same-document . MDN lo marca Baseline 2025 («newly
  available» desde octubre de 2025). https://developer.mozilla.org/en-US/docs/Web/API/Document/startViewTransition
- **View Transitions entre documentos:** `@view-transition { navigation: auto; }` en las dos páginas, mismo origen; Chrome
  y Edge 126, Safari 18.2, Firefox no; Chrome la salta si la navegación tarda más de 4 s.
  https://developer.chrome.com/docs/web-platform/view-transitions/cross-document
- **Motion, layout:** `layout` y `layoutId` animan tamaño y posición con `transform`; la escala puede deformar hijos, radios
  y bordes; `LayoutGroup`, `layoutScroll`, `layoutRoot`. La misma página compara: View Transitions es barata para
  desvanecidos, pero no se interrumpe, bloquea el puntero y corre una a la vez.
  https://motion.dev/docs/react-layout-animations
- **Motion, peso:** `motion` no baja de 43 kb; con `m` + `LazyMotion` el arranque queda en poco más de 5 kb;
  `domAnimation` +24 kb (animaciones, variantes, salida, tap/hover/focus); `domMax` +38 kb (lo anterior más arrastre y
  layout). https://motion.dev/docs/react-reduce-bundle-size y https://motion.dev/docs/react-lazy-motion (carga asíncrona
  de features con `import()`).
- **Motion, accesibilidad:** `reducedMotion="user"` apaga transform y layout y conserva opacidad y color.
  https://motion.dev/docs/react-accessibility
- **Motion, `AnimatePresence`:** modos `sync`, `wait` (uno a la vez) y `popLayout` (saca del flujo al que sale; pide `ref`
  y padre posicionado). https://motion.dev/docs/react-animate-presence
- **Motion, resortes:** por duración (`duration`, `bounce`; 0 no rebota) o por física; `visualDuration`.
  https://motion.dev/docs/react-transitions
- **Emil Kowalski:** toda animación necesita propósito; cuanto más frecuente, menos animación; lo que dispara el teclado no
  se anima; menos de 300 ms. https://emilkowal.ski/ui/you-dont-need-animations . Botón a 0.97 al presionar; no entrar desde
  `scale(0)`; popovers con origen en su disparador; `ease-out` propio. https://emilkowal.ski/ui/7-practical-animation-tips
- **Sonner:** transiciones y no keyframes porque se pueden interrumpir; deslizar para descartar con impulso.
  https://emilkowal.ski/ui/building-a-toast-component
- **Vaul:** `cubic-bezier(0.32, 0.72, 0, 1)` (la misma que nuestro `ease-drawer`) en 500 ms; arrastrar para cerrar por
  distancia o velocidad; solo arrastra con el contenido arriba. https://emilkowal.ski/ui/building-a-drawer-component
- **Rauno Freiberg:** interacción en menos de 200 ms; no animar lo frecuente ni el cambio de tema; optimista con reversa;
  valores en tiempo real por ref y no por re-render. https://interfaces.rauno.me/
- **Vercel:** solo `transform` y `opacity`; nunca `transition: all`; interrumpible; origen donde nace el gesto; indicador de
  carga con retraso de 150–300 ms y mínimo visible de 300–500 ms; el esqueleto calca el contenido final.
  https://vercel.com/design/guidelines
- **Material (documento de Android, no m3.material.io):** *container transform* (un contenedor se convierte en otro: tarjeta
  o botón a detalle), *shared axis* (pasos o jerarquía), *fade through* (destinos sin relación), *fade* (diálogo, menú).
  https://github.com/material-components/material-components-android/blob/master/docs/theming/Motion.md
- **Nielsen:** 0.1 s se siente instantáneo, 1 s no rompe el hilo, 10 s es el límite de atención.
  https://www.nngroup.com/articles/response-times-3-important-limits/ . Esqueleto para cargas de página, spinner de 2 a
  10 s en un módulo, barra desde 10 s, nada debajo de 1 s. https://www.nngroup.com/articles/skeleton-screens/
- **Doherty:** 400 ms. https://lawsofux.com/doherty-threshold/
- **WCAG 2.3.3 (AAA):** el movimiento disparado por interacción se puede apagar salvo que sea esencial; técnica:
  `prefers-reduced-motion`. https://www.w3.org/WAI/WCAG22/Understanding/animation-from-interactions.html
- **web.dev:** animar `top`/`left` dispara layout; restringirse a `transform` y `opacity`.
  https://web.dev/articles/animations-guide

No verificado (no cito nada de ellas):

- Apple HIG, Motion (`developer.apple.com/design/human-interface-guidelines/motion`): la página llegó vacía.
- Material 3 (`m3.material.io`, transiciones y tokens de duración): llegó vacía, igual que en la auditoría anterior.
- Stripe (artículo de Michaël Villar en Medium): 403.
- Linear (`linear.app/now/how-we-redesigned-the-linear-ui`): cargó, pero no habla de movimiento.
- `animations.dev`: cargó, es la página de venta del curso; sin contenido citable.
- Paco Coursey: no lo consulté.
- Que Emil Kowalski recomiende dejar los modales centrados (sin origen en el disparador) lo recuerdo, pero no apareció en
  las páginas que cargaron.

## 3. Patrones

Costo y riesgo: bajo / medio / alto. Ningún patrón de esta tabla pide una dependencia nueva.

### 3.1 Panel y portal (SaaS)

| # | Patrón | Veredicto | Dónde en Humetría | Cómo, con lo que hay | Costo | Riesgo | Prioridad |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Transición de página | **SaaS sí** (ya está en el panel) | Falta en el portal (`worker-access/worker-frame.tsx`), `layouts/auth/auth-split-layout.tsx` y las páginas standalone | Poner `[view-transition-name:page]` en el contenedor de contenido de esos marcos; la CSS ya existe. La barra del portal necesita su capa (`tab-bar`) como la del panel | Bajo | Bajo. Sin API no pasa nada. Verificar que no haya dos `page` a la vez (cancela la transición) | 1 |
| 2 | Indicador de pestaña que se desliza | **SaaS sí**: dice «cambiaste de vista, sigues en el mismo lugar» | `humetria/count-tabs.tsx:54` (decenas de pantallas; hoy la ficha activa es el fondo del propio enlace) y `humetria/section-tabs.tsx:41` (ancla dentro de la página; hoy es su `border-b-2`) | Las dos necesitan un elemento indicador real. `CountTabs`: la ficha lleva un `view-transition-name` propio y el navegador la desliza entre la página vieja y la nueva; como sus pestañas cambian solo el query (misma ruta), hay que pedir `viewTransition` en su `Link` **y** apagar el cruce de `page` en ese caso, porque `design-system.md:131` dice que la misma ruta no se anima (decisión 10). `SectionTabs` no navega: ahí va `GlideChips` (`layoutId`) o una barra con `transform` | Medio | Medio: dos barras en una pantalla duplicarían el nombre y cancelarían la transición; el nombre va por componente y una prueba lo cuida | 1 |
| 3 | Confirmación en el lugar al guardar | **SaaS sí**: «tu acción se registró» | `humetria/form-sheet.tsx`, `form-dialog.tsx:80`, `setting-row.tsx`, ajustes | El botón pasa de «Guardar» a spinner a palomita 1 s (cruce de 150 ms, ancho fijo para que no brinque). CSS o `AnimatePresence mode="wait"` | Medio | Bajo. La palomita no sustituye al toast donde el panel se cierra | 2 |
| 4 | Optimista | **SaaS sí**: la mejor animación es que no haya espera | Interruptores de ajustes, marcar acción como hecha (`interventions`), acuses, lista de primeros pasos | `router.optimistic` / `form.optimistic` de Inertia v3; ya hay un uso de referencia en `hooks/use-first-steps-actions.ts:34` | Medio | Medio: solo donde el fallo es raro y reversible; nunca en lanzar campaña, pagos ni nada auditado | 2 |
| 5 | Fila que entra o sale explicando a dónde fue | **SaaS sí**, selectivo | Listas de tarjetas (acciones de intervención, pendientes del portal `worker-access/home-pending.tsx`, primeros pasos), no tablas paginadas | `AnimatePresence` + `layout` de Motion en la lista; salida 150 ms con desvanecido, los vecinos cierran el hueco | Medio | Medio: `layout` deforma radios y bordes (doc de Motion); tablas `<tr>` no; en listas paginadas la fila nueva viene del servidor y el orden cambia | 3 |
| 6 | Diálogo que nace de su botón | **SaaS sí, en dosis**: ver decisión 1 | `ui/dialog.tsx`, `humetria/confirm-dialog.tsx`, `form-dialog.tsx` | Tres rutas en la decisión 1 | Bajo a alto | Bajo a alto | 3 |
| 7 | Presión en todo lo que se presiona | **SaaS sí** | Pestañas, opciones de `Select`, `pill-choice.tsx:28`, `option-rows.tsx`, filas elegibles (ya señalado en `auditoria-ui-ux.md:185`) | `active:bg-accent` o `active:scale-[0.99]` con `motion-reduce` | Bajo | Nulo | 2 |
| 8 | Carga que deja ver la forma | **SaaS sí**, donde de verdad hay espera | Resultados, tablero, reportes de compensación | `<Deferred fallback={esqueleto que calca}>`; aparece tras ~200 ms y el contenido entra con desvanecido de 150 ms; al recargar, `reloading` atenúa en vez de vaciar | Medio | Medio: el esqueleto que no calca causa salto de layout; las pruebas de humo deben esperar el dato | 3 |
| 9 | Hoja inferior que se arrastra para cerrar | **SaaS sí**, solo portal en celular | `attendance/correction-sheet.tsx`, `week-dispute-sheet.tsx`, `punch-offline-sheet.tsx`, `leave/request-sheet.tsx` | `drag="y"` de Motion: `domMax` ya lo trae (`features-max.mjs`). Hay que rehacer la hoja inferior sobre Radix con `forceMount`. Vaul lo resuelve entero pero es dependencia nueva y su repositorio se declara sin mantenimiento (decisión 4) | Alto | Alto: scroll interno contra arrastre, gama baja, pruebas de navegador | 4 |
| 10 | Cifra que cuenta | **SaaS sí solo en el informe y cuando la cifra cambia por tu acción** (un filtro, un escenario). Al cargar el tablero: **no: slop** | `results/report-kpi.tsx:26`, `compensation/report-figure.tsx:15`; candidato: escenarios de compensación al mover un valor | Unificar en un solo hook con motion value (sin re-render por cuadro) | Bajo | Bajo; una cifra calculada en el navegador que no viene en props lleva `ph-mask` | 3 |
| 11 | Barra de avance con `transform` | **SaaS sí** (corrección) | `humetria/progress-bar.tsx:30`, `flow-progress.tsx:33` | Relleno al 100 % de ancho con `translateX(-(100 - n)%)` dentro del riel con `overflow-hidden` | Bajo | Bajo | 2 |
| 12 | `prefetch` en pestañas y enlaces de fila | **SaaS sí**: sin espera no hay nada que animar | `count-tabs.tsx`, `section-tabs.tsx`, enlaces de detalle | `prefetch` de Inertia, como ya hace el menú | Bajo | Bajo: más peticiones; nunca al suplantar (ya se cuida en `impersonation-banner.tsx`) | 2 |
| 13 | Dirección al navegar (adelante entra por la derecha, atrás por la izquierda) | **No: slop** hoy (adorno de app nativa que aquí no explica más que el cruce actual); se reconsidera si el portal crece en profundidad | Portal | Pide tipos de View Transition; la doc de Inertia no muestra cómo pasarlos | Medio | Medio | — |
| 14 | Toasts apilados | **SaaS sí** (ya está) | `ui/sonner.tsx` | Nada | — | — | — |
| 15 | Escalonar filas de tabla al cargar | **No: slop** | — | Lo ves cien veces al día; estorba (Emil, Rauno) | — | — | — |
| 16 | Entradas de tarjetas del tablero una tras otra, fade-up al hacer scroll dentro del panel | **No: slop** | — | No explica nada | — | — | — |
| 17 | Rebote, sacudida de error, confeti, brillo que sigue al cursor, tarjetas que se inclinan | **No: slop** | — | Infantil o decorativo (anti-referencias de `PRODUCT.md`) | — | — | — |
| 18 | Animar el cambio de tema, o lo que dispara el teclado | **No: slop** | — | Rauno y Emil coinciden: estorba en lo frecuente | — | — | — |

### 3.2 Encuesta (trato de «usted»; nunca avanza sola)

Regla dura: **la animación nunca empuja.** Nada se mueve antes de que la persona presione; nada tiene cuenta regresiva;
ninguna opción se ilumina, late o se sugiere; la pantalla final no celebra.

| # | Patrón | Veredicto | Dónde | Cómo | Costo | Riesgo |
| --- | --- | --- | --- | --- | --- | --- |
| E1 | Cruce entre preguntas después de presionar «Siguiente» | **Sí**: explica «cambió la pregunta» (hoy dos reactivos parecidos se confunden) | `campaigns/survey/survey-step.tsx:52`, `engagement/survey/survey-step.tsx:25` | Desvanecido de 150 ms del bloque de pregunta, sin desplazamiento lateral (el desplazamiento sugiere prisa). El foco va al encabezado nuevo | Bajo | Medio: flujo crítico con pruebas de navegador; el texto no puede leerse a media opacidad por axe |
| E2 | Respuesta marcada | **Sí** (ya está) | `survey-question.tsx:74` | Borde 150 ms; no agregar más | — | — |
| E3 | Avance | **Sí** (ya está) | `survey-arc.tsx:33`, `section-progress.tsx` | El arco se llena solo cuando la persona avanza | — | — |
| E4 | Avance automático al elegir, temporizadores, celebración al terminar | **No** | — | Rompe «la encuesta nunca avanza sola» y el tono | — | — |

### 3.3 Landing (vende, pero sin slop)

| # | Patrón | Veredicto | Dónde | Estado y oportunidad | Costo | Riesgo |
| --- | --- | --- | --- | --- | --- | --- |
| L1 | Revelar al hacer scroll | **Solo landing** | `hooks/use-scroll-reveal.ts`, `app.css:1121-1220` | Hecho y seguro para SSR. Oportunidad: bajar las de 700–900 ms a 400–600 y que no todo revele (hoy es lo más cercano a «fade-up de todo») | Bajo | Bajo |
| L2 | Demos del producto que se mueven | **Solo landing** | `landing/privacy-demo.tsx`, `tool-page-step-stage.tsx`, `pricing-cost.tsx` | Hecho; es lo que mejor vende porque enseña el producto real | — | — |
| L3 | Transición entre páginas públicas | **Solo landing** | Landing ↔ herramienta ↔ guía ↔ blog (son `<a href>` por regla) | `@view-transition { navigation: auto; }` solo en las páginas públicas (en la CSS global metería toda carga completa de la app), más una regla que les devuelva el cruce de `root`, hoy apagado para todos en `app.css:350-353`. Chrome/Edge 126 y Safari 18.2; en Firefox no pasa nada | Medio | Medio: alcance de la regla y LCP |
| L4 | Motion cargado después de hidratar | **Solo landing** | `pages/landing.tsx:27`, `tool.tsx:42`, `guide.tsx:27` | `LazyMotion features={() => import(...)}`: los menús y demos no se necesitan para pintar | Bajo | Bajo: `strict` ya evita `motion.*` |
| L5 | Rebote en `reveal-pop` | **No: slop** (recomendación; decisión 3) | `app.css:1176-1179` | Quitarlo o nombrarlo | Bajo | — |
| L6 | Parallax, gradientes animados, texto que se teclea, fondos con partículas | **No: slop** | — | — | — | — |

### 3.4 Riesgos transversales

- **Gama baja en el portal:** no medido. Todo lo nuevo del portal usa solo `transform` y `opacity`; el escáner
  (`app.css:496`) es hoy la única animación en bucle sobre `top`. Para medir: Chrome DevTools con CPU 6× en `/me/{slug}` y
  un Android de entrada real, antes y después.
- **SSR:** nada de `initial` de Motion que oculte contenido en páginas de `App\Http\SsrPages`; el patrón es el de
  `data-reveal` (visible sin JavaScript).
- **CSP:** `mode="popLayout"` es lo único que inyecta `<style>`; siempre dentro de un `MotionConfig` con nonce.
- **Pruebas de navegador:** `pageIsHealthy` (`tests/Pest.php:588`) exige página asentada y axe limpio; un texto a media
  opacidad falla contraste (por eso el toast no se desvanece, `app.css:236-242`). Regla: el texto entra con `transform`, o
  con un desvanecido ≤ 150 ms que ya terminó cuando la página «se asienta»; las pruebas sensibles visitan con
  `['reducedMotion' => 'reduce']`, como ya hacen `LandingTest` y `CompensationTest`.
- **Grabación de PostHog:** una cifra animada en el navegador que no venga en props lleva `ph-mask`.
- **Accesibilidad:** todo patrón nuevo declara su versión con movimiento reducido (desvanecido o nada) y mueve el foco
  igual con o sin animación.

## 4. Gramática de movimiento propuesta

Es la que ya existe, con nombre para lo que hoy son números sueltos y con las excepciones escritas.

**Para qué se mueve algo (si no cae en una, no se anima):** (1) origen: de dónde salió; (2) destino: a dónde se fue;
(3) cambio: qué es distinto; (4) acuse: tu acción se registró; (5) estado: el sistema trabaja.

**Duraciones (tokens nuevos en `@theme`, `--duration-*`):**

| Token | Valor | Para qué |
| --- | --- | --- |
| `instant` | 100 ms | Color al pasar o presionar, salida de menús y tooltips |
| `fast` | 150 ms | Presión, casilla, tooltip, salida de diálogo, cruce de contenido |
| `base` | 200 ms | Entrada de menú, popover, select, diálogo; salida de panel lateral |
| `slow` | 300 ms | Panel lateral, sidebar: lo grande que se despliega. Tope de la interfaz |
| `page-out` / `page-in` | 120 / 220 ms | Entre páginas |
| `report` | 600–850 ms | Solo el informe al abrirse, una vez |

**Curvas:** `ease-out` (entrar, salir, responder), `ease-in-out` (lo que ya está en pantalla y se mueve de un lugar a
otro), `ease-drawer` (lo que se despliega). Un resorte con nombre, `glide` (`duration 0.3–0.45, bounce 0`), para lo que
viaja entre dos lugares con Motion. En CSS crudo siempre `var(--ease-*)`, nunca la palabra clave.

**Entrada y salida:** entra desde ≥ 0.96 de escala y ≤ 8 px de desplazamiento; sale más rápido de lo que entró, por donde
entró; lo que flota nace de su disparador; nada entra desde `scale(0)`; el texto nunca se queda a media opacidad más de
150 ms.

**Qué se anima:** `transform` y `opacity` (y color). Excepciones con nombre: sidebar (ancho), `unfold` (alto), trazo del
arco (`stroke-dashoffset`), avance del video (lineal).

**Qué no se anima:** cargas de tabla y de tablero, paginación, filtros, lo que dispara el teclado, cambio de tema, nada en
bucle salvo indicadores de estado (spinner, escáner, «pensando»).

**Por superficie:** panel y portal, lo de arriba. Encuesta: solo acuse y cambio, después del toque, sin desplazamientos.
Landing: puede llegar a 600 ms en revelados y usar demos animadas; mismas curvas; sin rebote salvo decisión 3.

**Motion o CSS:** CSS y View Transitions primero; Motion solo cuando hace falta lo que CSS no puede: viaje entre dos
elementos (`layoutId`), salida de algo que React desmonta (`AnimatePresence`), reacomodo (`layout`), arrastre, cifra con
resorte. Un solo proveedor en `components/humetria/` (features + `reducedMotion="user"` + nonce).

**Pruebas que la harían cumplir** (estilo `tests/Unit/ShadcnAdjustmentsTest.php`, leyendo archivos):

1. Ningún `.tsx` contiene `transition-all`, `ease-linear`, `ease-in ` ni `duration-(500|700|1000)`, salvo una lista de
   excepciones con su razón (`film-chapters.tsx`, `arc-meter.tsx`).
2. Ningún `transition-[…]` nombra `width`, `height`, `top`, `left`, `margin` o `padding` fuera de la lista
   (`ui/sidebar.tsx`, `app-sidebar.tsx`).
3. En `resources/css/app.css` ninguna `animation:` usa `ease-out`, `ease-in-out` o `ease` como palabra clave, y todo
   `@keyframes` que mueve o escala tiene su bloque `prefers-reduced-motion` (lista de nombres contra lista de bloques).
4. `LazyMotion` y `MotionConfig` solo se importan en el proveedor único; todo `motion/react` fuera de `landing/` y
   `humetria/` tiene su razón en la prueba.
5. Ningún `bounce:` distinto de 0 ni `type: 'spring'` con `stiffness` fuera de los resortes con nombre.
6. `view-transition-name` solo toma valores de una lista cerrada (un nombre duplicado cancela la transición).
7. Navegador: una visita con `reducedMotion: reduce` al panel, al portal y a la encuesta afirma que
   `document.getAnimations()` no tiene nada corriendo salvo los indicadores (ya existe para compensación en
   `tests/Browser/CompensationTest.php:481`).
8. Encuesta: tras elegir una opción, la pregunta en pantalla sigue siendo la misma pasado un segundo (ya debe existir como
   regla; se extiende a «ninguna animación corriendo sobre las opciones»).

## 5. Plan en olas

Cada ola es un PR con TDD, diseño aprobado antes de construir (canvas del design system), `DESIGN.md` y
`docs/design-system/design-system.md` actualizados en el mismo PR, revisión a 375/768/1024/1350/2000 px en claro y oscuro,
y `/design-sync` al cierre.

- **Ola 0: poner la casa en orden (bajo costo, sin cambio visible grande).** Tokens de duración; las inconsistencias 3 a 8
  y 10 a 12; proveedor único de Motion; pruebas 1 a 6. Decisiones 2, 3 y 5 antes de empezar.
- **Ola 1: lo que más se nota por menos.** Transición de página en portal, acceso y páginas standalone (patrón 1);
  indicador de pestaña que se desliza (2); presión en todo (7); `prefetch` en pestañas (12); barras con `transform` (11).
- **Ola 2: acuse.** Confirmación en el botón al guardar (3); optimista en interruptores y listas de pendientes (4); cruce
  entre preguntas de la encuesta (E1), con su prueba de «no avanza sola».
- **Ola 3: origen y destino.** Diálogo desde su botón según la decisión 1 (6); filas que entran y salen en listas de
  tarjetas (5); `<Deferred>` con esqueleto en resultados y tablero (8); contador único (10).
- **Ola 4: landing.** Transición entre documentos (L3), Motion diferido (L4), revelados más cortos (L1).
- **Ola 5 (solo si se decide): hoja inferior arrastrable en el portal** (9), con medición en un Android de entrada.

## 6. Decisiones para Victor

1. **¿Cómo nace un diálogo de su botón?** Hoy entra centrado desde 0.96 (regla y prueba).
   - A. Mismo diálogo centrado, pero empieza desplazado unos píxeles hacia el botón que lo abrió. Ejemplo: «Eliminar» en
     una fila de abajo a la derecha; el diálogo llega al centro viniendo de ahí. Barato, sutil, no rompe nada.
   - B. Transformación de contenedor con View Transitions: el botón «Lanzar campaña» se agranda hasta volverse el diálogo.
     Se ve de primer nivel; congela la página un instante, una transición a la vez, y hay que cuidar las pruebas.
   - C. Lo mismo con `layoutId` de Motion sobre Radix: interrumpible, pero el más caro y el que más deforma texto.
   - **Recomendación: A para todos; B como prototipo en un solo lugar de peso (confirmar el lanzamiento de una campaña) y
     decides viéndolo. C no.** Los formularios siguen en `FormSheet`, que ya dice de dónde viene (del borde).
2. **¿La ficha que se desliza (450 ms, rebote 0.12) es excepción o se ajusta?** Ejemplo: la barra inferior del celular.
   **Recomendación:** quitar el rebote (`bounce: 0`) y dejarla en 300–350 ms como resorte `glide` con nombre.
3. **¿La landing puede rebotar?** `reveal-pop` sobrepasa 1.56. **Recomendación:** no; misma regla en todo el producto,
   cambia a `ease-out`.
4. **Hoja inferior arrastrable en el portal: ¿Motion propio, Vaul (dependencia nueva) o nada?** Ejemplo: cerrar «Corregir
   marca» jalando hacia abajo, como en iOS. **Recomendación:** nada por ahora. Vaul es la referencia del patrón, pero su README dice
   «This repo is unmaintained» (https://github.com/emilkowalski/vaul, verificado hoy): no lo agregaría. Si se hace, con
   el arrastre de Motion que ya cargamos, en su propio PR y con medición en un Android de entrada.
5. **¿Humi flota en reposo?** `humi-bob` se mueve solo cada 3.4 s. **Recomendación:** que flote solo en la landing y en
   estados vacíos donde es el protagonista; en el panel, quieto salvo «pensando».
6. **¿Motion fuera del arranque del panel?** Hoy el escritorio descarga 47.5 KB gzip (build local) para una barra que no
   ve. **Recomendación:** sí, cargarlo diferido (`LazyMotion` asíncrono) en la Ola 0; si las olas 2 y 3 usan
   `AnimatePresence` en el panel, el peso ya queda justificado y sigue sin bloquear el arranque.
7. **¿La encuesta cruza entre preguntas?** Ejemplo: al presionar «Siguiente», la pregunta se desvanece 150 ms y aparece la
   nueva, sin deslizarse. **Recomendación:** sí, solo desvanecido y solo tras el toque.
8. **¿Tokens de duración obligatorios?** Cambia 151 usos de `duration-150` y similares por nombre
   (`duration-fast`). **Recomendación:** sí, con la prueba 1; es lo que evita que el sistema se degrade.
9. **¿Cifras que cuentan fuera del informe?** Ejemplo: en un escenario de compensación, al mover el aumento el costo viaja
   a su nuevo valor. **Recomendación:** sí solo ahí (cambia por tu acción); nunca al cargar un tablero.
10. **¿Las pestañas con conteo animan aunque sea la misma ruta?** Hoy la regla dice que un cambio dentro de la misma ruta
    no se anima. Ejemplo: en Empleados, pasar de «Activos» a «Baja»: la ficha se desliza a la otra pestaña y la tabla
    cambia sin cruce. **Recomendación:** sí, solo la ficha; el contenido sigue cambiando en seco, como hoy.
