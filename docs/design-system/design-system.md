Humetría ayuda a aplicar la NOM-035-STPS-2018 sin complicarse, y hoy también NOM-037, Ley Silla, asistencia, clima y pulso, vacaciones, denuncias y compensación. Las empresas y los consultores cargan a su personal, la plataforma invita a cada trabajador a contestar de forma confidencial y RH recibe un diagnóstico listo para actuar y presentar ante la STPS.

**La app es la fuente de verdad.** Lo que funciona en la app está aprobado; si este documento o un artifact de diseño dice otra cosa, manda la app y se corrige el documento. Las ideas de artifacts que aún no están en la app, y los choques entre artifacts, viven aparte en **Propuestas y contradicciones** (`propuestas-y-contradicciones.md`): no son reglas.

La personalidad es **clara, cercana y rigurosa** (`PRODUCT.md`): cálida como una psicóloga y moderna como una startup. Nunca debe verse infantil, frío, gris corporativo, cargado de información ni demasiado colorido.

Se implementa con **Tailwind CSS v4 + shadcn/ui (Radix)**. Los nombres de los tokens coinciden 1:1 con las variables de shadcn; la tabla completa con contrastes, el `globals.css` y los ajustes a los componentes están en **Tokens para shadcn/ui**. Por qué se eligió cada cosa está en **Decisiones**.

## Principios

1. **Una cosa a la vez.** Cada pantalla responde una pregunta: ¿cómo va mi campaña?, ¿qué contesto aquí? Máximo 3 KPIs por pantalla y una acción primaria por vista.
2. **Confidencialidad visible.** La encuesta dice que es confidencial antes de la primera pregunta, en la cabecera y al pie. Nunca muestres nombres junto a respuestas.
3. **Calma, no alarma.** Ni los riesgos altos usan rojo saturado: el nivel se comunica con texto, posición y un terracota sobrio.
4. **El espacio ordena.** La jerarquía sale del espacio, los bordes y dos niveles de profundidad, no del color.
5. **Para todos los dedos.** Toda área táctil mide 44 px o más, y el texto nunca baja de 16 px en la encuesta.

## Voz y texto

- Español de México, siempre. Fechas como “14 de noviembre” o “14 nov 2026”; cifras con espacio antes del porcentaje (“91 %”).
- **Panel de RH:** tutea. Es una herramienta de trabajo moderna. “Faltan 44 respuestas”, “Envía un recordatorio”, “Entrégalo a tu cliente”.
- **Encuesta del trabajador:** usa “usted”, como las guías oficiales, para que la interfaz y las preguntas suenen a una sola voz. “Sus respuestas se guardan en cada paso. Nadie de su empresa puede ver lo que contesta.”
- Los enunciados e instrucciones de las guías se copian tal cual de la norma, sin reescribirlos.
- Botones: verbo + objeto (“Enviar recordatorio”, “Ver reporte”). Nunca “Aceptar” u “OK” solos.
- Errores: di cómo corregir, sin culpar. “Escribe un correo válido, por ejemplo nombre@empresa.mx”.
- Confirmaciones con el resultado concreto: “Recordatorio enviado · llegará a 44 personas”. Sin signos de exclamación, sin emoji.
- El nombre se escribe **Humetría**, con acento y mayúscula, en el texto. El logotipo va en minúsculas.
- En mayúsculas solo van las etiquetas en estilo `caption`, siempre con la utilidad `caps` (+0.06em de espacio entre letras).

### Montos

Un solo formato de pesos mexicanos en toda la app: `App\Support\Mxn` en el servidor y `@/lib/mxn` en el navegador
(investigación y fuentes en el registro de Gastos, «Cómo escribir montos en Humetria», 2026-11-27).

- Siempre coma de miles, punto decimal y **dos decimales**: `$7,968.28`, `$1,990.00`. Negativo: `-$1,234.50`. Internamente, centavos enteros.
- **Celda de tabla**: `$7,968.28`, sin código; el encabezado de la columna lo dice: «Monto (MXN)», «Total (MXN)».
  Un desglose que no es tabla (los conceptos de una cotización o de un estado de cuenta) lo dice una vez para el bloque: «Conceptos (MXN)» o la nota «Importes en pesos mexicanos (MXN).».
  En una `StackedTable` el teléfono esconde el encabezado: la celda lleva `StackedMxn`, que dice «MXN» solo ahí.
- **Monto suelto** (total, tarjeta, KPI, resumen, diálogo, aviso, toast, texto corrido, correo): `$12,840.00 MXN`, con espacio duro (U+00A0) antes de «MXN» (`Mxn::withCode`, `mxnWithCode`, `withMxnCode` para un texto que ya escribió el servidor).
- Un texto del servidor con montos que se ve en una tabla y fuera de ella llega en sus dos formas (`raise_text` y
  `raise_text_mxn`, con `RaiseText::withCode`); el navegador elige la de su lugar y nunca saca montos de un texto con una expresión regular.
- **PDF o documento imprimible:** como en pantalla, con los totales con MXN y la nota «Importes en pesos mexicanos (MXN).».
- **CSV:** el número crudo, `1234.50` o `-1234.50`, sin símbolo ni miles (`Mxn::plain`); la moneda en el encabezado: «Monto (MXN)».
- **Campo de captura:** todo campo de pesos es `PesosInput` (o `FormField` con `pesos`, o `PesosField`): «$» antes y «MXN» después; se escribe sin separador de miles.
  Un valor cuya unidad depende de la prestación usa `valueField` (pesos → campo de pesos); un `NumberStepper` de pesos lleva `prefix="$"` y «MXN al mes» de sufijo.
- **Lector de pantalla:** NVDA lee `$` como «dólares». Fuera de una tabla el monto lleva «MXN» visible; en la tabla lo dice su encabezado.
- Sin «M.N.» ni «MX$» en la interfaz. Una moneda extranjera, si llega, va siempre con su código (`USD 1,234.56`).
- La landing también: `$1,990.00 MXN al mes`. Única excepción: el precio de un mensaje de WhatsApp (`MessagePrice`) lleva los
  decimales que tenga más allá del centavo (`$0.0125 MXN`), porque redondearlo a centavos lo falsea.

## Color

- **Un solo acento:** `primary` (`#0B7A6F` claro / `#3CCFBD` oscuro). Va en la acción principal, la opción elegida, el avance, los enlaces y el foco. No hay un segundo color de marca.
- **Color por familia de herramientas** (sitio público): «Cumple la norma» `family-compliance` (azul cobalto), «Escucha a tu gente» `family-listening` (frambuesa), «Talento» `family-talent` (terracota) y «Personas y sueldos» `family-operations` (violeta), cada uno con su `-soft` de fondo. La clase `.family-*` fija `text-family` y `bg-family-soft` en la página de la herramienta, sus tarjetas, el menú y sus etiquetas. Las acciones (botones, enlaces, foco) siguen en `primary`.
- Sobre `primary` el texto es `primary-foreground`: blanco en claro y `#0F1716` en oscuro, porque el jade de oscuro es luminoso.
- Los neutros llevan un tinte jade muy leve derivado del texto del logo (`#14211F`). Fondo de página `background` casi blanco; superficies `card` blancas con borde `border`.
- Texto principal en `foreground`; secundario en `muted-foreground`, que pasa 4.5:1 sobre `background`, `card`, `muted`, `secondary`, `accent` y `sidebar`.
- Contornos de controles (inputs, select, checkbox, radio, botón outline) en `input`, ≥ 3:1. `border` es solo para divisores y tarjetas.
- `destructive` es un rojo terracota desaturado (`#B0463C` / `#EC8F84`). Su texto encima es `on-destructive`.
- `brand-soft` y `brand-deep` solo existen dentro del símbolo. Nunca texto, fondo ni serie de gráfica.
- Gráficas: `chart-1` a `chart-3` son jades en valores distintos; `chart-4` arena y `chart-5` tierra son los neutros cálidos. Todos ≥ 3:1 sobre `card`. Con más de 5 series, agrupa.
- Riesgo: tokens `risk-*` (ver Escala de riesgo, abajo).
- **Sin opacidad sobre un token.** Una fracción de un token (`bg-muted/50`, `hover:bg-accent/50`) cae bajo el contraste
  que fija su token; en un texto o en el borde de un control puede bajar de 4.5:1 o de 3:1. Una superficie, un hover o
  un borde usan un token sólido: `muted`, `accent`, `track`, `muted-foreground` para el borde de un control al pasar
  el cursor, `risk-alto-bg` para una opción destructiva enfocada, `chart-2` para un tramo de gráfica más claro. Solo
  quedan con fracción, cada uno con su razón en `DesignTokensOnlyTest`: el vidrio esmerilado de las barras flotantes del
  celular (`bg-card/85` sobre desenfoque), el relleno de una zona en el mapa (`fill-primary/15`), el tinte de la
  ventana del lector de QR sobre la cámara y el velo detrás de un diálogo o un panel. El esqueleto de carga es `muted`
  sólido; la vista previa del plan y del traslado de una empresa, también: es un bloque interno sobre `muted`.

## Escala de riesgo

Cinco niveles: **Nulo, Bajo, Medio, Alto y Muy alto**. Usa siempre `RiskLevel`. Muestra un medidor de 5 segmentos (los llenos indican el nivel), la etiqueta escrita y el color, así que nadie depende solo del color.

