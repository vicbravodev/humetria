Íconos de trazo para la interfaz, con el mismo lenguaje que Lucide, el set por defecto de shadcn.

En la app no hay un componente `Icon`: se importa de `lucide-react`. Para el ícono propio de cada herramienta usa `ToolIcon` (`components/humetria/tool-icon.tsx`).

Tamaño: 16 px dentro de un botón o de un elemento de menú (`Button` y `DropdownMenu` lo ponen solos cuando el ícono no trae su `size-*`), 20 px en la navegación, 24 px en vistas sueltas.

- Trazo de 1.75 px con remates redondos, como el símbolo de Humetría, a cualquier tamaño: `app.css` hace que el trazo
  de Lucide no escale con el ícono (`vector-effect: non-scaling-stroke`) y cambia su 2 por defecto a 1.75 px.
- Un `strokeWidth` explícito es en píxeles reales. Solo lo lleva una palomita que debe pesar más que el texto (5 px a
  40, 2.75 a 26, 2.5 a 24, 2.25 a 18); una de 1.75 o menos usa el trazo por defecto.
- Siempre acompañados de texto, salvo botones de ícono con `aria-label`.
