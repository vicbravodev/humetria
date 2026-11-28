Pestañas para alternar vistas del mismo contexto. En la app no hay un `Tabs` de shadcn: se usan estas dos piezas.

- **`CountTabs`** (`components/humetria/count-tabs.tsx`): las vistas de una lista con su conteo («Pendientes 42 ·
  Contestaron 18 · Todas 60»). Con `tabs`, cada pestaña es un enlace: la vista vive en la URL y el servidor pagina. Es la
  que se usa casi siempre. Con `views` (`{ key, label, count }`), `selected`, `onSelect` e `id`, las vistas cambian dentro
  de la página sin dirección (los cortes de la participación de clima, las partes del expediente de vacaciones): una
  `tablist` cuyas flechas, Inicio y Fin la recorren, con solo la pestaña abierta en el orden del tabulador, y la vista
  abierta como `children` dentro de su `tabpanel` (`aria-controls` y `aria-labelledby`). La misma pista, el mismo
  contador; ninguna página la rehace (`DesignSystemReuseTest`).
- **`SectionTabs`** (`components/humetria/section-tabs.tsx`): las partes de un reporte largo, fijas arriba mientras se
  lee; la parte en pantalla va subrayada y las acciones a la derecha.

- La pestaña activa es una pastilla `card` sobre la pista `muted` (38 px de alto a la vista, 3 px de relleno), sin color de acento. Su área táctil se extiende a 44 px (`touch-hit`).
- Muestra el conteo cuando ayuda a decidir (“Activas 3”).
- Máximo 4 pestañas; si son más, es navegación y va en el `Sidebar`.
