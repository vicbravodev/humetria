Lista desplegable de opciones; en la app usa el `Select` de shadcn (Radix) con estos mismos estilos, y el `<select>` nativo en la encuesta móvil.

**Recibe:** `options` (`{value, label}`), `placeholder` y las props nativas.

- Mismo alto, borde y foco que `Input`.
- Más de 7 opciones o búsqueda: usa `Combobox` (`components/humetria/combobox.tsx`).
- El menú abierto usa `popover` y `shadow-float`, crece desde el control (200 ms al abrir, 100 ms al cerrar) y la flecha gira media vuelta.
- Opciones de 40 px en texto `body`; la elegida va en 500 con palomita en `primary`.
- La flecha lleva `-me-1`: el dibujo del chevron deja 4 px vacíos en su caja y sin ese ajuste queda 3 px más
  adentro que el texto del otro lado.
- La lista mide 10 px de radio con 4 de relleno y la opción 6 (10 − 1 − 4 = 5, el paso más cercano).
- Lo usan, entre otras, el filtro por área (`AreaFilter`), el rol de una persona con acceso (`tenancy/member-role-select`), la vigencia de un enlace compartido (`compensation/share-dialog`, `results/share-dialog`), el motivo de una baja (`organization/departure-fields`) y la categoría de una queja (`complaints-public/story-category-field`). La referencia visual es esa pantalla de la app, no un diseño aparte.
