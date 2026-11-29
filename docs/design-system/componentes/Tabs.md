Pestañas para alternar vistas del mismo contexto. En la app no hay un `Tabs` de shadcn: se usan estas dos piezas.

- **`CountTabs`** (`components/humetria/count-tabs.tsx`): las vistas de una lista con su conteo («Pendientes 42 ·
  Contestaron 18 · Todas 60»). Cada pestaña es un enlace: la vista vive en la URL y el servidor pagina. Es la que se usa
  casi siempre.
- **`SectionTabs`** (`components/humetria/section-tabs.tsx`): las partes de un reporte largo, fijas arriba mientras se
  lee; la parte en pantalla va subrayada y las acciones a la derecha.

- La pestaña activa es una pastilla `card` sobre la pista `muted` (38 px de alto, 3 px de relleno), sin color de acento. La pastilla es una ficha aparte que se desliza a la pestaña elegida con el resorte `glide`, aunque la página sea la misma; el contenido cambia en seco. En `SectionTabs`, la línea `primary` bajo la parte que se lee hace lo mismo.
  La pista mide 10 px de radio y la pestaña 6 (10 − 1 de borde − 3 de relleno), para que el hueco de la esquina mida
  lo mismo que el de los lados.
  La flecha de «Otros filtros» lleva `-me-1`, como la de `Select`.
- Muestra el conteo cuando ayuda a decidir (“Activas 3”). El conteo mide 20 px de alto, en `caption` con cifras tabulares, y toma su forma de `countPill` (`lib/count-pill.ts`): con una cifra es un círculo de 20 × 20; con dos o tres, una píldora (`pill-5 pill-pad-1.75`) que suma la franja de su curva y no se aprieta.
- Máximo 4 pestañas; si son más, es navegación y va en el `Sidebar`.