- Nulo y Bajo en jade (`risk-nulo`, `risk-bajo`), Medio en arena (`risk-medio`), Alto y Muy alto en terracota (`risk-alto`, `risk-muy-alto`). Todos desaturados y sin verde ni rojo de semáforo.
- Etiqueta: texto `risk-*-fg` sobre `risk-*-bg`, ≥ 4.5:1 en ambos modos. Segmento lleno: ≥ 3:1 sobre `card`.
- Con prefijo se escribe en minúscula: “Riesgo medio”.
- **Los tonos `risk-*` fuera de la escala.** Un nivel de riesgo se muestra siempre con `RiskLevel`. Los tonos `risk-*`
  sí sirven para urgencia, sin nombrar un nivel: un plazo vencido o por vencer, un aviso que pide atención, una zona
  de borrado. Así los usan `Badge` (`success` y `destructive`), `UrgencyList` y el aviso del informe 7.7. Nunca como
  semáforo de una cifra que no es riesgo ni como relleno sólido.

## Tipografía

- Una familia: **Figtree** 400, 500 y 600 (`--font-sans`). Nada de cursivas ni pesos 700+. Un `b` o `strong` sin clase
  va en 600, no en el `bolder` del navegador: lo fija la base de `app.css` (`DesignTokensOnlyTest`).
  La única otra es `font-mono`, y solo para lo que la persona copia o dicta carácter por carácter: la referencia y la
  clave de una queja (en el canal público, en su recibo y en el caso del panel), una dirección, un identificador de
  soporte, un dominio, los códigos de recuperación y el código de seis dígitos con que la persona se confirma en el
  portal. Ahí cada carácter ocupa lo mismo y la clave se lee en grupos de
  cuatro sin perder la cuenta. Va sin tracking propio, porque ya es ancha (`DesignTokensOnlyTest`).
- Cuerpo en `body` (16/24). Inputs en 16 px también en móvil, para que iOS no haga zoom.
- La encuesta usa `question` (20/30, 500, `text-question`) para el enunciado, también en el portal (la pregunta de Ley Silla) y en `QuestionHeading`, y `body-lg` (18/28) para opciones e instrucción. `small` y `caption` no se usan en la encuesta.
- El canal público de denuncias se lee como el portal, a 16 px: sus ayudas, errores, fechas y conteos van en `body`,
  nunca en `small`, `meta` ni `caption` (`ListeningScaleTest`).
- Cifras en `kpi` (32/40) con `font-variant-numeric: tabular-nums`: dentro de `KpiCard` cuando la tarjeta es etiqueta, cifra y nota; con `text-kpi tabular-nums` cuando la cifra vive en otra pieza (dentro de un `ArcMeter`, en una fila «N de M», en un panel de costo). En tablas también con cifras tabulares, alineadas a la derecha.
- Los títulos de 26 px o más (`h1`, `title-portal`, `report-title`, `display`) y las cifras llevan tracking −0.01em en su
  token; `h2`, `h3` y `card-title` no llevan tracking propio (`tokens.json`). Nunca más de una línea de `display` por pantalla.
- `caption` (13/18, 500, 0.02em) trae su peso y su tracking en el token, como los títulos: junto a `text-caption` no va
  ningún `font-*` ni `tracking-*` (`DesignTokensOnlyTest`). Una ayuda en 400 bajo una etiqueta es `small` (`text-sm`), no
  una caption más ligera.
- Nada baja de `caption` (13 px), el mínimo del sistema: ni `text-xs` (12 px) ni un tamaño menor a mano. Un contador,
  las iniciales, el eje de una gráfica o el número de un paso van en `text-caption`.
- El título de una tarjeta o de un bloque dentro de ella va en `card-title` (18/26, 600, `text-card-title`), el paso que
  la app ya usaba en sus tarjetas; `h3` (20/28, 600, `text-h3`, que trae su peso) queda para el título de un diálogo, de un estado vacío, de una etapa de
  la ruta y de una sección de página con tarjetas o una tabla debajo, y `h4` (18/26, 500) para un subtítulo bajo el título de la tarjeta. Un `h2`–`h6` en `text-lg font-semibold`
  escrito a mano lo rechaza `DesignTokensOnlyTest`, y también un `text-xl` fuera de su lista de excepciones (el kiosco, las
  iniciales del perfil, la clave que se copia y las cifras de una fila), igual que un `font-semibold`, `leading-*` o
  `tracking-*` junto a `text-h3`.
- Un título en 600 a 14 o 16 px es un título de tarjeta o de bloque en el paso equivocado: va en `card-title`. El título
  de una fila de una lista va en el cuerpo en 500 (`font-medium`), como en `UrgencyList`, `RouteTask` e `InspectionItem`, y
  la etiqueta de un grupo en `caption`. Lo rechaza `DesignTokensOnlyTest`, con sus excepciones y su razón.
- El título de una página va en `h1` (30/38, 600, −0.01em) con `text-h1`, que trae su peso y su tracking: `PageHeader`,
  `StatusMessage`, `CertificateSheet`, el acceso y las hojas que se imprimen. Un `text-3xl` escrito a mano lo rechaza
  `DesignTokensOnlyTest`; solo el reloj de una corrección queda fuera, porque no es un título.
- Tres pasos con lugares fijos (`tokens.json`), fuera de los cuales no se escribe un tamaño a mano:
  - `lead` (17/24, 400), en tres lugares y nunca como título: la frase bajo el título de una pantalla (`PageHeader`,
    `StatusMessage` y las pantallas de estado o de veredicto del portal y del arranque); el texto de un botón o enlace
    grande del portal y la encuesta (48 a 56 px, como «Siguiente» o «Marcar entrada»); y los pasos de una marca en curso
    (`punch-progress`). Un título en `lead` lo rechaza `DesignTokensOnlyTest`: va en `card-title`.
  - `title-portal` (26/34, 600, −0.01em): el título de una pantalla del portal y de la encuesta.
  - `report-title` (44/52, 600, −0.01em): el título de lo que se imprime y se lee a unos pasos: `ReportHeader`, la
    portada del informe, el cartel impreso (`PosterPage`) de difusión y del canal de quejas, y el kiosco de asistencia
    («Escanee para marcar», sin conexión), que se lee a distancia (`OperationScaleTest`).
- El título de un panel lateral (`SheetTitle`, `FormSheet`) va en `h2` (24/32).
- Decidido el 2026-11-26 (`auditoria-2026-11-26.md`, Ola 1) y ya en el código: `text-lead`, `text-question`,
  `text-title-portal`, `text-report-title` y `text-kpi` (`@theme` de `resources/css/app.css`). Escribir a mano
  `text-[17px]`, `text-[19px]`, `text-[22px]`, `text-[26px]`, `text-[44px]`, un interlineado de 30 px o un tamaño bajo
  `caption` (`text-[11px]`, `text-[12px]`) lo rechaza `tests/Unit/DesignTokensOnlyTest.php`, salvo su lista de excepciones con
  razón: los títulos del sitio público, que no usan la escala de la app. La misma prueba rechaza una cifra con
  `tabular-nums` y un tamaño mayor que `text-2xl` escrito a mano: va en `text-kpi`. Solo los relojes del checador y del
  portal (la hora de una marca, el cronómetro del día) quedan fuera, porque no son KPI.

## Espacio, forma y profundidad

- Escala de espacio de 4 px: `space-2` dentro de un grupo, `space-4` margen lateral móvil, `space-6` padding de tarjeta, `space-12` entre secciones (activas / cerradas).
- Ancho de la página: llena el marco hasta **1440 px** y, en un monitor más ancho, queda **centrada** (`data-slot="page-body"` en `AppSidebarLayout`). Ninguna página pone su propio tope de ancho: las de lista y de panel llenan el marco. Solo las de formulario o lectura se angostan a 880 px (960 un expediente), **alineadas a la izquierda**: `max-w-[880px]` sin `mx-auto`, así el contenido de todas empieza en la misma columna al navegar. El informe NOM-035 es la única excepción dentro del marco: conserva el ancho de su hoja (1120 px), también a la izquierda. Las páginas fuera del marco (encuesta, portal, canal público, enlaces compartidos, `SetupFrame`) sí se centran con su propio ancho. Lo hace cumplir `tests/Unit/PageWidthTest.php`, con la razón de cada excepción. El texto corrido lleva su propio `max-w` (≈ 620 px). Margen lateral: 16 px en móvil y 40 px desde `md`, el mismo en todas las páginas del marco.
- `touch-min` (44 px) es el área táctil mínima de botones, inputs, filas de checkbox, elementos del sidebar y pestañas. Lo que mide menos a la vista extiende su área a 44 con `touch-hit`: el botón `sm` (36 px), las pestañas (38 px) y las filas del sidebar en una pantalla de 900 px de alto o menos (36 px).
- Radio base 10 px (`radius`): `radius-md` 8 px para botones e inputs, `radius-lg` 10 px para opciones y la tarjeta de la empresa en el sidebar, `radius-xl` 14 px para tarjetas (`Card` y la utilidad `card`), el panel de la página, estados vacíos y diálogos, y `radius-full` para radios, barras y badges. Es un eco de los remates redondos del logo, sin llegar a lo infantil.
  Tres radios más, cada uno con un solo uso: `radius-mark` (3 px, `rounded-mark`) para toda marca de menos de 16 px (la
  muestra de una leyenda, un segmento de `RiskLevel` o `LevelBar`, la columna de una gráfica, una tecla (`Kbd`), el código en
  línea y la clave de un criterio de Humi, un bloque del día); `radius-sm` (6 px) para el contorno de foco de un enlace en
  línea, que abraza su texto; y `radius-device` (32 px, `rounded-device`) para el dibujo de un teléfono en una vista
  previa (la invitación de una evaluación, un contenido de difusión y los resultados que se comparten), con su marco de
  6 px en `foreground`, el mismo en las tres. Una burbuja dentro de ese teléfono es `rounded-xl` con la esquina de la que
  sale en `rounded-tl-sm`. Ningún radio se escribe a mano (`rounded-[3px]`, `rounded`, `rounded-2xl`): lo rechaza
  `DesignTokensOnlyTest`, sin excepciones.
