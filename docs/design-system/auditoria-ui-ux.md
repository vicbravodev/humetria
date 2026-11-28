# Auditoría de UI y UX del design system

Revisión del 2026-11-28 sobre la rama `claude/pill-styling-fix-06fb8e`. Compara el design system de Humetría
(`DESIGN.md`, `docs/design-system/`, `resources/css/app.css`, `components/ui/`, `components/humetria/`) contra las buenas
prácticas publicadas de UI y UX. Empezó como inventario de ajuste óptico y se amplió a todo el sistema.

**Cómo se hizo y qué límites tiene**

- Solo lectura de código y de fuentes en internet. **Nada se midió en el navegador:** los píxeles salen de las clases de
  Tailwind, de los tokens y de las métricas reales de Figtree leídas del archivo de fuente
  (`public/build/assets/figtree-*.woff`). Donde algo solo se puede confirmar en pantalla, lo dice la fila.
- Los números de línea son del 2026-11-28; `badge.tsx`, `button.tsx` y `topic-chips.tsx` se estaban corrigiendo en
  paralelo y aquí aparecen ya corregidos.
- Cada práctica lleva su fuente. Las fuentes que no pude abrir están listadas al final como **no verificadas**; ninguna
  regla de este documento depende solo de ellas.
- Este documento **no es regla**: la regla sigue siendo la app, `DESIGN.md` y `design-system.md`. La sección 13 propone
  qué debería volverse regla.

## 1. Veredicto

El sistema está bien en lo estructural y flojo en el acabado fino y en la disciplina de sus propias escalas.

**Lo que ya cumple, y bien:** áreas táctiles de 44 px con seudoelementos que amplían lo pequeño; foco sólido de 2 px con
separación (concéntrico solo); `hover` que no se queda pegado en el celular (Tailwind v4); contraste documentado token por
token; sombras de dos capas teñidas; cifras tabulares (292 usos); `text-balance` / `text-pretty`; suavizado de fuente;
movimiento corto con salida más rápida que la entrada y `prefers-reduced-motion` global; estados vacíos con siguiente
paso; errores enlazados al campo; centrado vertical del texto (Figtree lo da exacto para mayúsculas y cifras).

**Lo que falla, en tres grupos:**

1. **Ajuste óptico sin sistema.** La corrección de la píldora vive ya en `Badge` y `TopicChips`, pero hay unas 46 píldoras
   hechas a mano en unos 40 archivos que no la tienen. Los radios anidados no descuentan el relleno (`CountTabs`, `Select`).
   El trazo de los íconos cambia de 1 a 3.3 px según el tamaño y contradice el 1.75 px que dice el documento. El chevron
   final de `Select` y `Combobox` queda 3 px más adentro que el texto.
2. **Las escalas declaradas no son las que usa el código.** Tipografía: 17 px (57 usos), 26 px (35), 22 px (15) y 12 px
   (41) no están en la escala; hay tres `font-bold` sin que el peso 700 esté cargado (el navegador lo falsea). Espacio:
   18 px y 22 px suman unos 85 usos fuera de la retícula de 4. Mayúsculas con +0.02 em cuando la tipografía pide de
   +0.05 a +0.12 em. Cuatro opacidades distintas para «deshabilitado».
3. **Piezas que se quedaron con el default de shadcn.** `Sheet` abre en 500 ms con `ease-in-out`, `shadow-lg` y foco con
   `ring` sobre `:focus` (la regla es ≤ 300 ms, `shadow-float`, `outline` en `:focus-visible`). Los botones cambian de
   ancho al cargar. `FormField` no tiene ayuda ni marca de opcional, y por eso «Opcional» vive en placeholders.

Ninguna brecha es de accesibilidad grave. La que más se acerca: no hay `scroll-padding` y hay cinco barras fijas, así que
un control enfocado con teclado puede quedar tapado (WCAG 2.4.11); hay que confirmarlo en el navegador.

## 2. Ajuste óptico

### 2.1 La píldora

