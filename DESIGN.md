---
name: Humetría
description: Herramientas de RH claras, cercanas y rigurosas, con un solo acento jade.
colors:
    primary: '#0B7A6F'
    primary-dark: '#3CCFBD'
    on-primary: '#FFFFFF'
    on-primary-dark: '#0F1716'
    background: '#FBFDFC'
    foreground: '#14211F'
    card: '#FFFFFF'
    popover: '#FFFFFF'
    secondary: '#EDF3F1'
    muted: '#F1F5F4'
    muted-foreground: '#56635F'
    accent: '#E5F1EE'
    border: '#DCE5E2'
    input: '#7E8C88'
    destructive: '#B0463C'
    warning-bg: '#F6EEDC'
    warning-fg: '#7A5714'
    risk-nulo: '#5A9C91'
    risk-bajo: '#2B7F74'
    risk-medio: '#A47F2C'
    risk-alto: '#BC6A48'
    risk-muy-alto: '#9A3B26'
    chart-sand: '#A08A70'
    chart-earth: '#5C5248'
    background-dark: '#0F1716'
    foreground-dark: '#F1FAF8'
    card-dark: '#141E1C'
    popover-dark: '#18241F'
    muted-foreground-dark: '#9DAEAA'
    accent-dark: '#213330'
    border-dark: '#26332F'
    destructive-dark: '#EC8F84'
typography:
    display:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '36px'
        fontWeight: 600
        lineHeight: '44px'
        letterSpacing: '-0.01em'
    headline:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '30px'
        fontWeight: 600
        lineHeight: '38px'
        letterSpacing: '-0.01em'
    section:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '24px'
        fontWeight: 600
        lineHeight: '32px'
    title:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '20px'
        fontWeight: 600
        lineHeight: '28px'
    body:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '16px'
        fontWeight: 400
        lineHeight: '24px'
    button:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '16px'
        fontWeight: 500
        lineHeight: '24px'
    question:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '20px'
        fontWeight: 500
        lineHeight: '30px'
    label:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '14px'
        fontWeight: 500
        lineHeight: '20px'
    small:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '14px'
        fontWeight: 400
        lineHeight: '20px'
    caption:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '13px'
        fontWeight: 500
        lineHeight: '18px'
        letterSpacing: '0.02em'
    kpi:
        fontFamily: 'Figtree, ui-sans-serif, system-ui, sans-serif'
        fontSize: '32px'
        fontWeight: 600
        lineHeight: '40px'
        fontFeature: 'tnum'
rounded:
    sm: '6px'
    md: '8px'
    lg: '10px'
    xl: '14px'
    full: '9999px'
spacing:
    xs: '4px'
    sm: '8px'
    md: '16px'
    lg: '24px'
    xl: '32px'
    section: '48px'
components:
    button-primary:
        backgroundColor: '{colors.primary}'
        textColor: '{colors.on-primary}'
        typography: '{typography.button}'
        rounded: '{rounded.md}'
        height: '44px'
        padding: '0 16px'
    button-outline:
        backgroundColor: '{colors.card}'
        textColor: '{colors.foreground}'
        typography: '{typography.button}'
        rounded: '{rounded.md}'
        height: '44px'
        padding: '0 16px'
    card:
        backgroundColor: '{colors.card}'
        textColor: '{colors.foreground}'
        rounded: '{rounded.xl}'
        padding: '24px'
    dialog:
        backgroundColor: '{colors.popover}'
        textColor: '{colors.foreground}'
        rounded: '{rounded.xl}'
    input:
        backgroundColor: '{colors.card}'
        textColor: '{colors.foreground}'
        typography: '{typography.body}'
        rounded: '{rounded.md}'
        height: '44px'
        padding: '0 16px'
    badge:
        backgroundColor: '{colors.accent}'
        textColor: '{colors.primary}'
        rounded: '{rounded.full}'
        height: '26px'
        padding: '0 10px'
    badge-secondary:
        backgroundColor: '{colors.secondary}'
        textColor: '{colors.muted-foreground}'
        rounded: '{rounded.full}'
        height: '26px'
        padding: '0 10px'
    sidebar-item-active:
        backgroundColor: '{colors.card}'
        textColor: '{colors.foreground}'
        rounded: '{rounded.lg}'
        height: '44px'
