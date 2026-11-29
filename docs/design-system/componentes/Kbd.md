Una tecla del teclado (`components/humetria/kbd.tsx`): ⌘K, ⌘B, Esc, Enter y las flechas de la paleta.

**Recibe:** el texto o el ícono de la tecla, `tone` (`muted` por omisión; `inverse` sobre un tooltip, que es `foreground`)
y `className` solo para dónde va (un margen, oculta en el celular), nunca para su aspecto.

- 20 px de alto y de ancho mínimo, radio `mark` (3 px, una marca de menos de 16 px), borde `input`, fondo `muted` y texto
  `muted-foreground` en `caption`; un ícono de Lucide a 12 px.
- Solo muestra qué hace el teclado: donde repite el nombre de la acción, quien la usa la oculta al lector de pantalla.
- La paleta (`CommandPalette.md`), su búsqueda, su resultado activo y la barra superior la usan; nadie más escribe un
  `<kbd>` (`DesignSystemReuseTest`).