La fórmula no la encontré publicada; viene del video que vio el dueño y se deriva así: el extremo de una píldora de alto
`h` es un semicírculo de radio `r = h/2`. Frente a un rectángulo, cada extremo pierde dos esquinas de área
`r²(1 − π/4)`. Repartida en el alto `2r`, la franja que la curva esconde mide en promedio `(1 − π/4)·r ≈ 0.2146·r`.
Para cualquier radio: `2r²(1 − π/4)/alto`.

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Lo que va en el extremo redondo queda concéntrico | Video del dueño; [Jakub Krehel](https://jakub.kr/writing/details-that-make-interfaces-feel-better) (radio concéntrico) | Centro del punto o ícono a `r` del borde | **Cumple** en `ui/badge.tsx:11`: `ps-2.5` (10) + punto de 6 px → centro a 13 px = r | — | — |
| El lado del texto recupera la franja | Derivación de arriba | `padding = base + (1 − π/4)·r`, con el radio real | **Cumple** en `ui/badge.tsx:11` (`pe-[calc(0.625rem+(1-pi/4)*13px)]`) y `humetria/topic-chips.tsx:34`. **No cumple** en las píldoras de la tabla siguiente | La misma `calc`; mejor una utilidad única (abajo) | Alta |
| Cada lado con su padding según lleve ícono | [Jakub Krehel, alineación óptica](https://jakub.kr/components/optical-alignment): menos padding del lado del ícono | `:first-child` / `:last-child` | **Cumple** en `ui/button.tsx:24-26` (`has-[>svg:first-child]:ps-3 has-[>svg:last-child]:pe-3`) | — | — |

Píldoras hechas a mano sin la corrección, agrupadas por alto. «Efectivo» es el padding que se percibe (padding − franja).

| Alto (r) | Franja | Dónde (archivo:línea) | Padding hoy → efectivo |
|---|---|---|---|
| 20 px (10) | 2.1 px | `humetria/count-tabs.tsx:62`, `ui/sidebar.tsx:583`, `nav-submenu.tsx:43`, `nav-group.tsx:42`, `tenancy/company-tabs.tsx:50`, `leave/record-tabs.tsx:46` | 7 → 4.9. Son contadores: con una cifra casi son círculo y está bien; con 2 o 3 cifras se ven apretados |
| 22 px (11) | 2.4 px | `telework/settings-form.tsx:50`, `telework/register-committee-form.tsx:51`, `pages/tenancy/privacy.tsx:34`, `results/screened-row.tsx:42`, `compensation/report-part.tsx:45` | 10 → 7.6 |
| 24 px (12) | 2.6 px | `organization/org-chart-header.tsx:31`, `assistant/humi-markdown-inlines.tsx:28`, `seating/portal-task-card.tsx:44`, `worker-access/home-sections.tsx:43`, `tenancy/onboarding-tag.tsx:15`, `organization/org-person-node.tsx:62` | 10 → 7.4 |
| 26 px (13) | 2.8 px | `app-sidebar.tsx:82`, `campaigns/guide-sizes.tsx:59`, `tenancy/work-center-areas.tsx:4`, `attendance/kiosk-status.tsx:12` | 10 → 7.2 (12 → 9.2 en kiosk) |
| 32 px (16) | 3.4 px | `campaigns/chosen-people-field.tsx:31`, `attendance/week-heading.tsx:30` | 10 → **6.6** (el peor), 12 → 8.6 |
| 36 px (18) | 3.9 px | `humetria/risk-level.tsx:52`, `campaigns/survey/intro-chip.tsx:13`, `engagement/survey/intro-chip.tsx:13`, `landing/header-nav.tsx:26` | 14 → 10.1, 12 → 8.1, 16 → 12.1 |
| 44 px (22) | 4.7 px | `assistant/humi-suggestions.tsx:16`, `blog/article-header.tsx:40`, `landing/roadmap-filters.tsx:42`, `landing/tool-page-pick.tsx:58`, `blog/blog-pagination.tsx:14`, `landing/landing-header.tsx:90`, `landing/privacy-notice-header.tsx:45` | 12 → **7.3**, 14 → 9.3, 16 → 11.3, 20 → 15.3 |
| Sin clasificar | — | Alto libre o no calculado: `landing/inspection-line.tsx:44`, `landing/results-visual.tsx:26`, `landing/legal-calendar.tsx:78`, `landing/tool-page-hero.tsx:42`, `landing/pricing-table-head.tsx:32`, `landing/roadmap-card.tsx:53`, `landing/tool-page-step-stage.tsx:79`, `blog/diagrams/nom035-guias-por-centro.tsx:38`, `blog/blog-card.tsx:46`, `seating/measure-column.tsx:37`, `seating/portal-frame.tsx:40`, `organization/org-person-lines.tsx:33`, `assistant/humi-thread.tsx:84`, `worker-access/portal-tab-content.tsx:24`, `leave/portal-statements.tsx:26` | Misma falta; hay que fijar el alto primero |

La lista sale de buscar `rounded-full` y `px-*` en la misma línea: una píldora con sus clases en varias líneas no
aparece, así que puede haber más. Varias no fijan el alto (`py-0.5`, `min-h-*`): el radio real depende del texto y la
`calc` necesita un alto fijo. Las que llevan `gap-*` tienen un ícono o punto al inicio y solo corrigen el lado del texto:
`work-center-areas.tsx:4`, `guide-sizes.tsx:59`, `org-chart-header.tsx:31`, `org-person-node.tsx:62`, los dos
`intro-chip.tsx:13`, `report-part.tsx:45`, `roadmap-filters.tsx:42`, `results-visual.tsx:26`, `portal-frame.tsx:40` y
`humi-thread.tsx:84`. Las
barras de pestañas del celular (`mobile-tab-control.tsx:28`, `worker-access/portal-tab-bar.tsx:26`, 56 px) centran su
contenido y no lo necesitan.

**Corrección propuesta (una sola vez, en `resources/css/app.css`):**

```css
/* La píldora: alto fijo, radio real y la franja que la curva esconde sumada al lado del texto. */
@utility pill {
    --pill-r: calc(var(--pill-h, 26px) / 2);
    height: var(--pill-h, 26px);
    border-radius: var(--pill-r);
    padding-inline: calc(var(--pill-pad, 0.625rem) + (1 - pi / 4) * var(--pill-r));
}
```

Uso: `pill [--pill-h:32px]`. `Badge` y `TopicChips` pasarían a usarla. Con ícono o punto en un extremo, ese lado
vuelve a `ps-[var(--pill-pad)]`. Hay que confirmar en el build que `pi` dentro de `calc()` sobrevive al minificador.

### 2.2 Radios anidados

Regla: radio interior = radio exterior − borde − relleno ([Cloud Four](https://cloudfour.com/thinks/the-math-behind-nesting-rounded-corners/):
`outerRadius − gap = innerRadius`; [Vercel](https://vercel.com/design/guidelines): el radio del hijo ≤ el del padre y
las curvas concéntricas; [Jakub Krehel](https://jakub.kr/writing/details-that-make-interfaces-feel-better)). Cuando el
relleno es mayor que el radio exterior, el interior queda libre.

| Pieza | Exterior − borde − relleno | Interior hoy | Estado | Corrección | Prioridad |
|---|---|---|---|---|---|
| `humetria/count-tabs.tsx:45,54` | 10 − 1 − 3 = **6** | 10 (`rounded-lg`) | **No cumple** (4 px de más: el hueco de la esquina se ve más grueso que el de los lados) | Pestaña `rounded-sm` (6). `componentes/Tabs.md` fija 38 px y 3 px de relleno, así que el arreglo directo es el radio. Alternativa de criterio: relleno de 2 px y pestaña `rounded-md`, que deja el control en 44 px como `SearchField` | Alta |
| `ui/select.tsx:66,118` | 10 − 1 − 4 = **5** | 8 (`rounded-md`) | **No cumple** (3 px) | Opción `rounded-sm` (6) | Media |
| `ui/dropdown-menu.tsx:43,75` | 10 − 1 − 4 = 5 | 6 (`rounded-sm`) | Cumple (1 px) | — | — |
| `ui/dropdown-menu.tsx:231` (submenú) | 8 − 1 − 4 = 3 | 6 | Parcial: el submenú es `rounded-md` y el menú `rounded-lg` | Submenú `rounded-lg`, igual que el menú | Baja |
| `theme-switch.tsx:35,39` | 10 − 1 − 2 = 7 | 8 | Cumple (1 px) | — | — |
| `humetria/combobox.tsx:62,88,99` | 14 − 1 − 4 = 9 | 8 | Cumple | — | — |
| `humetria/number-stepper.tsx:46,54` | 10 − 1 − 1 = 8 | 10 | Parcial (2 px, solo se ve en hover) | Botones `rounded-md` | Baja |
| `ui/dialog.tsx:58,64` (botón cerrar) | 14 − 1 − 8 = 5 | 8 | Parcial (solo en hover) | `rounded-sm` | Baja |
| `ui/card.tsx:10`, `ui/popover.tsx:31` | relleno ≥ radio | libre | Cumple | — | — |
| `ui/dialog.tsx:88`, `humetria/bulk-bar.tsx:36` | 14 − 1 = 13 | 14 | Cumple (recortado por el padre) | — | — |
| `humetria/route-humi-card.tsx:25` | — | `rounded-2xl` (16) | **No cumple la regla propia** («máximo 14 px») | `rounded-xl` | Baja |

### 2.3 Íconos

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Trazo del ícono acorde al peso del texto y constante | [Vercel](https://vercel.com/design/guidelines): igualar peso, tamaño y color de ícono y texto; [Lucide](https://lucide.dev/guide/react/basics/stroke-width): el trazo por defecto es 2 px y escala con el tamaño | Un solo grosor en pantalla | **No cumple (doc ↔ código).** Lucide dibuja 2 px sobre 24, así que el trazo rinde `tamaño/12`: 1.0 px a `size-3`, 1.33 a `size-4` (el tamaño más usado), 1.67 a `size-5`, 2.0 a `size-6`, 2.67 a `size-8` y 3.33 a `size-10` (confirmado en `attendance/week-gate.tsx:14`, `seating/portal-done.tsx:26`, `worker-access/state-message.tsx:45`). `design-system.md` («Iconografía») y `componentes/Icon.md` dicen 1.75 px; solo un ícono pasa `strokeWidth={1.75}` | En `app.css`: `.lucide * { vector-effect: non-scaling-stroke }` y `.lucide[stroke-width="2"] { stroke-width: 1.75px }`. Rinde 1.75 px a cualquier tamaño y respeta los ocho `strokeWidth` explícitos, que pasan a ser píxeles reales y hay que revisar (p. ej. `ui/checkbox.tsx:24`, 2.5). Verificar en pantalla, sobre todo a 12 y 14 px | Alta |
| Tamaño del ícono en botones | `design-system.md` y `componentes/Icon.md`: «20 px en botones y navegación» | — | **Contradicción doc ↔ código:** `ui/button.tsx:8` pone `size-4` (16 px) por defecto | Decidir: 16 px (y corregir el doc) o 20 px (`size-5`) | Media (criterio) |
| Chevron final alineado con el texto | [Jakub Krehel](https://jakub.kr/components/optical-alignment): corregir el ícono con margen cuando su caja engaña | El dibujo, no la caja, a la misma distancia que el texto | **No cumple.** El chevron de Lucide ocupa de 6 a 18 de 24: a 16 px deja 4 px vacíos por lado. En `ui/select.tsx:39,46` y `humetria/combobox.tsx:27,57` el dibujo queda a ≈ 19.3 px del borde y el texto a 16 | `-me-1` en el chevron (queda a ≈ 15.3 px). Igual en el «Más» de `humetria/count-tabs.tsx:77` | Media |
| Triángulo de reproducir centrado por su centroide | Marvel y Bumble Tech (solo vistos en resultados de búsqueda, ver §14) | El centroide, no la caja, al centro | El centroide de `Play` de Lucide cae 0.9 px a la izquierda a 16 px. **Cumple** en `landing/loop-video-controls.tsx:65` (`translate-x-px`); **falta** en `landing/film-controls.tsx:37` | `translate-x-px` | Baja |
| Ícono alineado con la primera línea de texto | [Vercel](https://vercel.com/design/guidelines): alinear a retícula, línea base o centro óptico | Centro del ícono = centro de la línea | **Cumple** en `ui/alert.tsx:7` (16 px con `translate-y-0.5` en línea de 20: centro a 10) | — | — |
| Círculo y cuadrado del mismo tamaño no pesan igual | Streamline, «Grids and keyshapes» (solo en resultados de búsqueda) | El círculo, un poco mayor | `humetria/initials.tsx:22-25`: persona redonda y empresa cuadrada, ambas `size-8`. No sé cuánto se nota sin verlo | Si se nota, persona `size-[34px]` | Baja |

### 2.4 Texto dentro de los controles

Métricas de Figtree (iguales en 400, 500 y 600): 1000 unidades por em, ascendente 950, descendente −250, altura de
mayúsculas 700, altura de x 500. El centro de la caja de contenido queda a (950 − 250)/2 = 350 sobre la línea base y el
centro de una mayúscula a 700/2 = 350: **coinciden**.

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Texto centrado en vertical por su altura de mayúsculas | [Chrome, `text-box`](https://developer.chrome.com/blog/css-text-box-trim); [MDN](https://developer.mozilla.org/en-US/docs/Web/CSS/text-box-trim) | Mismo aire arriba y abajo de la mayúscula | **Cumple sin tocar nada:** con Figtree las mayúsculas y las cifras quedan centradas exactas. El centro de las minúsculas sin ascendente cae 0.1 em más abajo (1.3 px a 13 px, 1.6 px a 16 px), como en cualquier fuente | Ninguna | — |
| El relleno de una caja se mide contra la letra, no contra la línea | Mismas | `text-box: trim-both cap alphabetic` y relleno parejo | **Parcial.** Sobre la mayúscula sobran `(línea − 1.2·tamaño)/2 + 0.25·tamaño`: 6.4 px en cuerpo 16/24, 7 px en título 20/28, 8.5 px en 30/38. Una tarjeta de 24 px tiene 31 px ópticos arriba del título y 24 a la izquierda | Mejora progresiva en títulos de tarjeta y `PageHeader`. MDN lo marca como disponible en todos los navegadores desde agosto de 2026: es reciente, decidir si ya se adopta | Baja (criterio) |
| Mayúsculas con más espacio entre letras | [Butterick](https://practicaltypography.com/letterspacing.html): de 5 a 12 % (0.05 a 0.12 em) | — | **No cumple.** `DESIGN.md` fija caption en +0.02 em; `ui/sidebar.tsx:402` usa 0.02 em y 51 archivos usan `tracking-wide` (0.025 em); solo `disclosure/poster-sheet.tsx:43` llega a 0.06 em | Token `--tracking-caps: 0.06em` y una utilidad `caps` (13/18, 500, mayúsculas, ese tracking) | Media (criterio) |
| Encabezado de tabla | `DESIGN.md`: caption en mayúsculas | — | **Contradicción doc ↔ código:** `ui/table.tsx:72` no pone mayúsculas ni tracking; `organization/org-quality-table.tsx:36-45` las agrega a mano | Decidir una y ponerla en `TableHead` | Media (criterio) |
| Cifras tabulares | [Vercel](https://vercel.com/design/guidelines), [Rauno](https://interfaces.rauno.me/) | `tabular-nums` donde se comparan o cambian | **Cumple** (292 usos; regla «The Tabular Rule») | — | — |
| El peso no cambia al elegir si el ancho es intrínseco | [Rauno](https://interfaces.rauno.me/): el peso no cambia en hover ni en seleccionado, para que nada se mueva | — | **No cumple** en `humetria/pill-choice.tsx:29` (`has-checked:font-medium` en un chip de ancho libre: al elegir se ensancha y empuja a los vecinos). En filas de ancho completo (`choice-field`, `option-rows`, sidebar) no mueve nada. `DESIGN.md` pide peso 500 en lo elegido | Reservar el ancho: el texto en una rejilla con un duplicado invisible en 500 (`after:content-[attr(data-label)] after:invisible after:font-medium after:h-0`). Revisar igual `organization/employee-gender-field.tsx:35`, `telework/accident-action-chips.tsx:26`, `tenancy/level-control.tsx:42`, `engagement/survey/recommend-question.tsx:46` | Media |
| Suavizado y cortes de línea | [Jakub Krehel](https://jakub.kr/writing/details-that-make-interfaces-feel-better) | `antialiased` en `body`; `balance` en títulos, `pretty` en párrafos | **Cumple** (`views/app.blade.php:81`; 51 y 93 usos) | — | — |

### 2.5 Bordes, sombras y foco

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Sombras en capas y teñidas | [Vercel](https://vercel.com/design/guidelines): al menos dos capas; teñir hacia el tono del fondo | — | **Cumple** (`app.css:78-83`, dos capas con `color-mix` del texto; en oscuro, filo superior) | — | — |
| Solo las sombras del sistema | `DESIGN.md` §4 | `shadow-raised` y `shadow-float` | **No cumple** en `ui/sheet.tsx:59` (`shadow-lg`; `FormSheet` la cambia solo desde `sm`) y `humetria/new-version-banner.tsx:13`, `campaigns/campaign-card.tsx:28` (`shadow-xs`), `attendance/qr-viewfinder.tsx:38`, `attendance/qr-status-line.tsx:26`, `two-factor/grid-scan-icon.tsx:5`, `hooks/use-zone-picker-map.ts:80,85` | `shadow-float` en lo que flota; quitar el resto | Media |
| Contorno translúcido en imágenes | [Jakub Krehel](https://jakub.kr/writing/details-that-make-interfaces-feel-better): `outline: 1px solid rgb(0 0 0 / 10%)`, `outline-offset: -1px` | — | No lo revisé imagen por imagen (`company-logo-image.tsx:20,32` y las capturas de la landing). Un logo blanco sobre `card` se pierde sin él | Utilidad `image-edge` para logos y capturas | Baja |
| Anillo de foco concéntrico | [Vercel](https://vercel.com/design/guidelines): `:focus-visible`, visible y sin tapar. [Rauno](https://interfaces.rauno.me/) pide `box-shadow` porque `outline` no seguía el radio, y él mismo anota que Safari 16.4 ya lo sigue | `outline` de 2 px con separación de 2 px | **Cumple** en la base (`button`, `input`, `select`, `checkbox`, `badge`, `toggle`). **Inconsistente** en: `ui/sheet.tsx:73` (`focus:ring-2` sobre `:focus`, aparece con el clic), `ui/input-otp.tsx:48` (`ring-1`), `ui/sidebar.tsx:423,558` (`ring-2`; piezas sin uso), `humetria/bar-meter.tsx:40`, `humetria/column-chart.tsx:52`, `humetria/waterfall-chart.tsx:49`, `engagement/pulse/signed-columns.tsx:40`, `telework/question-group.tsx:34` | El mismo `focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring` en todos | Media |
| Hover solo donde hay puntero | [Rauno](https://interfaces.rauno.me/); [Tailwind v4](https://tailwindcss.com/docs/upgrade-guide) | `@media (hover: hover)` | **Cumple:** Tailwind v4 ya envuelve `hover:` y `app.css` no lo sobrescribe | — | — |

## 3. Jerarquía visual y tipografía

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Una escala cerrada | [Primer](https://primer.style/product/getting-started/foundations/typography/): usar los tokens, no valores sueltos | Solo los pasos declarados | **No cumple.** Declarados (`tokens-shadcn.md`, «Escala tipográfica»): 13, 14, 15, 16, 18, 20, 24, 30, 32 (KPI), 36. En el código además: **17 px** (57 usos; lo usa la propia `humetria/page-header.tsx:37` y `status-message.tsx:49`), **26 px** (35; títulos del portal, p. ej. `pages/leave/portal.tsx:70`), **22 px** (15; `humetria/document-preview.tsx:25`), **12 px** `text-xs` (41), 28, 40, 34, 44, 19 | Decidir por cada uno: entra a la escala con nombre o se pliega al vecino (17 → 16 o 18; 26 → 24; 22 → 20 o 24; 12 → 13) | Alta (criterio) |
| El título del portal | `propuestas-y-contradicciones.md`: «Títulos de 24 px en 600» | — | **Contradicción doc ↔ código:** seis páginas del portal usan 26/34 | La misma decisión | Media (criterio) |
| Razón entre pasos | `DESIGN.md` §3: «razón ≥ 1.25 entre pasos» | — | **La frase no describe la escala:** 13 → 14 → 15 → 16 son pasos de 1.07. Arriba sí: 16 → 20 → 24 → 30 → 36 (1.2 a 1.25) | Corregir la frase: la razón aplica de cuerpo hacia arriba | Baja |
| Solo los pesos cargados | `DESIGN.md`: «nada de 700+»; `vite.config.ts:45` carga 400, 500 y 600 | — | **No cumple:** `font-bold` en `humetria/new-version-banner.tsx:27`, `two-factor/recovery-codes-list.tsx:48`, `compensation/report-scenario-table.tsx:54`. Sin el archivo de 700 el navegador engorda el 600 por su cuenta | `font-semibold`; prohibir `font-bold` en un test | Alta |
| Medida de línea | [Butterick](https://practicaltypography.com/line-length.html): de 45 a 90 caracteres; [Primer](https://primer.style/product/getting-started/foundations/typography/): unos 80 o menos | Tope al texto corrido | **Cumple por regla** (`DESIGN.md`: ≈ 620 px; `humetria/page-header.tsx:37` `max-w-[620px]`). No conté caracteres reales: depende del ancho medio de Figtree, que no medí | Verificar una vez en pantalla y anotar el número | Baja |
| Interlineado | [WCAG 1.4.12](https://www.w3.org/TR/WCAG22/): el contenido debe soportar 1.5 | Cuerpo ≈ 1.5; títulos más cerrados | **Cumple:** 24/16 = 1.5; 20/14 = 1.43; 18/13 = 1.38; títulos de 1.22 a 1.4 | — | — |
| Tamaños que respetan la preferencia del usuario | [Primer](https://primer.style/product/getting-started/foundations/typography/): `rem` | — | **Parcial:** `app.css:250` fija `body` en `16px` y las piezas base escriben `text-[13px]` (`badge`, `table`, `tooltip`, `sidebar`, `calendar`); `DesignTokensOnlyTest` las exime a propósito. El zoom del navegador sí funciona; la letra por defecto del usuario no | `body` en `1rem`; decidir si `ui/` pasa a `text-caption` | Baja (criterio) |
| Contraste por tamaño | [WCAG 1.4.3](https://www.w3.org/TR/WCAG22/): 4.5:1; 3:1 en texto grande | — | **Cumple según `tokens-shadcn.md`** (49 colores medidos en los dos modos). No los volví a medir | — | — |

## 4. Espaciado y ritmo

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Escala de 4/8 | [Carbon](https://carbondesignsystem.com/elements/spacing/overview/): 2, 4, 8, 12, 16, 24, 32, 40, 48…; [Atlassian](https://atlassian.design/foundations/spacing): base de 8 px | Solo múltiplos de la base | **Parcial.** `design-system.md` declara la escala de 4 px y «no se inventa un `gap-9` para una sola página». Tailwind da la retícula, pero hay unos 180 valores sueltos. Legítimos: 15, 11 y 9 px, que compensan el borde de 2 px de lo elegido. **Fuera de retícula:** 18 px (≈ 50 usos: `gap-[18px]` 16, `px-[18px]` 15, `pt-[18px]` 13, `py-[18px]` 12) y 22 px (≈ 35: `p-[22px]` 14, `px-[22px]` 10) | Decidir: se pliegan a 16/20 y 20/24, o entran a la escala con nombre | Media (criterio) |
| Relleno de tarjeta | `DESIGN.md`: 24 px | — | **No cumple la regla propia:** `humetria/route-inspection-card.tsx:26` y `humetria/route-humi-card.tsx:25` usan `p-[22px]`; otros 12 archivos de módulos también | `p-6` | Media |
| Proximidad: lo relacionado, más cerca | [Atlassian](https://atlassian.design/foundations/spacing); [Laws of UX](https://lawsofux.com/law-of-proximity/) | El espacio dentro de un grupo, menor que entre grupos | **Cumple en la base:** label a campo 8 px (`form-field.tsx:41`), campos entre sí 24 px (`humetria/form-sheet.tsx:87`), bloques 32, grupos 48 | — | — |
| Densidad declarada | [Atlassian](https://atlassian.design/foundations/spacing): 0–8 dentro de piezas, 12–24 entre elementos, 32–80 en la página | — | **Cumple** (`DESIGN.md` §1 y «Composición y espacio») | — | — |
| Sin zonas muertas entre filas | [Rauno](https://interfaces.rauno.me/): sin huecos entre elementos de una lista; más relleno | — | **Cumple** donde lo revisé (`ui/sidebar.tsx:684`, `humetria/count-tabs.tsx:54`: seudoelementos que cubren el hueco) | — | — |

## 5. Color y estados

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Los estados suben el contraste | [Vercel](https://vercel.com/design/guidelines) | hover, active y focus más marcados que el reposo | **Cumple** en botones (`brightness-[1.07]`, `scale-[0.97]`), campos (`hover:border-foreground/60`) y filas | — | — |
| El hover del botón | `DESIGN.md`: aclara 7 % | — | **Contradicción doc ↔ doc:** `componentes/Button.md` dice «oscurece el fondo un 12 %»; el código aclara (`ui/button.tsx:13`, `brightness-[1.07]`) | Corregir `Button.md` | Baja |
| Presionar responde en todo lo que se presiona | `design-system.md`, «Movimiento» | — | **Parcial:** solo `Button` y el menú del sidebar tienen `active:`. Pestañas (`count-tabs.tsx:54`), opciones de `Select`, `Toggle` y filas elegibles no | `active:bg-accent` en lo que no es `Button` | Baja |
| Un solo «deshabilitado» | [NN/g, heurística 4](https://www.nngroup.com/articles/ten-usability-heuristics/) | Un token | **No cumple:** opacidad 30 (`ui/calendar.tsx:27-28`), 40 (`ui/picker.tsx:294`), 50 (`button`, `select`, `checkbox`, `toggle`, `label`), 60 (`input.tsx:11`, `textarea.tsx:10`) | Un valor (50) y `bg-muted` en campos | Media |
| Cargar no mueve el botón | [web.dev](https://web.dev/articles/sign-in-form-best-practices): deshabilitar tras el toque; [NN/g, tiempos de respuesta](https://www.nngroup.com/articles/response-times-3-important-limits/): indicador pasado 1 s | El botón conserva su ancho | **No cumple.** El patrón de 101 de los 144 archivos que usan `Spinner` es `{processing && <Spinner />}` antes del texto (`humetria/form-dialog.tsx:80`, `humetria/confirm-dialog.tsx:88`): suma 16 + 8 px y además dispara `has-[>svg:first-child]:ps-3` (−4 px). El botón crece ≈ 20 px y sus vecinos se mueven. `aria-busy` solo en 3 archivos | Prop `loading` en `Button`: gira encima del texto invisible, pone `aria-busy` y `disabled`. Migrar por módulo | Alta |
| Error en el campo | [NN/g, mensajes de error](https://www.nngroup.com/articles/error-message-guidelines/): junto al campo, con más de una señal | — | **Cumple:** borde de 2 px + mensaje con `role="alert"` + `aria-describedby` (`form-field.tsx:36-52`, `humetria/input-error.tsx:12`) | — | — |
| Nunca solo color | [WCAG](https://www.w3.org/TR/WCAG22/); regla propia | — | **Cumple** (punto + texto en `Badge`; medidor + texto en `RiskLevel`) | — | — |
| Resalte de teclado en menús | [WCAG 2.4.7](https://www.w3.org/TR/WCAG22/) (AA): visible. 2.4.13 (AAA): 3:1 | — | **Cumple AA, no AAA:** la opción activa de `Select` y `DropdownMenu` se marca solo con `bg-accent` (#E5F1EE sobre blanco ≈ 1.15:1, calculado a mano) | Ninguna obligatoria | Baja (criterio) |

## 6. Formularios

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Label visible arriba | [web.dev](https://web.dev/articles/sign-in-form-best-practices); [NN/g, placeholders](https://www.nngroup.com/articles/form-design-placeholders/) | — | **Cumple** (`form-field.tsx:42`) | — | — |
| La ayuda vive fuera del campo y no desaparece | [NN/g, placeholders](https://www.nngroup.com/articles/form-design-placeholders/) | Pista persistente, enlazada | **No cumple.** `FormField` no tiene `hint` (`componentes/Field.md` tampoco lo pide: recibe `name`, `label`, `prefix`, `error`); hay 130 `placeholder=` en 111 archivos. «Opcional» va como placeholder en `organization/employee-pay-scale-fields.tsx:55,76`, `organization/union-employee-form-fields.tsx:43,50`, `organization/employee-grade-fields.tsx:23,36` | `FormField` con `hint` (bajo el label, en `aria-describedby`) y `optional` («(opcional)» en el label, como ya hace `attendance/punch-offline-form.tsx:51`) | Alta |
| Propósito del campo | [WCAG 1.3.5](https://www.w3.org/TR/WCAG22/); [web.dev](https://web.dev/articles/sign-in-form-best-practices) | `autocomplete` correcto en los datos de quien llena | **Cumple:** `username`, `current-password`, `new-password`, `one-time-code`, `email`, `name` donde es la cuenta propia; `off` (46) donde RH captura datos de otra persona | — | — |
| Teclado correcto en el celular | [web.dev](https://web.dev/articles/sign-in-form-best-practices): `type` e `inputmode` | — | **Cumple** (56 `inputMode`, 43 `type` específicos) | — | — |
| La tecla Intro dice qué hace | [MDN, `enterkeyhint`](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Global_attributes/enterkeyhint) | `search`, `next`, `send`, `done` | **No se usa** (0 usos) | `enterKeyHint="search"` en `humetria/search-field.tsx:23`; `send` en la caja de Humi | Baja |
| 16 px en campos | [Vercel](https://vercel.com/design/guidelines); [Rauno](https://interfaces.rauno.me/) | iOS no hace zoom | **Cumple** (`text-base` en `input`, `select`, `textarea`). Excepción: `ui/input-otp.tsx:47` (`text-sm`, 36 px) | `text-base` y `size-11` en las casillas del código | Media |
| Mostrar contraseña | [web.dev](https://web.dev/articles/sign-in-form-best-practices) | — | **Cumple** (`humetria/password-input.tsx`) | — | — |
| No perder lo escrito | [NN/g, mensajes de error](https://www.nngroup.com/articles/error-message-guidelines/): conservar lo capturado; [heurística 3 y 5](https://www.nngroup.com/articles/ten-usability-heuristics/) | Avisar antes de descartar | **No encontré** aviso al cerrar un `FormSheet` o `FormDialog` con cambios (`humetria/form-sheet.tsx:48` cierra directo); `isDirty` solo se usa en `leave/policy-form.tsx:34` | Decidir si un formulario con cambios confirma antes de cerrarse | Media (criterio) |
| El botón dice la acción | [web.dev](https://web.dev/articles/sign-in-form-best-practices): acción específica, no «Enviar» | Verbo + objeto | **Cumple** (regla en `DESIGN.md`; no encontré «Aceptar» ni «OK» como texto ni como cadena) | — | — |
| El error lleva ícono | `componentes/Field.md`: «en `destructive`, con ícono» | — | **Contradicción doc ↔ código:** `humetria/input-error.tsx:11-17` es solo texto | Agregar el ícono o corregir el doc | Baja (criterio) |

## 7. Feedback: carga, vacío y error

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Estado del sistema visible | [NN/g, heurística 1](https://www.nngroup.com/articles/ten-usability-heuristics/); [tiempos de respuesta](https://www.nngroup.com/articles/response-times-3-important-limits/): 0.1 s, 1 s, 10 s | Indicador pasado 1 s; avance y salida pasados 10 s | **Cumple:** barra de Inertia en `primary` (`app.tsx:110`), `Spinner` en botones, `aria-live` o `role="status"` en 93 archivos, avisos con `sonner` desde el flash del servidor | — | — |
| Esqueleto o indicador según la espera | [NN/g, esqueletos](https://www.nngroup.com/articles/skeleton-screens/): nada bajo 1 s; spinner o esqueleto de 2 a 10 s; barra de avance pasados 10 s | — | **Cumple por arquitectura:** las páginas llegan completas del servidor; `Skeleton` solo en 5 archivos. No revisé si importaciones y reportes largos (> 10 s) muestran avance | Revisar esos dos flujos | Baja |
| Vacío que explica y ofrece el paso | [NN/g, estados vacíos](https://www.nngroup.com/articles/empty-state-interface-design/): estado, para qué sirve, cómo llenarlo | — | **Cumple** (`humetria/empty-state.tsx:22-27`) | — | — |
| Error que dice qué pasó y qué hacer, sin culpar | [NN/g, mensajes de error](https://www.nngroup.com/articles/error-message-guidelines/) | — | **Cumple por regla** (`DESIGN.md`: «dice cómo corregir sin culpar»; `StatusMessage`, `AppErrorBoundary` con código de soporte). No leí los mensajes uno por uno | — | — |
| Deshacer | [NN/g, heurística 3](https://www.nngroup.com/articles/ten-usability-heuristics/) | Salida clara de un error | **Parcial:** lo destructivo va tras `ConfirmDialog`, pero no hay «Deshacer» en ningún aviso | Decidir si archivar o quitar ofrecen deshacer en el aviso | Baja (criterio) |
| Tooltips | [Rauno](https://interfaces.rauno.me/): sin tooltip en botones deshabilitados ni contenido interactivo dentro | — | `app.tsx:103` pone `delayDuration={0}`: aparecen al instante al pasar el cursor. No encontré una fuente verificada que fije el retardo | Decidir si llevan un retardo corto | Baja (criterio) |

## 8. Heurísticas de Nielsen y leyes de UX

Heurísticas: [NN/g](https://www.nngroup.com/articles/ten-usability-heuristics/). Leyes: [Laws of UX](https://lawsofux.com/).

| Heurística o ley | Estado | Evidencia y brecha |
|---|---|---|
| 1. Estado del sistema visible | Cumple | §7. Migas, `Badge` de estado en `PageHeader`, avance con cifra escrita |
| 2. El lenguaje del usuario | Cumple | Tuteo en el panel, «usted» en portal y encuesta, es-MX, sin jerga normativa (`PRODUCT.md`) |
| 3. Control y libertad | Parcial | Confirmación en lo destructivo y «Atrás» en el portal; falta deshacer y el aviso de cambios sin guardar (§6, §7) |
| 4. Consistencia y estándares | Parcial | Las piezas base son consistentes; las rompen las 46 píldoras a mano, las escalas reales (§3, §4), cuatro opacidades de deshabilitado y `Sheet` |
| 5. Prevenir errores | Cumple | `ConfirmDialog`, `PlanLimitNotice`, `ReadOnlyNotice`, selectores en vez de texto libre |
| 6. Reconocer antes que recordar | Parcial | Labels visibles y migas; la ayuda en placeholders obliga a recordar (§6) |
| 7. Flexibilidad y eficiencia | Cumple | ⌘K, ⌘B, acciones masivas (`BulkBar`), búsqueda en servidor |
| 8. Diseño mínimo | Cumple | Máximo 3 KPI y una acción primaria por vista |
| 9. Recuperarse de errores | Cumple | §5 y §7 |
| 10. Ayuda | Parcial | Humi y primeros pasos; falta la ayuda junto al campo (§6) |
| Fitts: lo grande y cercano se alcanza antes | Cumple | 44 px en todo; la acción primaria al final de la fila y fija abajo en el portal. Excepción: casillas del código de 36 px (`ui/input-otp.tsx:47`) |
| Hick: más opciones, más tiempo | Cumple | Máximo 4 pestañas, 3 KPI, grupos plegables en el sidebar |
| Jakob: como los demás sitios | Cumple | Patrones de shadcn, Linear y Stripe traducidos a las piezas propias |
| Doherty: responder en menos de 400 ms | Parcial | Presionar y menús en 100 a 200 ms; **`Sheet` abre en 500 ms** (§10) |
| Proximidad y región común | Cumple | §4; tarjetas con borde, nunca tarjeta dentro de tarjeta |

## 9. Accesibilidad: WCAG 2.2 AA

Criterios: [WCAG 2.2](https://www.w3.org/TR/WCAG22/). Nada de esto se probó con lector de pantalla ni con axe en esta
revisión (las pruebas de humo del navegador ya corren axe).

| Criterio | Regla | Estado | Evidencia y corrección | Prioridad |
|---|---|---|---|---|
| 1.4.3 Contraste | 4.5:1; 3:1 en texto grande | Cumple (documentado) | `tokens-shadcn.md` | — |
| 1.4.11 Contraste no textual | 3:1 en controles y estados | Cumple (documentado) | `input` #7E8C88 ≥ 3:1; foco 5.1:1. No medí la pista del interruptor apagado (`tenancy/switch-track.tsx`) | Baja |
| 1.4.10 Reflujo | Sin scroll en dos ejes a 320 px | **No verificado** | La lista de anchos del proyecto empieza en 375 px | Agregar 320 px a la revisión (criterio) |
| 1.4.4 y 1.4.12 Tamaño y espaciado del texto | 200 % y espaciado ampliado sin pérdida | Probable, no probado | Los altos fijos son de una línea con `whitespace-nowrap`; ver §3 sobre `px` | Baja |
| 2.4.7 Foco visible | — | Cumple | §2.5 | — |
| [2.4.11 Foco no tapado](https://www.w3.org/WAI/WCAG22/Understanding/focus-not-obscured-minimum.html) | El control enfocado no queda oculto del todo; técnica C43: `scroll-padding` | **Riesgo, no verificado** | Barras fijas: `app-sidebar-header.tsx:31` (64 px arriba), `humetria/pagination.tsx:54`, `humetria/bulk-bar.tsx:36`, `person-frame.tsx:82`, `humetria/section-tabs.tsx:25`. `app.css` no tiene `scroll-padding` (solo `scroll-margin-top` en el blog, `app.css:1242`) | `scroll-pt-16 scroll-pb-20` en el contenedor que desplaza; probar con Tab y Mayús+Tab. **Media** |
| [2.5.8 Tamaño del objetivo](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html) | 24 × 24 px o separación equivalente | Cumple | 44 px en controles; opciones de menú 32 px (`ui/dropdown-menu.tsx:75`); `Checkbox` de 20 px envuelto a 44 en `humetria/choose-box.tsx:15`. `ui/sidebar.tsx:423,558` baja a 20 px en escritorio, pero nadie usa esas piezas | — |
| 1.3.5, 3.3.1, 3.3.2, 3.3.3 | Propósito, error identificado, labels, sugerencia | Cumple | §6 | — |
| 2.3.3 Animación (AAA) | Se puede desactivar | Cumple | `app.css:388-400` quita escalas y desplazamientos | — |
| 4.1.3 Mensajes de estado | Anunciados sin mover el foco | Cumple | `role="alert"` en errores, `aria-live` en conteos | — |

## 10. Movimiento

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Duraciones | [NN/g](https://www.nngroup.com/articles/animation-duration/): ≈ 100 ms lo pequeño, 200–300 ms lo grande, 400 ms tope; 500 ms ya estorba | — | **Cumple por regla** (100–150, 150–200, 300 ms). **No cumple `ui/sheet.tsx:59`:** abre en 500 ms y cierra en 300. `humetria/form-sheet.tsx:70` corrige fondo y sombra desde `sm`, pero no la duración, y ni `app.css` ni `FormSheetArchitectureTest` la tocan: todo alta o edición entra en medio segundo | `data-[state=open]:duration-300 data-[state=closed]:duration-200` | Alta |
| Curvas | [NN/g](https://www.nngroup.com/articles/animation-duration/): `ease-out` al entrar; nunca lineal | — | **Cumple** salvo `ui/sheet.tsx:59` (`ease-in-out`; la regla propia pide `ease-drawer` para lo que se despliega) | `ease-drawer` | Alta (misma línea) |
| Salir más rápido que entrar | [NN/g](https://www.nngroup.com/articles/animation-duration/) | — | **Cumple** (diálogo 200/150, menús 200/100) | — | — |
| Solo las propiedades que cambian | Regla propia: no animar layout | — | **Parcial:** `transition-all` en `ui/input-otp.tsx:47`, `ui/sidebar.tsx:288`, `two-factor/two-factor-recovery-codes.tsx:106`; `transition` a secas en `ui/sheet.tsx:59` | Nombrar las propiedades | Baja |
| Movimiento reducido | [web.dev](https://web.dev/articles/prefers-reduced-motion): quitar lo no esencial | — | **Cumple** (`app.css:388-400` y otros bloques por animación; 52 `motion-reduce:`) | — | — |
| Animaciones que se pueden interrumpir | [Jakub Krehel](https://jakub.kr/writing/details-that-make-interfaces-feel-better): transiciones para lo interactivo | — | **Cumple** en lo revisado (`theme-switch.tsx:39`, `GlideChips`) | — | — |

## 11. Responsive

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Probar en anchos fijos | Regla propia: 375, 768, 1024, 1350 y 2000 px | — | **No lo verifiqué:** esta revisión no abrió el navegador | — | — |
| Puntos de corte con nombre | [Primer](https://primer.style/product/getting-started/foundations/typography/) y [Carbon](https://carbondesignsystem.com/elements/spacing/overview/): tokens, no valores sueltos | — | **Parcial:** además de `sm`/`md`/`lg`/`xl`/`2xl` hay cortes sueltos: `min-[1240px]` (48 usos, sin documentar), `min-[1100px]` (9), `min-[1600px]` (4; `design-system.md` lo nombra para «lista y su panel»), 1500, 1400, 520 | `--breakpoint-panel: 1240px` (y 1600 para «lista y su panel») en `@theme` | Media |
| El componente responde a su contenedor | — (sin fuente verificada) | — | Hay consultas de contenedor en 29 archivos | — | — |
| Reflujo a 320 px | [WCAG 1.4.10](https://www.w3.org/TR/WCAG22/) | — | No verificado (§9) | Agregar 320 px | Media (criterio) |
| Zonas seguras y 16 px en campos | [Vercel](https://vercel.com/design/guidelines) | — | **Cumple** (`person-frame.tsx:82`, reglas de la app instalable) | — | — |

## 12. Microcopy

| Práctica | Fuente | Regla | Estado en Humetría | Corrección | Prioridad |
|---|---|---|---|---|---|
| Puntos suspensivos de un carácter | [Vercel](https://vercel.com/design/guidelines): «…», no tres puntos | — | **Cumple** (77 «…») salvo `passkeys/passkey-register.tsx:103` («Registrando...») y `passkeys/passkey-item.tsx:77` («Eliminando...») | «…» | Baja |
| Botón con la acción | [web.dev](https://web.dev/articles/sign-in-form-best-practices) | Verbo + objeto | **Cumple** (sin «Aceptar» ni «OK») | — | — |
| Sin exclamaciones ni emoji | Regla propia | — | **Cumple** (0 «¡» en `resources/js`) | — | — |
| Error en lenguaje llano, con remedio | [NN/g](https://www.nngroup.com/articles/error-message-guidelines/) | — | Cumple por regla; no leí cada mensaje | — | — |
| «Opcional» como texto del label | [NN/g, placeholders](https://www.nngroup.com/articles/form-design-placeholders/) | — | No cumple (§6) | — | Alta |

## 13. Lo que debería entrar a `DESIGN.md` y los tests que lo harían cumplir

Reglas permanentes propuestas (la del ajuste óptico de la píldora ya está en `DESIGN.md`, «Badges»):

1. **Radio anidado:** interior = exterior − borde − relleno; si el relleno es mayor que el radio, el interior es libre.
2. **Píldora:** toda píldora con texto usa la utilidad `pill`; `rounded-full` con `px-*` a mano no se escribe.
3. **Ícono:** trazo de 1.75 px a cualquier tamaño; un ícono al final de un control lleva `-me-1`; el triángulo de
   reproducir, `translate-x-px`.
4. **Mayúsculas:** siempre con la utilidad `caps` (tracking del token); nunca `uppercase` suelto.
5. **Escalas cerradas:** tamaños de texto, pesos (400/500/600), espacios y puntos de corte solo de la lista.
6. **Estados:** un solo deshabilitado; cargar no cambia el ancho; el peso no cambia en una pieza de ancho libre.
7. **Foco:** siempre `focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring`; nunca `ring`.
8. **Movimiento:** ninguna duración mayor a 300 ms y ningún `transition-all` (la excepción del informe, con nombre).
9. **Formularios:** la ayuda y «(opcional)» van fuera del campo; el placeholder es solo un ejemplo.

Tests posibles, al estilo de `tests/Unit/ShadcnAdjustmentsTest.php` (leen las clases de los archivos):

| Test | Qué lee | Qué exige |
|---|---|---|
| Píldoras | `resources/js/**/*.tsx` | Ninguna cadena con `rounded-full` y `px-` a la vez fuera de la utilidad `pill` (lista de exenciones con razón: barras de pestañas) |
| Radio anidado | `count-tabs.tsx`, `select.tsx`, `dropdown-menu.tsx` | Pares fijos: pista `rounded-[10px] p-[3px]` con pestaña `rounded-sm`; contenido `rounded-lg p-1` con opción `rounded-sm` |
| Sombras | todo `resources/js` | Ningún `shadow-(xs\|sm\|md\|lg\|xl)`: solo `shadow-raised` y `shadow-float` (hoy solo se revisa `shadow-sm` en 8 piezas) |
| Foco | todo `resources/js` | Ningún `focus:ring`, `focus-visible:ring` ni `ring-offset` |
| Pesos | todo `resources/js` | Ningún `font-bold`, `font-extrabold` ni `font-black` |
| Escala de texto | todo `resources/js` salvo landing y blog | `text-[Npx]` solo con N de la lista; ampliar el de `DesignTokensOnlyTest` que ya cubre caption y meta |
| Espacio | igual | `(p\|m\|gap)-[Npx]` solo con N de una lista corta (15, 11 y 9 por el borde de 2 px) |
| Movimiento | `components/ui`, `components/humetria` | Ningún `duration-500` o mayor, ni `transition-all` |
| Deshabilitado | `components/ui` | Un solo `disabled:opacity-*` |
| Mayúsculas | todo `resources/js` | `uppercase` solo junto a la utilidad `caps` |
| `Sheet` | `ui/sheet.tsx` | `shadow-float`, `ease-drawer`, sin `shadow-lg`, sin `focus:ring-2` (como ya se hace con `dialog`) |
| Trazo | `resources/css/app.css` | Contiene la regla de `.lucide` con `non-scaling-stroke` |

Riesgo a revisar antes de tocar código: `ShadcnAdjustmentsTest` fija clases exactas de `badge`, `button`, `select` y
`dialog`; cualquier corrección de este documento que toque esas cadenas necesita su test primero (TDD).

## 14. Fuentes

**Abiertas y leídas en esta revisión**

- Jakub Krehel, «Details that make interfaces feel better»: https://jakub.kr/writing/details-that-make-interfaces-feel-better
- Jakub Krehel, «Optical alignment»: https://jakub.kr/components/optical-alignment
- Vercel, Web Interface Guidelines: https://vercel.com/design/guidelines
- Rauno Freiberg, Web Interface Guidelines: https://interfaces.rauno.me/
- Cloud Four, «The math behind nesting rounded corners»: https://cloudfour.com/thinks/the-math-behind-nesting-rounded-corners/
- Chrome for Developers, `text-box-trim`: https://developer.chrome.com/blog/css-text-box-trim
- MDN, `text-box-trim`: https://developer.mozilla.org/en-US/docs/Web/CSS/text-box-trim
- MDN, `enterkeyhint`: https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Global_attributes/enterkeyhint
- Lucide, grosor del trazo: https://lucide.dev/guide/react/basics/stroke-width
- Tailwind CSS v4, guía de actualización: https://tailwindcss.com/docs/upgrade-guide
- Butterick, «Letterspacing»: https://practicaltypography.com/letterspacing.html
- Butterick, «Line length»: https://practicaltypography.com/line-length.html
- GitHub Primer, tipografía (la página llegó incompleta): https://primer.style/product/getting-started/foundations/typography/
- IBM Carbon, espaciado: https://carbondesignsystem.com/elements/spacing/overview/
- Atlassian, espaciado: https://atlassian.design/foundations/spacing
- W3C, WCAG 2.2 (leída hasta el criterio 2.4.13): https://www.w3.org/TR/WCAG22/
- W3C, 2.5.8 Target Size: https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html
- W3C, 2.4.11 Focus Not Obscured: https://www.w3.org/WAI/WCAG22/Understanding/focus-not-obscured-minimum.html
- NN/g, 10 heurísticas: https://www.nngroup.com/articles/ten-usability-heuristics/
- NN/g, tiempos de respuesta: https://www.nngroup.com/articles/response-times-3-important-limits/
- NN/g, mensajes de error: https://www.nngroup.com/articles/error-message-guidelines/
- NN/g, estados vacíos: https://www.nngroup.com/articles/empty-state-interface-design/
- NN/g, esqueletos: https://www.nngroup.com/articles/skeleton-screens/
- NN/g, duración de animaciones: https://www.nngroup.com/articles/animation-duration/
- NN/g, placeholders: https://www.nngroup.com/articles/form-design-placeholders/
- Laws of UX: https://lawsofux.com/
- web.dev, formularios de inicio de sesión: https://web.dev/articles/sign-in-form-best-practices
- web.dev, `prefers-reduced-motion`: https://web.dev/articles/prefers-reduced-motion

**No verificadas (no abrieron, o solo las vi en resultados de búsqueda). Ninguna regla depende solo de ellas.**

- Material Design 3, botones y movimiento (`m3.material.io`): la página llegó vacía. No cito sus medidas.
- Apple HIG, Layout, y la documentación de `concentric(minimum:)`: llegaron vacías. Solo vi en un resumen de búsqueda
  que el radio concéntrico es el del contenedor menos la distancia entre esquinas.
- Slava Shestopalov, «Optical effects in user interfaces» (Medium): 403.
- Shopify Polaris (íconos y lenguaje de acción): la dirección redirige a otra documentación.
- Marvel, «Optical adjustment», y Bumble Tech, «Optical alignment for frontend developers» (triángulo de reproducir);
  Streamline, «Grids and keyshapes» (círculo contra cuadrado): solo en resultados de búsqueda.
- Linear, Stripe, Vercel Geist y Radix: no los consulté.
- La fórmula `(1 − π/4)·r`: no la encontré publicada; es del video y se deriva en §2.1.
- WCAG 2.5.7, 3.3.7, 3.3.8 y 4.1.3: no alcancé a leer su texto normativo; los criterios 3.3.x y 4.1.3 de §9 se evaluaron
  por su nombre y sus páginas «Understanding» no se abrieron.