---

# Design System: Humetría

## 1. Overview

**Creative North Star: "La mesa de trabajo clara"**

**La app es la fuente de verdad:** toda pantalla nueva parte de la más parecida de la app y se arma con sus piezas. Este
documento rige el panel de RH, el portal de la persona trabajadora (la app instalable) y la encuesta. Los marcos, la tabla
de piezas, las reglas completas de la app instalable, el movimiento y el sitio público están en
`docs/design-system/design-system.md`; quién usa Humetría y qué no debe parecer, en `PRODUCT.md`.

El panel es una mesa bien iluminada donde RH ve de un vistazo qué aplicaciones requieren atención y abre cada una para actuar. La personalidad sale de PRODUCT.md: _clara, cercana y rigurosa_. Clara en el siguiente paso que pide, cercana en el trato y el lenguaje de RH en México, rigurosa en lo que comunica sobre estado, privacidad y alcance. El sistema responde con superficies casi blancas, un solo acento jade, bordes en lugar de sombras y una jerarquía que sale del espacio, no del color.

La densidad es media: una pregunta por pantalla, una acción primaria por vista, listas con filtros junto a los datos y paso del resumen al detalle (modelo Linear y Stripe Dashboard). La encuesta y el portal de la persona trabajadora son otra cosa: una columna para una mano, letra de 18 a 20 px en la encuesta, áreas táctiles de 44 px o más, y nada avanza solo.

El sistema rechaza lo infantil, lo frío y el gris corporativo, lo cargado, el color sin jerarquía, la plantilla genérica de SaaS con IA y el portal de trámites.

**Key Characteristics:**

- Un solo acento (`primary`), neutros con tinte jade. Con white label, la empresa cambia su logo y su acento (`BrandPalette` lo ajusta a 4.5:1); tipografía y disposición nunca cambian.
- Tarjetas con borde y sin sombra; solo el panel de la página, las barras flotantes y lo que flota llevan sombra.
- Riesgo en tres señales: medidor de 5 segmentos, texto y color sobrio.
- Figtree 400/500/600, cuerpo de 16 px, sin cursivas ni pesos 700+.
- Una fila que se desplaza de lado (carriles de un tablero) desvanece solo el borde que tiene más (`scroll-fade-x`), para que se vea que sigue.
- Movimiento que explica (de dónde viene, a dónde fue, qué cambió, que tu acción se registró), máximo 300 ms, con duraciones con nombre (`duration-instant` 100, `fast` 150, `base` 200, `slow` 300), tres curvas con token y un solo resorte, `glide` (350 ms, sin rebote), para lo que viaja entre dos lugares. Los diálogos nacen de su botón; Guardar acusa con una palomita en su lugar, del tamaño de los íconos del botón (16 px; 20 en `lg`); las cifras cuentan (`CountingFigure`, 600 ms); en el portal la hoja inferior se jala para cerrar (`BottomSheet`). Con `prefers-reduced-motion` solo quedan desvanecidos.
- Claro y oscuro con la misma jerarquía.
- Espacio: la página llena hasta 1440 px centrada; formularios y lectura a 880 px a la izquierda; 32 px entre bloques, 48 px entre grupos; margen lateral de 16 px en el celular y 40 px desde `md`.

## 2. Colors

Una paleta jade sobria: neutros con un tinte casi imperceptible y un solo acento que se reserva para la acción, la selección y el foco. **Nunca escribas el hex en una pantalla: usa el token** (`bg-primary`, `text-muted-foreground`…); con white label, la empresa cambia `primary`.

### Primary

