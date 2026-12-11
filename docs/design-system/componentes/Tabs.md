Pestañas para alternar vistas del mismo contexto. En la app no hay un `Tabs` de shadcn: se usan estas dos piezas.

- **`CountTabs`** (`components/humetria/count-tabs.tsx`): las vistas de una lista con su conteo («Pendientes 42 ·
  Contestaron 18 · Todas 60»). Con `tabs`, cada pestaña es un enlace: la vista vive en la URL y el servidor pagina. Es la
  que se usa casi siempre. Con `views` (`{ key, label, count }`), `selected`, `onSelect` e `id`, las vistas cambian dentro
  de la página sin dirección (los cortes de la participación de clima, las partes del expediente de vacaciones): una
  `tablist` cuyas flechas, Inicio y Fin la recorren, con solo la pestaña abierta en el orden del tabulador, y la vista
  abierta como `children` dentro de su `tabpanel` (`aria-controls` y `aria-labelledby`). La misma pista, el mismo
  contador; ninguna página la rehace (`DesignSystemReuseTest`).
- **`PageTabs`** (`components/humetria/page-tabs.tsx`): las páginas de una herramienta del menú (NOM-037: Centros,
  Accidentes, Documentos, Política, Ajustes). No se pone a mano: `PageHeader` la dibuja como su última fila cuando la
  herramienta de la página tiene dos páginas o más (`lib/page-tabs.ts`), el título pasa a ser la herramienta y la miga
  queda en «Grupo › Herramienta». Cada pestaña es un enlace de 44 px, 14 px; la activa va en 500, `foreground` y con
  `aria-current="page"`, y su línea de 2 px en `primary` es una ficha que se desliza con `glide`. Sin límite de 4: si no
  caben, se desliza de lado con `scroll-fade-x`.
- **`SectionTabs`** (`components/humetria/section-tabs.tsx`): las partes de un reporte largo, fijas arriba mientras se
  lee; la parte en pantalla va subrayada y las acciones a la derecha.

- La pestaña activa es una pastilla `card` sobre la pista `muted` (38 px de alto a la vista, 3 px de relleno), sin color de acento. Su área táctil se extiende a 44 px (`touch-hit`). La pastilla es una ficha aparte que se desliza a la pestaña elegida con el resorte `glide`, aunque la página sea la misma; el contenido cambia en seco. En `SectionTabs`, la línea `primary` bajo la parte que se lee hace lo mismo.
  La pista mide 10 px de radio y la pestaña 6 (10 − 1 de borde − 3 de relleno), para que el hueco de la esquina mida
  lo mismo que el de los lados.
  La flecha de «Otros filtros» lleva `-me-1`, como la de `Select`.
- Si las pestañas de enlace no caben, la pista se desliza de lado y se desvanece en la orilla donde siguen más
  (`scroll-fade-x` con `useTabTrack`); abierta en una pestaña que queda fuera (un enlace a `?tool=…`), la pista la
  trae a la vista sin mover la página.
- Muestra el conteo cuando ayuda a decidir (“Activas 3”), de `counterClass` con la forma de `countPill`: con una cifra un círculo de 20 × 20; con dos o tres, una píldora (`pill-5 pill-pad-1.75`) que suma la franja de su curva y no se aprieta.
- Máximo 4 pestañas en `CountTabs`; si son páginas, es navegación y van en `PageTabs`.