- Profundidad en dos niveles. `shadow-raised`: el panel de la página, que se levanta sobre el marco del sidebar, las barras inferiores flotantes del celular y la pastilla activa de un control segmentado. `shadow-float`: lo que flota sobre la página (popover, select abierto, diálogo, tooltip, toast). Botones, inputs y tarjetas no llevan sombra: su borde basta. En oscuro la sombra no se ve, así que la profundidad sale de un filo superior iluminado y de un marco más oscuro que el panel.
- Foco: contorno sólido de 2 px en `ring` con 2 px de separación, ≥ 3:1 sobre cualquier superficie, en todo lo que se
  enfoca (las barras y columnas de las gráficas, la casilla activa del código de un solo uso): nunca un `ring`. Dentro de una caja
  que recorta lo que sale de ella (una fila que llena su tarjeta, una pestaña de la barra flotante, una opción de una
  lista que se desplaza), el contorno va hacia dentro (`-outline-offset-2`), porque hacia
  fuera se cortaría. Solo esos lo dibujan hacia dentro, cada uno con su razón en `tests/Unit/FrameScaleTest.php`.
- Los avisos (toast) salen **arriba al centro** en toda la app: abajo tapaban la barra fija del celular («Nueva solicitud») y, en
  escritorio, la columna de montos de las tablas.

## Composición y espacio

Lo que hace que una pantalla se vea diseñada y no armada al azar. Valores tomados de las páginas de la app.

- **Contenedor de página** (dentro del marco): `flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8`. Entre
  bloques de una página, 32 px (`gap-8`); entre grupos de distinta naturaleza (activas / cerradas), 48 px (`space-12`).
  Un mismo valor para lo mismo: no se inventa un `gap-9` para una sola página. Todo espacio cae en la retícula de 4 px
  (18 px pasa a 16 o 20, 22 px a 24); las únicas excepciones son los 15, 11 y 9 px que compensan el borde de 2 px de lo
  elegido y la guía del submenú del sidebar, que cuelga del centro de su ícono (12 + 10 px). Lo exige `DesignSystemTest`.
- **Dentro de una tarjeta:** padding de 24 px (`p-6`); encabezado (título y una frase) arriba, el contenido a todo lo
  ancho, la acción al pie. Entre tarjetas de una rejilla, 16 px (`gap-4`). Entre campos de un formulario, 16 a 24 px.
- **Bloque interno:** lo que se agrupa dentro de una tarjeta, un panel lateral, un diálogo o un formulario (una casilla
  con su explicación, un grupo de campos, una cifra con su etiqueta, un enlace para copiar) va en `rounded-lg border p-4`:
  10 px de radio y 16 px de relleno, menos que los 14 y 24 px de la tarjeta, para que se lea como parte de ella y no como
  una tarjeta dentro de otra. Su fondo es `bg-card`; `bg-muted` si se lee aparte (una vista previa, un formulario propio) y
  `bg-accent` si es un enlace para compartir. El borde toma otro token solo para decir algo (`border-destructive` en lo que
  se pierde al cerrar). Una caja que no vive dentro de otra es una tarjeta, con sus 24 px. Lo fija `DesignSystemReuseTest`.
- **Ritmo, no monotonía:** lo relacionado va junto (8 a 12 px), lo distinto se separa (32 a 48 px). Si todo tiene el
  mismo espacio, nada se lee como grupo.
- **Sin huecos muertos.**
  - Una fila de tarjetas se reparte según cuántas hay: si una opcional falta, la otra ocupa todo el ancho y pone su
    contenido en una fila (`componentes/Card.md`). Nunca una columna vacía «para equilibrar».
  - Dos columnas solo cuando las dos tienen contenido propio y se leen juntas (resumen y detalle, lista y su panel). Una
    columna lateral nunca existe solo para el título de una tarjeta.
  - La columna lateral (resumen, lo que leerá la persona) se pone junto al contenido desde 1240 px, el punto de corte
    `wide:` (`--breakpoint-wide` en `app.css`); debajo baja tras el contenido. Nunca un `min-[1240px]` suelto.
  - Listas y tableros llenan el marco hasta 1440 px; formularios y lectura van a 880 px a la izquierda. Una tabla de
    tres columnas no se estira a 1440 px: se reduce el contenedor o se agregan datos que sirvan.
  - Con pocos datos, el estado vacío (`EmptyState`) con su siguiente paso ocupa el lugar, en vez de una tabla casi vacía.
- **Jerarquía por pantalla:** un título (`PageHeader`), una acción primaria, como máximo 3 KPI. Lo que pide atención
  (`UrgencyList`, `Notice`) va arriba del resto; el detalle, a un clic.
- **Tarjetas solo donde ayudan:** una entidad con su estado y su acción. Nunca tarjetas dentro de tarjetas, ni rejillas
  de tarjetas idénticas para todo (ver `PRODUCT.md`, anti-referencias). Lo que se compara va en tabla.
- **Alineación:** el contenido de todas las páginas empieza en la misma columna (el margen del marco); cifras a la
  derecha con `tabular-nums`; acciones de una fila al final.
- **Desplazamiento (scroll): uno por eje, el de la página.** El marco queda fijo (sidebar y barra superior `sticky`) y
  la página entera se desplaza; así lo hace la app. No se encierra el contenido en una caja con su propio scroll dentro
  de una página que también se desplaza: el usuario pierde el control y el teclado se enreda (Baymard, SAP Fiori).
  - Lo importante va en la primera pantalla y media: lo que pide atención, el estado y la acción primaria. El detalle
    puede quedar abajo; casi nadie lo lee si no lo busca (NN/g: ~74 % del tiempo se pasa en las dos primeras pantallas).
  - Una lista larga se pagina en el servidor y `Pagination` queda fija al pie en escritorio; no se hace una tabla con
    altura fija y scroll interno.
  - Excepciones, y solo estas: un **espacio de trabajo de altura completa** donde cada panel se desplaza solo y la
    página no (lista y detalle lado a lado, el organigrama, la página de Humi); lo que **flota** (`FormSheet`, diálogos,
    menús), que desplaza su cuerpo con el pie fijo; y una tabla **ancha** en el celular, que se desplaza de lado dentro de
    su marco.
  - La cabecera de una tabla no se fija (`sticky`): la tabla vive en su marco con desplazamiento lateral (`Table`, para
    el celular), y dentro de él una cabecera fija se pega al marco, que no se desplaza de alto, no a la página; sacarla
    del marco cortaría las columnas de una tabla ancha. Lo que la sustituye: la lista se pagina en el servidor, así una
    página cabe en pantalla y media, y `Pagination` queda fija al pie.
- **Formularios: panel lateral, diálogo o página, según la tarea, no según el módulo.** Una sola regla para todo el
  producto, la consola y los cobros incluidos (Carbon, Supabase y ServiceNow dicen lo mismo):
  - **Diálogo centrado** (`ConfirmDialog`, `FormDialog`): confirmar o destruir, o una acción corta de uno o dos campos
    sobre algo que ya existe (publicar, rechazar, extender, compartir, registrar un pago). También un formulario que
    necesita el ancho de un mapa (la zona de asistencia).
  - **Panel lateral derecho** (`FormSheet`): dar de alta o editar un registro de tres campos o más, con la lista o la
    página detrás a la vista.
  - **Formulario con su vista previa al lado:** `FormSheet` ancho (`wide`), 880 px desde 1024 px, con los campos y la
    vista previa (un bloque interno sobre `muted`) en una columna de 300 px; abajo de 1024 px la vista previa va bajo
    los campos. Así abren el plan y el traslado de una empresa en los cobros (`billing/subscription-dialog`,
    `billing/transfer-company-dialog`); registrar un pago se queda en `FormDialog`.
  - **Página propia:** un flujo largo o de varios pasos (importar empleados, una evaluación nueva, escribir una
    política). En el portal, los datos de una tarea suben en una hoja desde abajo (ver «Reglas de la app instalable»).
  - Las altas de la Ola 4 de la auditoría (`auditoria-2026-11-26.md`) ya están en `FormSheet` o `FormDialog`; lo fijan
    `tests/Unit/FormSheetArchitectureTest.php` y `tests/Unit/FormDialogArchitectureTest.php`. La evaluación nueva de
    NOM-035 ya es página propia (`pages/campaigns/create`). También están en `FormSheet` las altas que vivían
    incrustadas como tarjeta (Ley Silla: asientos, documentos, declaración, medidas, acuerdos y encuesta; los
    documentos de NOM-037), el fin del teletrabajo, los acuses en papel, la visita y la comprobación a distancia y
    `complaints/channel-procedure`. Lo nuevo nace con la regla.
- **Celular primero en el portal, escritorio primero en el panel:** el panel se revisa a 1024 y 1350 px antes que a
  375; el portal, al revés. Ninguno se rompe en el otro.

## Movimiento

El movimiento explica; nunca decora ni se mueve solo. Humetría es un SaaS: en el panel, el portal y la encuesta la
animación dice **de dónde salió** algo, **a dónde se fue**, **qué cambió**, que **tu acción se registró** o que **el
sistema trabaja**. Si no cae en una de esas cinco, no se anima. Rápida y casi invisible. `tests/Unit/MotionGrammarTest.php`
hace cumplir lo que sigue leyendo el código.