- **Jade de Humetría** (#0B7A6F claro / #3CCFBD oscuro): botón primario, opción elegida, avance, enlaces y anillo de foco. 5.1:1 sobre el fondo en claro, 9.4:1 en oscuro. Sobre él, texto `on-primary`: blanco en claro y #0F1716 en oscuro.

### Neutral

- **Aire jade** (#FBFDFC): fondo de página, casi blanco sin llegar al blanco clínico.
- **Hoja** (#FFFFFF): tarjetas, tablas y la hoja de la encuesta; se separa del fondo con borde. Es el único blanco puro del sistema, a propósito.
- **Tinta del logo** (#14211F): texto principal, 16:1 o más.
- **Tinta suave** (#56635F): texto secundario (fechas, ayudas, metadatos), ≥ 4.5:1 sobre todas las superficies.
- **Neblina** (#F1F5F4) y **Secundario** (#EDF3F1): encabezados de tabla, pistas de progreso y de pestañas, chips neutros. En el sidebar, `secondary` es el hover.
- **Acento tenue** (#E5F1EE): opción elegida, bloque de instrucción, hover de menús desplegables y de botones outline y ghost. No es un segundo acento.
- **Filo** (#DCE5E2): divisores y contorno de tarjetas, decorativo.
- **Contorno de control** (#7E8C88): borde de inputs, select y botón outline, ≥ 3:1.
- Oscuro: fondo #0F1716, tarjeta #141E1C, lo que flota (`popover`) #18241F, texto #F1FAF8, texto suave #9DAEAA, filo #26332F.

### Status

- **Terracota** (#B0463C claro / #EC8F84 oscuro): error y acciones destructivas.
- **Arena de aviso** (#F6EEDC fondo, #7A5714 texto): avisos.
- **Escala de riesgo**, desaturada y sin semáforo: Nulo #5A9C91, Bajo #2B7F74 (jades), Medio #A47F2C (arena), Alto #BC6A48 y Muy alto #9A3B26 (terracotas). Etiqueta con texto `risk-*-fg` sobre `risk-*-bg`.
- **Gráficas:** jade en tres valores más arena (#A08A70) y tierra (#5C5248). Con más de 5 series, se agrupa.

### Named Rules

**The One Voice Rule.** `primary` es el único acento. `brand-soft` y `brand-deep` viven solo dentro del símbolo del logo, nunca como texto, fondo ni serie. Excepción: en el sitio público cada familia de herramientas lleva su color (`family-*`) en texto y fondo suave; las acciones siguen en `primary`. En el panel, el portal y la encuesta no existen.

**The Status Is Earned Rule.** Terracota, arena y jade de riesgo solo aparecen sobre información que lo amerita. Si una pantalla tiene color de estado sin un dato que lo justifique, sobra.

**The Never Color Alone Rule.** Ningún estado ni nivel se comunica solo con color: va con texto, posición o medidor.

## 3. Typography

**Display, Body y Label:** Figtree (con ui-sans-serif, system-ui, sans-serif). Una sola familia, la del logotipo.

**Character:** geometría amable y moderna, sin pesos pesados que suenen a anuncio. La jerarquía sale del tamaño y de 400/500/600, con razón ≥ 1.2 entre pasos de 16 px hacia arriba (16 → 20 → 24 → 30 → 36); abajo, 13, 14 y 15 separan rangos de lectura, no jerarquía.

### Hierarchy

- **Display** (600, 36/44, -0.01em): una vez por pantalla, bienvenida o portada de reporte.
- **Headline** (600, 30/38, -0.01em): título de página (lo pone `PageHeader`).
- **Section** (600, 24/32): sección de una página; título de sección en la encuesta.
- **Title** (600, 20/28): título de tarjeta, de diálogo y de la hoja inferior del portal.
- **Body** (400, 16/24): texto por defecto e inputs (16 px evita el zoom de iOS). Texto corrido con tope ≈ 620 px (65 a 75ch).
- **Button** (500, 16/24): texto de botones y de la navegación.
- **Question** (500, 20/30): enunciado de cada pregunta de la encuesta; opciones e instrucción en 18/28.
- **Label** (500, 14/20): etiquetas de campo.
- **Small** (400, 14/20): metadatos del panel. Nunca en la encuesta.
- **Caption** (500, 13/18, +0.02em; `text-caption` trae su peso y su tracking): encabezados de tabla (`TableHead` ya los pone) y etiquetas de KPI; el único estilo en mayúsculas. Las mayúsculas van siempre con la utilidad `caps` (`app.css`: `uppercase` y +0.06em, que sustituye el +0.02em: las mayúsculas pequeñas piden más aire), nunca un `uppercase` suelto ni un `tracking-*` o `font-*` junto al token.
- **KPI** (600, 32/40, cifras tabulares): el valor de un indicador.

### Named Rules

**The Closed Scale Rule.** Solo los pasos de la jerarquía, por nombre: los de Tailwind (`text-sm` 14, `text-base` 16, `text-lg` 18, `text-xl` 20, `text-2xl` 24, `text-3xl` 30, `text-4xl` 36) y los tokens de `app.css` que traen su papel, su peso y su tracking (`text-caption` 13, `text-meta` 15, `text-lead` 17, `text-card-title` 18, `text-question` y `text-h3` 20, `text-title-portal` 26, `text-h1` 30, `text-kpi` 32, `text-report-title` 44; `tokens.json`). Nada de 12 (`text-xs` pasa a `text-caption`), 19, 22 ni 28, ni un tamaño a mano (`text-[17px]`): se pliegan al paso vecino o al token de su papel. Solo el sitio público (landing y blog) pasa de 36 en sus titulares (`landing/landing-layout.ts`: 32 → 44 → 56 px, el hero hasta 60). Lo exige `DesignTokensOnlyTest`.

**The Tabular Rule.** Cifras de KPI y de tablas llevan `font-variant-numeric: tabular-nums` y se alinean a la derecha.

**The One Family Rule.** Nada de segunda familia, cursivas ni pesos 700+. Solo se cargan 400, 500 y 600 (`vite.config.ts`): un `font-bold` lo engrosaría el navegador a mano; lo más pesado es `font-semibold`.

## 4. Elevation

Casi plano. La jerarquía la dan el espacio y los bordes; hay dos niveles de profundidad y nada más. En oscuro la sombra se pierde, así que la profundidad sale de un filo superior iluminado y de un marco más oscuro que el panel.

### Shadow Vocabulary

- **Raised** (`box-shadow: 0 1px 2px rgb(20 33 31 / 5%), 0 4px 16px -6px rgb(20 33 31 / 8%)`): el panel de la página sobre el marco del sidebar, las barras inferiores flotantes del celular y la pastilla activa de un control segmentado (el selector de tema). En oscuro: `inset 0 1px 0` al 5 %.
- **Float** (`box-shadow: 0 2px 4px rgb(20 33 31 / 4%), 0 12px 32px -8px rgb(20 33 31 / 16%)`): lo que flota sobre la página, como popover, select abierto, diálogo, panel lateral, tooltip y toast. Lo que flota usa la superficie `popover`. En oscuro: filo superior al 8 % y una sombra del color del marco.

### Named Rules

**The Border Is Enough Rule.** Botones, inputs y tarjetas no llevan sombra. Si una tarjeta necesita sombra para separarse, falta espacio o borde.

## 5. Components

### Buttons

- **Shape:** esquinas suaves (8px), 44 px de alto, texto de 16 px en 500; `sm` mide 36 px a la vista con área táctil de 44.
- **Primary:** fondo `primary`, texto `on-primary` (blanco en claro, #0F1716 en oscuro), padding de 16 px. Uno por vista; dentro de una tarjeta de entidad, su acción es la única rellena de esa tarjeta.
- **Con ícono:** el ícono mide 16 px en `default` y `sm` y 20 px en `lg`; solo el lado del ícono baja su padding (16 → 12 px), al inicio o al final; el lado del texto conserva sus 16 px.
- **Hover / Focus / Press:** el hover aclara el fondo un 7 % (`brightness-[1.07]`); foco con anillo sólido de 2 px en `ring` con 2 px de separación (`outline`, nunca `ring`, en todo lo enfocable: gráficas y código de un solo uso incluidos); al presionar baja a `scale(0.97)`.
- **Outline / Ghost:** `outline` es fondo `card` con el contorno de control (#7E8C88); `ghost` no tiene fondo. Las acciones secundarias nunca llevan relleno de acento.
- **Cargando:** `loading` le pone al botón `aria-disabled` y `aria-busy` (no `disabled`: conserva el foco y no se atenúa; un clic o Enter no manda nada) y gira el spinner encima del contenido, que queda transparente en su lugar: el botón no cambia de ancho. Nunca un `Spinner` que se suma al texto (`{processing && <Spinner />}`); cambiar el ícono del botón por un spinner del mismo tamaño no mueve nada y se permite.
- **Destructive:** solo para lo irreversible, siempre detrás de un diálogo.
- **Reversible → Deshacer; irreversible → diálogo:** lo que se puede deshacer (descartar un borrador de Difusión) ocurre al instante y su aviso ofrece «Deshacer» durante 8 s, un botón de 32 px con 44 de toque, como `Button sm` (`Toast.md`); lo que no (dar de baja a una persona, cancelar una acción del Programa) sigue detrás de un `ConfirmDialog`.
- Texto en verbo más objeto: «Enviar recordatorio», nunca «Aceptar».

### Cards / Containers

- **Corner Style:** 14px (`rounded-xl`, la utilidad `card`).
- **Background:** `card`, borde `border`, sin sombra.
- **Internal Padding:** 24 px; separación entre tarjetas de 16 px.
- **Radio anidado:** lo que va dentro de una superficie con relleno redondea con el radio de afuera menos su borde y su relleno (pestaña de `CountTabs`: 10 − 1 − 3 = 6 px; opción de `Select`: 10 − 1 − 4 ≈ 6 px; botones de `NumberStepper`: 10 − 1 − 1 = 8 px). Sin borde, radio interior = exterior − separación: la X de `FormSheet` flotante, a 4 px de su borde de 14, redondea 10 (`rounded-lg`); la de la hoja del portal, a 4 px de sus 16, redondea 12. Si el relleno es mayor que el radio, el de adentro queda libre.
- **Rule:** nunca tarjetas dentro de tarjetas. Pocas entidades vivas con estado y acción propios van en tarjetas; muchas y comparables van en tabla `muted`. Una fila de tarjetas se reparte según cuántas hay: nunca una columna vacía.

### Inputs / Fields

- **Style:** fondo `card`, contorno #7E8C88 (≥ 3:1), 44 px de alto, texto de 16 px, radio 8px. Label siempre visible arriba.
- **Focus:** borde `ring` más anillo sólido de 2 px con separación.
- **Código de un solo uso:** casillas sueltas, cada una con su contorno y radio de 8px, a 8 px una de otra (`ui/input-otp.tsx`): el anillo de la activa (2 px, a 2 px de la casilla) deja 4 px de aire antes de la vecina. Bajo 360 px la casilla se angosta para que las seis quepan con su separación (40 px en la verificación en dos pasos, 32 en el código de la pantalla del QR, 36 en el PIN de la tableta); nunca se juntan.
- **Ayuda y opcional:** la ayuda va bajo el campo (`hint`) y «(opcional)» junto al label en `muted-foreground` (`optional` de `Label` y `FormField`, u `OptionalMark` junto a una leyenda; nunca escrito a mano); el placeholder es solo un ejemplo, nunca la ayuda ni «Opcional».
- **Elegido sin moverse:** lo elegido va en 500; en una pieza de ancho libre (las pastillas de `PillChoice`, las de un `AccidentActionChips`, los niveles de `LevelControl`) `SteadyText` pone una copia invisible del texto en el peso elegido que reserva el ancho, para que elegir no empuje a las vecinas. En columnas iguales de una rejilla el peso no mueve nada y no hace falta.
- **Deshabilitado:** un solo valor en todo el sistema, opacidad al 50 % como `Button`; los campos además pasan a fondo `muted`. Lo mismo un día fuera de rango del calendario o una flecha sin mes al que ir.
- **Error:** borde de 2 px en terracota (el segundo píxel es sombra interior, el campo no cambia de tamaño), mensaje que dice cómo corregir sin culpar, con el ícono de alerta de 16 px antes del texto (no depende solo del color).
- **Heredado o propio:** un ajuste que una parte puede tener propio sobre el todo (las reglas de un centro sobre la política de la empresa) es `SettingOverride`: su origen en un `Badge` (`secondary` heredado, `default` propio, `outline` bloqueado con candado), el valor que rige, una frase de lo que dice el todo o de por qué está bloqueado, y su control a la derecha, cuya primera opción vuelve al valor del todo (`componentes/SettingOverride.md`).
- **PIN en una tableta compartida:** `PinPad` (Asistencia, la tableta del centro): seis casillas de `ui/input-otp` que muestran un punto por número, nunca el número, y un teclado propio de 3 × 4 teclas de 64 px («Borrar», «Cancelar»), sin el teclado de la tableta; sigue solo al sexto número y empieza en blanco cada vez (`componentes/PinPad.md`).

### Forms: diálogo, panel lateral o página

- **Diálogo centrado** (`ConfirmDialog`, `FormDialog`): confirmar, destruir, o una acción de uno o dos campos sobre algo que ya existe. En el celular, el pie con las acciones queda fijo al ras del borde.
- **Panel lateral derecho** (`FormSheet`, 520 px; todo el ancho en el celular): alta o edición de tres campos o más, con la lista detrás. Todo `Sheet` entra en 300 ms y sale en 200 con la curva de cajón (`ease-drawer`), con `shadow-float`.
- **Cerrar con cambios:** `FormSheet` y `FormDialog` preguntan «¿Descartar los cambios?» («Seguir editando» con el foco, «Descartar») si lo que mandarían cambió desde que se abrieron; sin cambios cierran directo `BottomSheet` del portal pregunta lo mismo, de usted («Lo que escribió se pierde si cierra ahora.»), al jalarla, con `Escape`, la X o el velo; la hoja jalada regresa con `glide` bajo la pregunta.
- **Rechazo del servidor:** si el servidor rechaza lo enviado y dice por qué en un aviso de error (nadie decide sobre su propio registro de asistencia, criterio 5.4), `FormSheet` y `FormDialog` se quedan abiertos con lo escrito; el aviso dice el motivo.
- **Página propia:** un flujo largo o de varios pasos.
- **Portal:** los datos de una tarea suben en una hoja desde abajo; nunca una hoja sobre otra.
- Es la regla para lo nuevo; las altas que hoy son diálogo pasan a revisión.

### Tables, Tabs and Empty States

- **Tablas:** cabecera `muted` en `caption`, filas de 52 px con divisor, cifras a la derecha, acciones de la fila en `RowMenu`, paginadas en el servidor con `Pagination` fija al pie en escritorio.
- **Pestañas:** `CountTabs`, una pastilla `card` sobre la pista `muted`, con conteo; como máximo 4. Si no caben, la pista se desvanece en la orilla donde siguen más y trae a la vista la pestaña elegida.
- **Vacío:** `EmptyState` dice qué llena la lista y ofrece el siguiente paso.
- **Un día de asistencia:** `DayTrack`, la línea del día sobre un eje de horas compartido (trabajado en `primary`, extra en `risk-medio`, pausa punteada, lo que falta rayado; marcas por su forma: llena en línea, vacía sin conexión, rombo de corrección), con tooltip al enfocar cada parte, desde `lg`; su evidencia en palabras con `EvidenceTally` («Código 3 de 4») y, al abrir el día, `MarkEvidenceTable`, una fila por marca (`componentes/DayTrack.md`, `EvidenceTally.md`, `MarkEvidenceTable.md`).
- **La semana en siete barras:** `WeekRibbon` (12 h es lo alto de la barra; más, el extra en rojo); con `tips`, cada barra dice su día al pasar el cursor y al enfocarla (`componentes/WeekRibbon.md`).

### Navigation

- **Marca:** `CompanyMark` (el logo de la empresa o sus iniciales; nunca `Logo` directo). Humetría solo como el sello «hecho con humetría» (`Seal`; con `link`, enlace medido a la landing con `noreferrer`; con `tone`, fijo a un modo dentro de una miniatura del otro).
- **Sidebar:** marco del panel; la página se levanta en un panel con radio 14px y Raised. Arriba la marca de la empresa y su tarjeta; los grupos por área de RH, en este orden: uno sin título (Panel, Pendientes con su conteo), Personas (con Reclutamiento), Tiempo, Pagos, Cumplimiento, Escucha y Empresa, cada uno plegable y con su ícono, que no repite el de sus entradas. El menú tiene dos niveles, grupo y herramienta: las páginas de una herramienta (NOM-037, Asistencia, Gastos…) son pestañas bajo su título (`PageTabs`), no un submenú. Pendientes aparece desde la carga de la página, sin esperar su conteo. Los grupos de la consola no cambian.
- **Activo:** fondo `card` con anillo de 1 px en `sidebar-border`, texto en 500, ícono en `sidebar-primary`; hover en `secondary`. Se pliega a íconos (⌘B).
- **Barra superior:** fija al desplazar, con divisor al pasar contenido por debajo; migas a la izquierda, ⌘K y tema a la derecha.
- **Pestañas de página:** `PageTabs`, la última fila de `PageHeader` cuando la herramienta tiene dos páginas o más: el título es la herramienta, la pestaña activa lleva una línea de 2 px en `primary` que se desliza con `glide`, y la miga se queda en «Grupo › Herramienta».
- **Foco no tapado (WCAG 2.4.11):** la página se desplaza bajo barras fijas, así que `html` lleva `scroll-padding` según la barra que hay (`app.css`): 64 px arriba en el panel y `--tab-bar-clearance` abajo (barra del celular o paginación fija); en el portal, su barra inferior o las acciones fijas de una tarea. El `scroll-mt-*` de una sección solo suma lo que queda debajo de la barra (las pestañas de sección).
- **Celular, panel:** barra inferior flotante (Panel, Pendientes y Más; Quejas para quien solo atiende casos; cada una según el rol); «Más» abre el sidebar como `Sheet`.
- **Portal:** encabezado de 60 px con la marca de la empresa y «Mi portal» o «Atrás»; barra inferior (Inicio, Marcar, Pendientes, Cuenta) solo en el inicio y solo para navegar. Una tarea lleva «Atrás» arriba y su acción fija abajo, sobre la zona segura.

### Icons

- **Trazo:** Lucide con 1.75 px a cualquier tamaño (`app.css`: `.lucide *` con `vector-effect: non-scaling-stroke`); un `strokeWidth` explícito es en píxeles reales y solo lo lleva una palomita que debe pesar más que el texto (la de 40 px del escáner, 5 px).
- **Al final de un control:** la flecha de `Select`, `Combobox` y «Otros filtros» de `CountTabs` lleva `-me-1`: el dibujo del chevron ocupa de 6 a 18 de 24, así que su caja deja 4 px vacíos y el trazo quedaría a ≈ 19 px del borde con el texto a 16.

### Badges

- Píldora de 26 px con relleno suave y un punto del color del texto; el texto siempre dice el estado. Variantes: default (`primary` sobre `accent`), secondary, success, warning, destructive, outline.
- **Ajuste óptico de una píldora:** lo que va en un extremo redondo (punto, ícono) queda concéntrico con la curva: su centro a un radio del borde. El texto junto a un extremo redondo suma al padding la franja que la curva esconde, (1 − π/4)·r con el radio real (≈ 0.215·r; 2.8 px en el Badge de 26 px). Fórmula general para cualquier radio: 2r²(1 − π/4)/alto; con `rounded-md` en un botón de 44 px es 0.6 px y no se corrige.
- **La utilidad `pill`** (`resources/css/app.css`) guarda la fórmula en un solo lugar: `pill-{alto}` fija alto, radio y padding con la franja (`pill-8`, `pill-[26px]`, `xl:pill-9`); `pill-pad-{n}` cambia el padding base (10 px); `pill-lead-{tamaño}` pone un punto o ícono al inicio concéntrico, (alto − tamaño)/2, sin franja de ese lado, y `pill-trail-{tamaño}` lo mismo al final (un chevron, un botón de quitar). Toda píldora con texto la usa; nunca `rounded-full` con `px-*` a mano.

### Printed documents

- **Una página impresa propia:** lo que sale a papel no se imprime desde la pantalla; `PrintButton` con `href` abre en otra pestaña su vista Blade (`GET …/print`), que lleva todo, abierto.
- **`x-print.document`:** carta, encabezado con el logo de la empresa, título, folio de la bitácora (`App\Support\PrintedDocument`), quién y cuándo; en los márgenes la línea corrida, «Hecho con Humetría» y «Página n de m»; firmas al cierre, nunca solas.
- **`x-print.certificate`** (constancia de que la norma no aplica) y **`x-print.poster`** (cartel carta, sin folio; su vista previa en pantalla lleva el mismo logo para fondo claro con `PosterCompany`).
- Sin `style=""` (CSP), sin «tú» en el papel, montos con «Importes en pesos mexicanos (MXN).». Detalle: `docs/design-system/design-system.md`, «Documentos impresos».

### RiskLevel (componente firma)

Medidor de 5 segmentos llenos según el nivel, más la etiqueta escrita («Riesgo medio»), más color. Tres señales redundantes, legible en impresión en blanco y negro. Etiqueta con fondo tintado, nunca un bloque sólido terracota.

### Humi y el foco de un recorrido

`Humi`, `HumiAvatar` (su cara en un círculo `accent`) y el foco de los recorridos (`spotlight-tour.css`) viven en
`components/humetria/`: los usan Humi, Primeros pasos y el guía de la demo. Primeros pasos ilumina con la burbuja de
driver.js vestida con los tokens; el guía de la demo, con un contorno `primary` de 3 px (`data-guide-spotlight`) que no
tapa la página. Ficha: `docs/design-system/componentes/HumiAvatar.md`.

Mientras la burbuja de Humi está en pantalla, el final de cada página del panel le deja espacio (`app.css`, `page-body`: 3 rem, y en el celular además la barra de abajo): la última tarjeta o botón nunca queda debajo de ella. La página de Humi llena la pantalla y no lo necesita.

### Survey Shell (componente firma)

Hoja de la encuesta con radio 14px, avance por sección visible, aviso de confidencialidad antes de la primera pregunta, en cabecera y al pie. Trata de «usted», opciones en filas de 56 px con texto de 18/28, y no avanza sola.

## 6. Do's and Don'ts

### Do:

- **Do** partir de la pantalla más parecida de la app y armar la nueva con sus piezas.
- **Do** poner el siguiente paso de cada pantalla en un solo botón primario `primary` de 44 px.
- **Do** mostrar el estado real de cada aplicación primero, y abrir el detalle desde él; lo que importa, en la primera pantalla y media.
- **Do** dejar un solo desplazamiento por eje, el de la página; el marco queda fijo.
- **Do** decir la confidencialidad antes de la primera pregunta y prometer solo lo que el sistema garantiza.
- **Do** usar `RiskLevel` para todo nivel de riesgo, con medidor, texto y color.
- **Do** usar `shadow-float` solo en lo que flota y `shadow-raised` solo en el panel, las barras flotantes y la pastilla de un control segmentado.
- **Do** mantener texto ≥ 4.5:1, controles ≥ 3:1 y áreas táctiles ≥ 44 px, en claro y oscuro.
- **Do** escribir el panel en tuteo, la encuesta y el portal en «usted», es-MX, sin signos de exclamación ni emoji.

### Don't:

- **Don't** verse infantil: ni burbujas ni ilustraciones juguetonas. Tarjetas, diálogos y paneles llevan como máximo 14 px de radio; excepciones que ya existen: la hoja inferior del portal (16 px arriba), las barras en píldora y el sitio público.
- **Don't** verse frío ni gris corporativo: todo neutro lleva el tinte jade (el blanco de `card` y el gris #6B7472 del sello son las dos excepciones).
- **Don't** cargar la pantalla: más de 3 KPIs, o más de una acción primaria por vista.
- **Don't** usar color sin jerarquía: ningún segundo acento, ningún color de estado sin un dato que lo justifique.
- **Don't** hacer plantilla genérica de SaaS con IA: nada de titulares válidos para cualquier empresa, rejillas de tarjetas idénticas para cada módulo (las listas de entidades con estado propio sí van en tarjetas), etiquetas decorativas ni mockups que no muestren el producto.
- **Don't** hacer portal de trámites: nada de menús que reflejen la estructura del sistema, formularios que piden todo de golpe ni lenguaje normativo donde la persona necesita una instrucción sencilla.
- **Don't** encerrar contenido en cajas con scroll propio ni tablas de altura fija dentro de la página (excepciones: un espacio de trabajo de altura completa, lo que flota, una tabla ancha en el celular).
- **Don't** usar rojo ni verde de semáforo, ni comunicar un nivel solo con color.
- **Don't** usar `border-left` o `border-right` mayor a 1px como acento de tarjeta o alerta (las líneas que estructuran sí: la guía y la marca del submenú del sidebar, los conectores del organigrama, la cita de un comentario), texto con degradado, glassmorphism decorativo (única excepción: las barras inferiores flotantes del celular) ni tarjetas dentro de tarjetas.
- **Don't** animar propiedades de layout, usar rebotes (tampoco en la landing), escribir milisegundos sueltos o `transition-all`, ni pasar de 300 ms (salvo el informe al abrirse); nunca avanzar la encuesta sola: solo desliza después del toque.