- **Duraciones con nombre** (`@theme` de `resources/css/app.css`, `--transition-duration-*`). Ningún `.tsx` escribe
  milisegundos: `duration-150` no pasa la prueba.

  | Clase | Valor | Para qué |
  | --- | --- | --- |
  | `duration-instant` | 100 ms | Color al pasar o presionar; salida de menús y tooltips |
  | `duration-fast` | 150 ms | Presión, casilla, tooltip, salida de un diálogo, cruce de contenido |
  | `duration-base` | 200 ms | Entrada de menú, popover, select y diálogo; salida del panel lateral; paso de la encuesta |
  | `duration-slow` | 300 ms | Lo grande que se despliega (panel lateral, sidebar), barras de avance. **Tope de la interfaz** |

  Con nombre propio en el CSS: 120 / 220 ms entre páginas; el informe al abrirse (ver abajo). Única excepción en el
  código: el cursor de `ui/input-otp.tsx`, que parpadea cada segundo como el de texto.
- **Curvas:** el tema redefine `ease-out` como `cubic-bezier(0.23, 1, 0.32, 1)` (entrar, salir, responder) e
  `ease-in-out` como `cubic-bezier(0.77, 0, 0.175, 1)` (lo que ya está en pantalla y va de un lugar a otro); `ease-drawer`
  (`cubic-bezier(0.32, 0.72, 0, 1)`) es para lo que se despliega. Son las tres únicas curvas: en CSS crudo siempre
  `var(--ease-*)`, nunca la palabra clave (`ease-out` a secas es la curva débil del navegador). Nada de `ease-in`,
  `ease-linear` (salvo la barra del capítulo de un video, que sigue su reloj) ni rebotes, tampoco en la landing.
- **Resorte `glide`** (`lib/motion.ts`, `GLIDE`: 350 ms, sin rebote) para lo que viaja entre dos lugares con Motion: la
  ficha de `CountTabs` (también dentro de la misma página: la tabla cambia en seco, solo la ficha se desliza), la línea de
  `SectionTabs`, la cápsula de las barras del celular (`GlideChips`), la de la landing, la hoja inferior que regresa a su
  lugar y los vecinos que cierran el hueco en una `MovingList`. Ningún otro archivo escribe un resorte. Junto a él, tres
  tweens con nombre: `COUNT` (600 ms, `ease-out`: una cifra que cuenta), `ARRIVE` (200 ms) y `LEAVE` (150 ms) para lo que
  entra o sale de una lista.
- **Qué se anima:** `transform` y `opacity` (y color). Las barras de avance se deslizan con `translateX`, no con su ancho.
  Excepciones con nombre: el sidebar (ancho), `unfold` (alto), el trazo del arco (`stroke-dashoffset`) y la barra del video.
  Nunca `transition-all`. **Qué no:** cargas de tabla y de tablero, paginación, filtros, lo que dispara el teclado, el
  cambio de tema, y nada en bucle salvo los indicadores de estado (spinner, escáner, «pensando»).
- **Entrada y salida:** entra desde ≥ 0.96 de escala y ≤ 8 px de desplazamiento; sale más rápido de lo que entró; lo que
  flota nace de su disparador; nada sobrepasa su escala final.
- **Presionar:** todo `Button` baja a `scale(0.97)` mientras se presiona; también las pestañas (`CountTabs`,
  `SectionTabs`) y las opciones (`PillChoice`). Las tarjetas que son enlace y `OptionRows` bajan a `0.99`; las filas planas
  de una lista solo se oscurecen (`active:bg-accent`): una fila a todo lo ancho que se encoge parece una falla. Siempre
  con `motion-reduce:active:scale-100`.
- **Sin espera que animar:** las vistas de una lista (`CountTabs prefetch`) se precargan al pasar el puntero. Nunca en una
  vista cuyo GET escribe «visto» en la bitácora (resultados, un caso, comentarios, un programa): el paso del puntero no es
  una consulta (la prueba nombra esas vistas).
- **Entre páginas:** solo el contenido cambia (View Transitions API, `view-transition-name: page`): la página vieja se
  desvanece en 120 ms y la nueva sube 4 px en 220. En el panel, el portal (`PersonFrame`), el acceso
  (`AuthSplitLayout`) y la encuesta (`SurveyShell`). El marco no parpadea: sidebar, barras, Humi y las acciones fijas del
  portal son capas propias. Los nombres salen de una lista cerrada (un nombre repetido cancela la transición). Envíos,
  recargas parciales y cambios dentro de la misma ruta no cruzan (`lib/page-transition.ts`).
- **Encuesta:** entre pantallas desliza de lado (24 px, 200 ms) **solo después del toque** en «Siguiente» u «Omitir
  pregunta» (entra por la derecha) o «Anterior» (por la izquierda); al llegar o al retomar no se mueve, y nunca avanza
  sola (`hooks/use-step-slide.ts`). Con movimiento reducido, sin desplazamiento.
- **Diálogos: nacen de su botón.** Centrados, entran desde `scale(0.96)` y 10 px hacia el lado de lo que los abrió
  (`lib/dialog-origin.ts`; el botón del menú cuando lo abrió una opción), en 200 ms, y salen hacia allá en 150. Sin un
  botón conocido, o con movimiento reducido, solo se desvanecen. **«Lanzar e invitar»** (`campaigns/launch-confirm.tsx`)
  es el único botón que se transforma en su diálogo (View Transitions, `lib/view-morph.ts`, 300 ms en `ease-in-out`): el
  resto de las capas se queda quieto mientras ocurre; sin la API o con movimiento reducido, entra como cualquier diálogo.
- **Acuse en el lugar:** en un formulario que se queda en pantalla (perfil, contraseña, ajustes, mínimo por grupo), el
  botón pasa por el spinner y luego muestra una palomita un segundo (`Button done`, del `recentlySuccessful` de Inertia),
  del mismo ancho. La palomita es solo visual: el aviso del servidor ya dice qué se guardó y es el que oye el lector de
  pantalla; dos anuncios dirían lo mismo. En `FormSheet` y `FormDialog` no hay palomita: el panel se cierra al guardar y
  el aviso queda.
- **Optimista:** lo que se cambia con un toque y casi nunca falla se ve al instante (`optimistic` de Inertia); si la
  petición no llega, regresa sola y un aviso lo dice (`lib/optimistic.ts`); si el servidor la rechaza con su página de
  error (403, 404, 500), se ve esa página. Hoy: ocultar los primeros pasos. Nunca en lanzar, cobrar ni nada que vaya a la bitácora.
- **Listas que se mueven:** en una lista corta de tarjetas cuyos elementos van y vienen por lo que hace la persona
  (`MovingList`: lo que espera en el portal), lo que se va se desvanece en 150 ms y sus vecinos cierran el hueco con
  `glide`; al abrir la página nada se mueve. Nunca en una tabla ni en una lista paginada. Si lo que se va tenía el foco,
  el foco pasa al que toma su lugar (o al de arriba, o a la lista), nunca al `body`.
- **Cifras que cuentan** (`CountingFigure`): al abrir un tablero o un informe, desde el 70 % de su valor (un 0 se leería
  como dato), y al cambiar por tu acción (el costo de un escenario), desde la que mostraba; 600 ms con `COUNT`, cifras
  tabulares. Guarda el ancho de la final mientras cuenta (una copia invisible en su misma columna, como `SteadyText`):
  un formato que pluraliza no empuja el texto vecino. El lector de pantalla y el papel reciben la final de inmediato; con
  movimiento reducido no cuenta. Escribe
  directo en el elemento, sin un render por cuadro, y va enmascarada en la grabación.
- **Hoja inferior** (`BottomSheet`, solo el portal): en el celular se jala hacia abajo desde su asa o su encabezado para
  cerrarla (ver `componentes/BottomSheet.md`); en la tableta y la computadora es un diálogo.
- **Menús, select y popovers:** crecen desde su disparador (`origin-(--radix-…-content-transform-origin)`), 200 ms al abrir y 100 ms al cerrar.
- **Calendario:** al cambiar de mes las semanas entran de lado y las anteriores salen hacia el otro.
- **Tooltips:** crecen desde su disparador (`origin-(--radix-tooltip-content-transform-origin)`); el primero espera 300 ms
  (`TooltipProvider`); mientras uno está abierto, o en los 300 ms tras cerrarse, el siguiente aparece al instante.
- **Humi (la única excepción a «nunca se mueve solo»):** en reposo solo parpadea (`.humi-blink`), suave y espaciado;
  flota (`humi-bob`) solo en la landing y en su estado vacío. No mira a los lados en reposo; sus expresiones cambian
  solo cuando cambia su estado (escucha, calcula, listo). Sus botones respetan los 44 px (`touch-hit` cuando miden menos a la vista).
- **Gráficas del informe (la única excepción a los 300 ms):** al abrir el informe, una sola vez, las barras crecen desde su eje (`animate-report-grow`, 850 ms, escalonadas 70 ms por fila), los cuadros del resumen aparecen uno tras otro (`animate-report-pop`), cada bloque sube a su lugar (`animate-report-rise`) y los KPI cuentan (`CountingFigure`, 600 ms). Nada de esto pasa con `prefers-reduced-motion` ni al imprimir.
- **Motion o CSS:** CSS y View Transitions primero. Motion solo para lo que CSS no puede (viaje entre dos lugares con
  `layoutId`, salida de algo que React desmonta, reacomodo con `layout`, el arrastre de la hoja inferior, una cifra que cuenta) y siempre bajo el único proveedor,
  `components/humetria/motion-provider.tsx` (montado en `app.tsx`): pasa el nonce de la CSP, respeta el movimiento
  reducido y descarga las funciones de Motion (`lib/motion-features.ts`, `domMax`) después del primer pintado, fuera del
  arranque. Hasta que llegan, un elemento `m` se pinta quieto en su lugar final.
- Con `prefers-reduced-motion` desaparecen los desplazamientos y escalas; quedan los desvanecidos. Todo `@keyframes` que
  mueve o escala dice en la prueba cómo se detiene.

## Iconografía

- Lucide (`lucide-react`), el set por defecto de shadcn: trazo 1.75 px, remates redondos; 16 px dentro de un botón o de un elemento de menú (lo pone `Button` y `DropdownMenu` cuando el ícono no trae su tamaño), 20 px en la navegación, 24 px sueltos.
- Los íconos acompañan al texto; solo los botones de ícono van solos, con `aria-label`.
- Color: `currentColor`. En navegación inactiva, `muted-foreground`; activa, `sidebar-primary`. El candado de confidencialidad va en `primary`.
- Sin emoji ni ilustraciones decorativas.

## Logo y white label

- El logo de Humetría usa siempre los SVG del grupo de recursos **Logo**: `humetria-horizontal-color.svg` sobre claro y `humetria-horizontal-color-oscuro.svg` sobre oscuro (el componente `Logo`, `components/humetria/logo.tsx`, los cambia solo; `kind`: `logo`, `symbol` o `seal`). Dentro de una miniatura en el otro modo (el portal claro o el correo de la vista previa de Marca sobre una página oscura) `tone` fija el archivo: `dark:` mira a la página, no a la isla `.light`, y el sello blanco se perdía sobre blanco. Mínimo 96 px de ancho; por debajo, el símbolo o el favicon.
- Área de respeto: la altura del círculo (≈ 1/4 del símbolo) por lado.
- **White label (PR #171, fusionado).** La empresa (o el consultor) cambia su logo (claro y oscuro) y su color de acento (`brand_color`). Tipografía y disposición nunca cambian. El acento pasa por `BrandPalette` (`app/Modules/Tenancy/Data/BrandPalette.php`), que lo ajusta hasta leerse a 4.5:1 en claro y en oscuro, también como texto sobre su fondo suave; `lib/brand-accent.ts` lo pone en la página. Se edita en la consola (`components/tenancy/tenant-brand-color-field.tsx`). Sin logo oscuro, en modo oscuro el logo claro va sobre una placa blanca (`CompanyLogoImage`, por donde pasa toda `CompanyMark`): panel, portal, empleos, denuncias, reportes y kiosco. La entrada propia de una empresa (`/admin/{empresa}/login`, `AuthSplitLayout` con `brand`) lleva su logo, su acento y, al lado, su ícono de la app en un cuadro blanco y otra vez grande y tenue en la esquina (`AuthCompanyAside`, la única opacidad decorativa del acceso junto a `AuthPromises`); el sello va al pie.
- **Quién firma la página:** usa siempre `CompanyMark` (`components/company-mark.tsx`), nunca `Logo` directo, en el sidebar, el portal, la encuesta, los reportes y el membrete de impresión. Dentro de una empresa pinta su logo (`CompanyLogoImage`) o, sin logo, sus iniciales y nombre (`CompanyInitialsMark`); fuera de una empresa, el logo de Humetría. En el sidebar, sin logo, solo van las iniciales: el nombre ya lo dice `TenantSwitcher` justo debajo. La única excepción es `AppErrorFallback` (el «Algo salió mal» de `AppErrorBoundary`): envuelve la app de Inertia desde fuera, sin props ni empresa que firmar, y pinta el logo de Humetría. La página de error de Inertia (`pages/error.tsx`) sí firma con `CompanyMark`.
- Humetría aparece en las páginas de una empresa solo como el sello «hecho con humetría» (`Seal`, `components/humetria/seal.tsx`, que dibuja `Logo kind="seal"`), gris `#6B7472` (4.81:1 sobre blanco) a 16 px de alto, o blanco sobre oscuro (`tone` lo fija, como en `Logo`). Con `link` (la superficie: `portal`, `encuesta-fin`, `empleos`, `reporte`, `denuncias`, `login`) es un enlace a la landing medido con `utm_source=sello`, en otra pestaña y con `rel="noopener noreferrer"` (la dirección de una encuesta o un reporte no viaja como referente; `tests/Unit/SealLinkTest.php`); sin empresa en la dirección. Se queda como imagen en el kiosco, el cascarón sin conexión, a media encuesta y en las pantallas del portal que recogen respuestas. En el correo, el sello enlaza igual con `utm_medium=correo`. En reportes el logo de la empresa va arriba a la izquierda (≤ 48 px de alto); en la encuesta y el canal de quejas (`PublicFrame`), 40 px: a 32 px un logo real se leía muy chico en el celular.

## Marcos

Toda página vive en uno de estos marcos; `layouts/frames.ts` decide cuál. Una pantalla nueva entra en el marco de su audiencia y no inventa otro.

### Panel de la empresa (`/admin/{tenant}`)

`layouts/app/app-sidebar-layout.tsx` arma `AppShell` (el `SidebarProvider`, que recuerda si está plegado en la cookie `sidebar_state`), `AppSidebar`, `AppContent`, `MobileTabBar`, `CommandPalette`, el dock de primeros pasos, el del guía de la demo (`components/demos/guide-dock.tsx`, solo con una sesión de demo en curso y en lugar de primeros pasos) y el de Humi.

- **Panel de la página:** el sidebar es `variant="inset"`; desde `md` el contenido va en un panel `bg-background` con `rounded-xl`, borde `sidebar-border` y `shadow-raised`, sobre el fondo `sidebar`. El cuerpo llena hasta 1440 px y se centra (ver «Espacio, forma y profundidad»).
- **Sidebar** (`components/app-sidebar.tsx`), de arriba abajo: `CompanyMark` (al staff fuera de una empresa, además la pastilla «Consola» en `warning`); `TenantSwitcher`, la tarjeta de 56 px con iniciales y nombre de la empresa, que abre la lista cuando la persona tiene dos o más; la navegación; al pie `NextObligationCard` (solo con una evaluación en curso) y `NavUser` (fila de 56 px que abre el menú de la cuenta hacia arriba). La lista se desvanece en sus bordes (`scroll-fade`) en vez de mostrar barra. De lado, `scroll-fade-x` (con `useScrollEdges('x')`) desvanece el borde que todavía tiene más contenido en una fila con su propia barra, como los carriles del proceso de una vacante.
- **Grupos por área de RH** (`lib/nav-sections.ts` y `lib/nav-groups.ts`, en este orden): sin título (Panel y Pendientes), **Personas** (Empleados, Organigrama, Reclutamiento, Ingresos, Accesos), **Tiempo** (Asistencia, Vacaciones), **Pagos** (Compensación, Gastos), **Cumplimiento** (NOM-035, NOM-037, Ley Silla), **Escucha** (Clima, Pulso, Encuestas, Quejas), **Empresa** (Centros de trabajo, Configuración) y, solo para staff y sin cambios, Consola (dentro de una empresa) o Clientes (fuera de ella), Ventas y Plataforma. Cada entrada conserva su permiso, módulo y sindicato; un grupo sin entradas no aparece. Las familias de la landing («Cumple la norma»…) siguen solo en el sitio público. Las migas y ⌘K nombran los mismos grupos («Tiempo › Vacaciones»). Cada grupo con nombre es `NavGroup` (`components/nav-group.tsx`): una fila plegable de 44 px con texto 600 y chevron (los de la consola, además, con su ícono), que empieza abierta cuando contiene la página actual y, plegada, suma los contadores de sus herramientas en un contador neutro (`sidebar-accent` con texto `sidebar-foreground`), para no competir con la fila activa. El menú tiene dos niveles: una herramienta con páginas propias (NOM-037) es una sola fila, y sus páginas son pestañas bajo el título (`PageTabs`, que dibuja `PageHeader`; ver `componentes/Tabs.md`). La miga queda en «Grupo › Herramienta».
- **Pendientes** (`pages/tenancy/pending.tsx`, `/admin/{tenant}/pending`): la bandeja de lo que la persona puede resolver en todas sus herramientas, una fila por pendiente, con `CountTabs` por herramienta («Todo» primero) y paginada. Su entrada lleva el conteo, que llega diferido tras la página (`AnswerPendingCount`, el último middleware del grupo de la empresa).
- **«Ajustes» por herramienta:** los ajustes y políticas de cada herramienta van en una sola entrada «Ajustes» al final de su submenú, que abre su página (`pages/tenancy/tool-settings.tsx`) con los enlaces que la persona puede abrir; cada enlace conserva su permiso.
- **Configuración de la empresa** (`lib/company-settings.ts`, `components/company-settings-frame.tsx`): una sola entrada del menú que abre Usuarios y se queda encendida en Roles y permisos, Marca, Inicio de sesión único, Canales de comunicación, Privacidad de resultados, Plan y uso y Por herramienta (`also`). Cada una lleva el marco de la cuenta personal: sus secciones a la izquierda y la abierta a la derecha (desde `lg`; antes, con el menú del panel abierto no caben las dos y las secciones van arriba), con su `PageHeader` y caption «Configuración». La cuenta personal es «Mi cuenta» (menú del usuario). Los ajustes de cada herramienta siguen en su «Ajustes»; «Por herramienta» solo los enlaza, agrupados como el menú.
- **Fila activa:** fondo `card`, anillo de 1 px en `sidebar-border`, peso 500 e ícono en `sidebar-primary` (`SidebarMenuButton` en `components/ui/sidebar.tsx`). El contador de una fila (evaluaciones en curso de NOM-035) va a la derecha.
- **Plegado a íconos:** 66 px de ancho, botones de 44 × 44 con el nombre en tooltip; se pliega con el botón de la barra superior o ⌘B. Desaparecen los títulos de grupo y la tarjeta de obligación; el padre de un submenú enlaza a su primera página y la tarjeta de la empresa queda en sus iniciales.
- **Barra superior** (`AppSidebarHeader`, 64 px, fija al desplazar, con divisor cuando el contenido pasa debajo): a la izquierda el botón de plegar (tooltip «Contraer menú ⌘B», desde `md`) y las migas (`AppBreadcrumbs`: la empresa es el inicio; en el celular solo la última; con más de 3 niveles quedan el primero y los dos últimos, y los de en medio se pliegan en «…» con su menú, `AppBreadcrumbsMore`); a la derecha «Buscar o ir a… ⌘K» (`CommandPalette`; solo ícono bajo `lg`) y el tema (`ThemeSwitch` de tres opciones desde `sm`, `ThemeMenu` en el celular). El menú de la cuenta vive en el sidebar, no aquí. Al suplantar, `ImpersonationBanner` va encima.
- **Celular (< 768 px):** el panel pierde margen, radio y sombra; la navegación es `MobileTabBar` (`components/mobile-tab-bar.tsx`, pestañas de `lib/mobile-tabs.ts`: Panel, Pendientes (con su conteo, cuando alguna fuente le aplica) y Más; quien solo atiende quejas ve Quejas y Más), una píldora esmerilada flotando abajo. «Más» abre el sidebar como `Sheet`.
- **Ajustes de la cuenta** (`settings/*`) van dentro del panel con su propio submarco (`layouts/settings/layout.tsx`).

### Portal de la persona trabajadora (`/me/{slug}`)

Sin sidebar ni migas: una columna para el celular. Lo pinta `PersonFrame` (`components/person-frame.tsx`):

- Encabezado de 60 px: `CompanyMark` a la izquierda y «Mi portal» a la derecha. En una tarea (`back`), «Atrás» va a la izquierda, donde lo esperan iOS y Android, y `CompanyMark` pasa a la derecha. Al pie, el sello. `centered` centra las pantallas de estado; `actions` fija la acción abajo.
- `WorkerFrame` (`components/worker-frame.tsx`, junto a `PersonFrame` en el marco de la app, porque lo usan las pantallas del portal de todos los módulos) envuelve `PersonFrame` con «Mi portal» y una columna `max-w-md`; en escritorio es la misma columna con más aire. Es el único marco del portal (`PortalFrameTest`), también en Marcar y «Mi semana», que con `area` dicen «Registro de jornada»
  en lugar de «Mi portal»; solo las pantallas de Marcar sin conexión van en `OfflineFrame` (`components/attendance/`), el
  mismo encabezado y pie sin Inertia, porque se abren en el cascarón de la app instalable sin página del servidor: una pantalla que recoge algo dice quién lo ve con `privacy` (Ley Silla: «Solo RH y la Comisión» o «Anónimo»), en el encabezado en lugar de «Mi portal» o, en una tarea con «Atrás», sobre su contenido en `primary` a 16 px, como el área del encabezado.
- **Barra inferior:** `PortalTabBar` (`components/humetria/portal-tab-bar.tsx`) con Inicio, Mi semana, Pendientes y Cuenta, cada una un enlace a su página (`PortalFrame::links()`). Con asistencia, Inicio es Marcar; sin ella no hay Mi semana (quedan tres). La pestaña actual es la cápsula `primary` (`GlideChips`); Pendientes lleva su conteo, que solo trae la barra de quien tiene sesión. La barra solo aparece en las páginas de primer nivel del portal: nunca en una tarea ni en una pantalla anónima. No confundir con `MobileTabBar`, que es la del panel de RH.
- **Inicio** (`components/worker-access/home-start.tsx`): saludo según la hora, con fecha y centro; con asistencia, la tarjeta del día y las marcas de hoy; luego «Esperan su respuesta» y «Sus herramientas» en listas de tarjetas; al final, la oferta de avisos y `InstallGuide`.
- **Títulos:** `title-portal` (26/34) para el título de cada pantalla del portal y de la encuesta.
- **Texto a 16 px:** nada del portal baja de `body` (ni `small`, `meta` ni `caption`) y su título nunca es el `h1` de
  `PageHeader`; una lista se pagina con `Pagination` `portal` y una pieza del panel que el portal muestra (lo que dijo el
  equipo de una jefa) recibe su `portal`. Lo fija `ListeningScaleTest` en NOM-035, clima y difusión, y `OperationScaleTest`
  en Marcar, «Mi semana», las vacaciones del portal y el equipo de una jefa, sin mayúsculas en sus etiquetas, y
  `AdminPortalScaleTest` en el inicio del portal y en las pantallas para entrar (llave, enlace, código, «No soy yo»): sus
  etiquetas van en `body` 500. Solo `PortalTabBar` nombra sus pestañas bajo su ícono en `caption`, como la barra de
  pestañas que dibuja el teléfono, donde el ícono y la cápsula dicen el lugar; el conteo de Pendientes va en `caption`
  como todo contador.
- **Tareas** (vacaciones, Ley Silla, políticas…): «Atrás» arriba y una acción fija abajo, sin barra; lo que pide datos sube como hoja desde abajo que se jala para cerrar (`BottomSheet`, ver `componentes/Sheet.md`). Las pantallas de estado usan `StateMessage` centrado.
- **Pantallas anónimas** (encuestas, canal de denuncias, la página de las personas de cada centro) no llevan barra, nombre ni enlace al portal: un solo marco, `PublicFrame` (`components/public-frame.tsx`), también para el enlace que no abre.
- El portal trata de «usted», como la encuesta.

#### Reglas de la app instalable (PWA)

Lo que hace que el portal se sienta una app del teléfono y no una página web. Salen de la app actual y de la guía de
web.dev, MDN, Apple (barras de pestañas) y Material (hojas y diálogos); se aplican con las piezas y tokens de Humetría.

- **Se instala en ventana propia** (`display: standalone`; en iPhone es el único modo). Nada de cabecera grande de sitio
  web: el encabezado de `PersonFrame` (60 px) basta.
- **Zonas seguras:** todo lo fijo arriba o abajo respeta `env(safe-area-inset-*)`, como ya hacen `PersonFrame` y la barra
  (`--tab-bar-inset`). Nada queda bajo la muesca ni la barra de inicio.
- **La barra inferior es solo navegación** (Apple): de 3 a 5 destinos, ícono y nombre corto siempre visibles, nunca una
  acción. Se muestra en las pantallas de primer nivel (el inicio); una tarea o una pantalla anónima no la llevan.
- **Una tarea:** «Atrás» arriba, una sola acción primaria fija abajo, al alcance del pulgar y sobre la zona segura. Los
  datos que pide la tarea suben en una **hoja desde abajo** (`request-sheet`, `correction-sheet`); una confirmación
  urgente o irreversible es un **diálogo** centrado (Material). Nunca una hoja que abre otra hoja.
- **Primero el celular:** columna de una mano (`max-w-md`), áreas táctiles de 44 px, campos de 16 px (iOS no hace zoom),
  la información que importa en la primera pantalla. En escritorio es la misma columna con más aire.
- **Se siente nativo:** los botones, pestañas y menús no se seleccionan como texto; la transición entre pantallas es la
  del sistema de movimiento (el cruce de `page`, corto y sin rebote); el estado de carga deja ver la forma de la pantalla.
- **Sin conexión, dicho y útil:** una pantalla propia que dice qué sí funciona (las marcas se guardan y se envían
  después) y qué no, nunca la página de error del navegador.
- **Instalar y avisos no interrumpen:** `InstallGuide` y la oferta de avisos van al final del inicio, nunca como ventana
  emergente al entrar. El aviso push dice solo de qué tipo es.
- **Confidencialidad visible** donde se contesta: el portal y la encuesta lo dicen antes de preguntar.

### Consola de superadmin

Es el mismo marco del panel, sin empresa: `CompanyMark` muestra el logo de Humetría con la pastilla «Consola». La navegación
(`lib/staff-navigation.ts`, `lib/nav-sections.ts`) tiene, fuera de una empresa: Resumen sin título; **Clientes** (Empresas,
Cuentas y cobranza), que nunca se pliega porque son las páginas de todos los días; **Ventas** (Solicitudes de demo, que abre
en el embudo, y Sala de demo); y **Plataforma** (Equipo Humetría, Bitácora, Salud del sistema, Mensajería, Planes y precios,
Avisos y Colas). Dentro de una empresa, el staff ve toda la consola en un solo grupo «Consola». Soporte ve Clientes y las
solicitudes de demo; lo demás es del superadmin. Sus pantallas usan las mismas piezas que el panel:

- **Página:** el contenedor de «Composición y espacio» y `PageHeader` en todas (`tests/Unit/ConsolePagesDesignTest.php`).
- **Cifras:** como máximo tres por pantalla, en tarjetas `card` de 24 px (`KpiCard`): etiqueta en `caption`, número en KPI
  (32/40, 600, tabular). Lo que no cabe en tres va en la leyenda de una cifra o en «Atiende primero».
- **Resumen** (`pages/tenancy/overview.tsx`): saludo, tres cifras, `UrgencyList` («Atiende primero»: cuentas vencidas,
  rechazos del día, pruebas por vencer, demos sin respuesta en 48 h, empresas sin entrar) y lo facturado mes a mes en
  `ColumnChart`; a la derecha el embudo de demos y la actividad reciente de la bitácora.
- **Listas** (Empresas, Cuentas y cobranza, Bitácora, Demos): `CountTabs`, `SearchField` y filtros como selectores junto a
  la búsqueda, todo en el servidor; tabla `muted` de una línea por fila, `BulkBar` mientras hay selección. La vista rápida de
  una fila es un `Sheet` a la derecha; desde 1600 px queda acoplada junto a la tabla (lista y su panel).
- **Ficha de una entidad** (Empresa 360, Cuenta): `PageHeader` con sus etiquetas de estado, su fila de datos (`facts`) y sus
  acciones; pestañas con conteo; columna derecha con lo que acompaña (contacto, notas internas, zona de riesgo).
- **Formularios:** la misma regla que el panel («Formularios», en «Composición y espacio»): la empresa, su marca, la cuenta
  y el cargo abren en `FormSheet`, como un aviso nuevo o editado (siete campos, con su vista previa), y el plan y el
  traslado de una empresa en `FormSheet` ancho, con lo que costaría o haría al lado; activar e invitar al
  responsable, registrar un pago, entrar como soporte, extender una prueba, agendar o descartar una demo, suspender o
  archivar son diálogos de uno o dos campos (`FormDialog`).
- **Interruptor:** el de la app (`complaints/legal-hold-switch.tsx`; en la consola, `tenancy/switch-track.tsx`); en un módulo
  de Empresa 360 abre el diálogo de conceder o quitar con motivo, nunca cambia en silencio.

### Fuera del marco

Autenticación (`layouts/auth-layout.tsx`, con el panel de promesas en `layouts/auth/auth-promises.tsx`), primeros pasos (`SetupFrame`), reportes por enlace temporal (`ReportLinkBar`), el canal público de denuncias y la página de error (`StatusMessage`). Se centran con su propio ancho.

## Piezas para armar una pantalla

Las pantallas completas son las de la app (las maquetas de `pantallas/` se retiraron el 2026-11-15; siguen en el historial de git) y son el estándar: toda pantalla nueva parte de la más parecida y se arma con estas piezas. Todas viven en `components/humetria/` salvo que se diga otra cosa; los nombres de tablero en sus comentarios (V2-Panel, V4-Comp-Reporte…) apuntan al diseño del que salieron.

| Necesitas | Usa | Cuándo |
|---|---|---|
| Encabezado de página | `PageHeader` | Toda página del panel: caption opcional, título `h1` con su estado (`Badge`), una frase en `lead` o una fila de datos con íconos, acciones a la derecha con la primaria al final. |
| Indicador clave | `KpiCard` | Etiqueta en `caption`, cifra en `kpi` y una nota que dice qué hacer con ella; máximo 3 por pantalla (ver `componentes/KpiCard.md`). |
| Migas | `AppBreadcrumbs` (`components/`) | Las pone el marco; la página solo pasa `breadcrumbs`. |
| Vistas de una lista con conteo | `CountTabs` | «Pendientes 42 · Contestaron 18 · Todas 60»; cada una es un enlace y el servidor pagina, o, con `views`, botones de una `tablist` con su panel cuando la vista cambia dentro de la página (ver `componentes/Tabs.md`). |
| Partes de un reporte largo | `SectionTabs` | Pestañas fijas arriba que saltan a cada parte. |
| Buscar y filtrar una lista | `SearchField`, `ListToolbar` (`components/`), `Pagination` | Toda lista se pagina y busca en el servidor. `Pagination` enlaza cada página a su dirección o, con `onPage` y `busy`, la pide con botones cuando sus páginas no tienen dirección (el hilo de una queja que se sigue con su clave, un POST); `portal` la lee a 16 px con botones de 48 px. |
| Tabla | `Table` (`components/ui/`) con cabecera `muted`; `StackedTable` si en el celular cada fila debe volverse tarjeta (`wide` si son tantas columnas que debe hacerlo según el ancho de su marco) | Muchas entidades que se comparan (ver `componentes/Table.md`). |
| Acciones de una fila | `RowMenu` | Botón de 44 px «Más acciones»; la destructiva al final, y con `apart` las que van con ella sin serlo (la solo lectura de una empresa). Un elemento que abre su diálogo lo abre en `onSelect`, igual que uno que sale de la página (entrar como owner); una petición que redibuja la página va en `afterClose`. Con `header`, el «⋯» de un encabezado de página, en `outline`. Ningún menú «⋯» se arma aparte (`DesignSystemReuseTest`). |
| Acciones sobre filas elegidas | `BulkBar` | Solo mientras hay selección. |
| Tarjeta | `Card` (`components/ui/`) o la utilidad `card` | Pocas entidades con su estado y su acción (ver `componentes/Card.md`). |
| Avance | `ArcMeter` (el arco de la «h»), `ProgressBar`, `StageBar` | Siempre junto a la cifra escrita. |
| El siguiente paso | `NextStepCard`, `UrgencyList` | Una sola acción recomendada; lo que no puede esperar, cada uno con su acción. |
| Lo que dijo una persona | `Quote` | Una cita en sus palabras (un comentario de clima, lo que cuenta una queja, por qué no está de acuerdo con su semana, un accidente, la justificación de una marca sin conexión): borde de 2 px en `border`, sangría de 16 px (`pl-4`), en el cuerpo de la página sin interlineado propio y con sus saltos de línea; `by` dice quién lo escribió, debajo en `muted`. Ninguna cita se arma a mano (`DesignSystemReuseTest`). |
| Algo que revisar, sin alarma | `Notice` | El dato en negritas primero y la acción a la derecha, en `meta` en el panel; `size="portal"` en el portal y el canal público, a 16 px con el ícono en la primera línea; recibe varios párrafos o una lista y pasa a su caja un `data-test` o un `aria-labelledby`. Con `tone="confidential"` dice quién puede ver lo que muestra la página y con `tone="info"` algo que conviene saber, sin nada que arreglar (caja `accent`, ícono en `primary`, sin anunciarse). `ReadOnlyNotice` cuando el rol no puede cambiar nada; `PlanLimitNotice` para el límite del plan. |
| Lista vacía | `EmptyState`, `ClearFiltersAction` | Ícono, título, qué la llena y el botón al siguiente paso; con `steps`, los pasos numerados a lo primero de una herramienta que empieza vacía (ver `componentes/EmptyState.md`). |
| Un ícono en su cuadro | `IconTile`, `ToneTile` | `IconTile` (40 px) antes del título de una fila o tarjeta, en `accent` o en el tono de lo que trae (`urgent`, `warning`, `muted`). `ToneTile` en el tono de lo que dice (`accent`, `warning`, `blocked`, `ok`, `muted` o `strong`, lo terminado): 48 px en una tarjeta, `lg` de 64 px a la cabeza de una pantalla del panel (el veredicto del arranque), `portal` de 80 px como respuesta de una pantalla del portal (una marca tomada, un estado, la cámara apagada), con `appear` si entra una vez. Ninguno se dibuja a mano (`DesignSystemReuseTest`). |
| El número de un paso | `StepNumber` | Un círculo con la cifra: `accent`; `current` el paso que sigue, `pending` los de después y `done` uno ya dado (la palomita en lugar de la cifra), como los pasos de un puesto de Ley Silla y de un accidente de NOM-037; `risk`/`ok` un hallazgo. Recibe una letra donde los resultados van con letra (A, B o C de la Figura 1). `lg` en una pantalla que se lee de lejos (el kiosco) o para la letra de un resultado, `sm` dentro de una fila densa. Lo hecho o lo que falta en una lista sin número es `CircleCheck` en `primary` y `CircleDashed`, como en `PasswordChecklist`; nunca un círculo a mano. |
| Pantalla de error o bloqueo | `StatusMessage` | 403, 404, enlace vencido, sin acceso. |
| Un envío que no llegó | `SaveError` | Qué pasó, que nada se perdió y «Reintentar». Con `formal`, de «usted», en las páginas públicas (encuesta, postulación). |
| Un ajuste | `SettingRow` | Ícono en cuadro suave, nombre con estado, una frase y su acción a la derecha. |
| Un ajuste que se hereda | `SettingOverride` | Un ajuste que una parte puede tener propio sobre el todo (las reglas de un centro sobre la política de la empresa): nombre con su origen (heredado, propio o bloqueado), el valor que rige, una frase (lo que dice el todo, o por qué está bloqueado) y su control a la derecha; filas una bajo otra con divisor (ver `componentes/SettingOverride.md`). |
| Un PIN en una tableta compartida | `PinPad` | Seis números en la tableta del centro: casillas de `ui/input-otp` con un punto por número, nunca el número, y un teclado propio de teclas grandes («Borrar», «Cancelar»); sigue solo al sexto número y nada se guarda (ver `componentes/PinPad.md`). |
| Elegir de una lista corta | `OptionCardGroup` (tarjetas de un formulario del servidor, radio o casilla, con `name`), `OptionCard` (una tarjeta suelta), `ChoiceField` (tarjetas controladas), `OptionRows` (filas de 52 px de un flujo), `PillChoice` (Sí / No en fila) | Las cinco toman su aspecto de `lib/option-card.ts`; no se rehace el estilo de tarjeta elegida: se usa una de estas (`DesignSystemReuseTest`). Una opción que abre campos mientras está elegida o que lleva una acción al lado («Quitar») es `OptionCard` con `body` o `trailing`: la tarjeta es una caja y ningún control queda dentro de la etiqueta (un beneficio del escenario de compensación). |
| Elegir de una lista larga | `Combobox` (con `serverSource` si crece) | |
| Lo que se eligió | `ChosenChip` | Cada cosa elegida en un campo (un centro, una persona, un nivel) o que un grupo contiene, como ficha `accent` de 32 px en una lista: lo que va antes (las iniciales, un ícono), el nombre en `caption` y «Quitar» de 24 px con área de 44 (`touch-hit`). Ninguna ficha se arma a mano (`DesignSystemReuseTest`). |
| Fechas, horas, teléfono, cifras | `DatePicker`, `DateRangePicker`, `MonthPicker`, `TimePicker`, `PhoneInput`, `NumberStepper`, `FileDropZone` | |
| Campo de texto con label y error | `FormField` (`components/form-field.tsx`), `InputError` | |
| Alta o edición de un registro | `FormSheet` | Panel lateral derecho (ver `componentes/Sheet.md`). |
| Confirmar o acción corta | `ConfirmDialog`, `FormDialog` | Lo que no se deshace, o uno o dos campos (ver `componentes/Dialog.md`). |
| Una pregunta tras otra | `FlowProgress`, `FlowNav`, `QuestionHeading`, `DocumentPreview` | «Siguiente» explícito; nunca avanza solo. `FlowNav` lleva `note` (en el portal, de usted: «Puede volver a cualquier paso»; nunca se parte en dos renglones: si no cabe, baja completa) y `last` (sin «Siguiente» en el último paso, o en un paso con formulario que avanza con su propio «Guardar y seguir»). También para un trámite por pasos, como «Mi ingreso». |
| Persona o empresa sin foto | `Initials` | Personas redondas, empresas cuadradas. |
| Riesgo | `RiskLevel` | Siempre; nunca un `Badge` de color. |
| Resultados | `LevelBar`, `LevelLegend`, `ShareMeter`, `BarMeter`, `ProtectedCell` | Ver «Resultados» abajo. |
| Gráficas de cifras | `BarMeter`, `ColumnChart`, `WaterfallChart`, `WeekRibbon` | En el jade de las gráficas, con su valor escrito. `WeekRibbon` con `tips` dice cada día al enfocarlo (ver `componentes/WeekRibbon.md`). |
| Un día de asistencia en una fila | `DayTrack` (`components/attendance/`) | Tramos y marcas sobre un eje de horas compartido, cada forma con su significado y un tooltip; desde `lg`, con «Cómo leer la línea del día» plegada debajo (ver `componentes/DayTrack.md`). |
| La evidencia de las marcas | `EvidenceTally` (el resumen de un día: «Código 3 de 4») y `MarkEvidenceTable` (cada marca, al abrir el día) | Palabras e ícono; el tono advierte solo lo que no cumplió lo que se pedía (ver `componentes/EvidenceTally.md` y `componentes/MarkEvidenceTable.md`). |
| Ícono de una herramienta | `ToolIcon` | El mismo dibujo dondequiera que se nombre la herramienta. |
| Imprimir | `PrintButton` (con `href`), `PosterPage`, `PosterCompany`, `PrintLetterhead` (`components/`); en el servidor `x-print.document`, `x-print.certificate`, `x-print.poster` | Ver «Documentos impresos». |
| Una dirección para escribir a mano | `SlashAddress` | Sin el esquema y en mono; solo se parte después de una diagonal, nunca a media palabra (el cartel y la tableta del QR). |

### Documentos impresos

Lo que sale a papel (expedientes, constancias, reglamento, informe 7.7, reporte y comparación de compensación, contrato,
constancia de vacaciones, expediente de una queja, evidencia del canal y carteles) no se imprime desde la pantalla: tiene su
página impresa propia, una vista Blade en `GET …/print` del mismo permiso que la pantalla, que se abre en otra pestaña y
siempre lleva todo (lo que en pantalla se pliega va abierto, las gráficas en SVG). Marca blanca: la de la empresa, y Humetría
solo como «Hecho con Humetría». El reporte de Asistencia para la autoridad (del centro o de una persona) tiene la suya propia,
carta horizontal con la línea de cada día (`attendance/report-print`), fuera de `x-print.document` pero con las mismas reglas
y su folio `AST-…` de `PrintedDocument`.

- **`PrintButton`**: con `href` es un enlace a la página impresa (`target="_blank"`), con el ícono y el mismo texto; sin
  `href` llama a `window.print()` (solo lo usa el gafete recién emitido de Asistencia, que se imprime desde su diálogo). Se oculta al imprimir.
- **`x-print.document`** (`resources/views/components/print/document.blade.php`): la hoja de todo documento impreso. Carta
  vertical (`landscape` la pone horizontal), encabezado con el logo de la empresa, empresa y asunto, título y subtítulo; a la
  derecha el folio, cuándo se generó y quién (`generatedBy`, nulo si no hay cuenta). En los márgenes, la línea corrida (empresa ·
  asunto · folio) desde la segunda hoja, «Hecho con Humetría» y «Página n de m». Recibe `sheet` de `App\Support\PrintedDocument`:
  la marca, y un folio `PREFIJO-AÑO-XXXXXXXX` que sale de la entrada de bitácora de esa impresión (no hay tabla de folios).
  Ranuras: `styles` (lo propio del documento, antes del acento de la empresa), el cuerpo y `close`, que con `signed` lleva las
  líneas de firma y nunca queda sola en una hoja.
- **`x-print.certificate`**: la constancia de que una norma no aplica a un centro (NOM-037, Ley Silla), sobre `x-print.document`:
  la norma, la empresa con su RFC, el centro, lo declarado, cuándo y por quién, y la línea de firma.
- **`x-print.poster`**: el cartel para colgar (difusión y canal de quejas), una hoja carta sin folio ni firmas: el logo de la
  empresa (o sus iniciales y nombre), el texto grande, el QR con la dirección que se parte solo después de una diagonal, y lo que
  promete. La vista previa en pantalla (`PosterPage` con `PosterCompany`) pone la misma cabecera, con el logo para fondo claro
  aunque la app esté en oscuro: el papel es claro.
- **Reglas:** sin `style=""` (CSP: todo `<style>` y `<script>` lleva el nonce), sin «tú» (el papel habla en impersonal; la
  encuesta y el portal, de usted), montos con «Importes en pesos mexicanos (MXN).», e imprimir va a la bitácora
  (`*_printed`) cuando el documento es un registro; un cartel no lleva folio.

Patrones de pantalla que ya existen y se copian:

- **Panel de inicio** (`pages/dashboard.tsx`): arriba el siguiente paso recomendado (`NextStepCard`, con su botón a la derecha del texto cuando la tarjeta es ancha) y la semana a su lado desde 1240 px (debajo en pantallas menores); luego, a todo lo ancho, lo urgente («Atiende primero») y las rutas de cada norma con su `StageBar`.
- **Encuesta** (`PublicFrame` + `SurveyQuestion`, en `components/campaigns/survey/` y `components/engagement/survey/`): `CompanyMark` y «Confidencial», progreso por sección, instrucción de entrada en un bloque `accent` y 5 opciones verticales de 56 px. En móvil va una pregunta por pantalla; en escritorio, hasta 3 de la misma sección. «Siguiente» es explícito y nunca avanza solo.
- **Escala de riesgo** (`RiskLevel`, y `RiskScale` en `components/results/`).
- **Resultados** (`LevelBar`, `LevelLegend`, `ShareMeter`): primero una frase que dice cuántos quedan en riesgo alto o muy alto y qué dominio pesa más, luego la calificación final como una sola barra con su leyenda, y los dominios, categorías y áreas ordenados del peor al mejor, cada uno como barra; los conteos quedan en una tabla a un clic (en el informe, a la vista). Las preguntas van de la más desfavorable a la menos, con un `ShareMeter` por pregunta. Un grupo bajo el mínimo muestra `ProtectedCell`.
- **Cabecera de reporte** (`ReportHeader`, `components/results/report-header.tsx`): `CompanyMark` y el sello «hecho con humetría», la norma y la guía en `primary`, título, empresa y centro, y la ficha (periodo, cuestionarios, instrumento, elaboró).
- **Informe del numeral 7.7** (`components/results/`): `SectionTabs` con Resumen, Focos, Dominios, Áreas, Informe 7.7 y Anexo, y `PrintButton`; aviso de lo que falta capturar (`risk-medio-bg`, nunca se imprime); resumen ejecutivo (`ReportKpi`, un cuadro por cuestionario y tres hallazgos), los 3 dominios donde actuar primero, la gráfica divergente categoría → dominio (a la izquierda nulo a medio, a la derecha alto o muy alto), las áreas en tres niveles con las protegidas contadas aparte, los ocho incisos del 7.7 y los anexos. Se imprime siempre en claro, con un salto de página antes de Focos, Dominios, Informe 7.7 y Anexo.
- **Humi** (`components/assistant/`): ver `humi/03-ui-spec.md`.

## Accesibilidad

- WCAG 2.x AA en los dos modos. Cada token de color indica su par y su contraste en **Tokens para shadcn/ui**.
- Nunca dependas solo del color: los estados llevan texto, la opción elegida lleva borde de 2 px y peso 500 y el riesgo lleva medidor y etiqueta.
- Formularios con label visible, error enlazado con `aria-describedby` y `aria-invalid`.
- La encuesta funciona con teclado (flechas dentro del grupo, tabulador entre grupos) y con lector de pantalla (`fieldset` + `legend`).
- Respeta `prefers-reduced-motion` y `prefers-color-scheme`. El tema oscuro se activa con la clase `.dark` en `<html>`.
