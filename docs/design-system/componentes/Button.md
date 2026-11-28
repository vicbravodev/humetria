Botón de acción; mapea 1:1 al `Button` de shadcn/ui con las variantes `default`, `secondary`, `outline`, `ghost`, `destructive` y `link`.

**Recibe:** `variant`, `size` (`default` 44 px · `sm` 36 px visibles con área táctil de 44 px · `lg` 52 px · `icon` 44×44), `asChild` para que un enlace se vea como botón y `children` (el ícono de `lucide-react` y el texto en verbo + objeto). Ancho completo con `w-full`.

- Un solo `default` (primario) por vista o tarjeta. Las demás acciones van en `outline` o `ghost`.
- `destructive` solo para eliminar o cerrar algo que no se puede deshacer, y siempre detrás de un `Dialog`. Su texto usa `on-destructive` (blanco en claro, `#0F1716` en oscuro): en shadcn cambia `text-white` por `text-on-destructive` en la variante.
- `outline` usa el borde `input` (≥ 3:1), no `border`.
- Botón de solo ícono: siempre con `aria-label`.
- Nada de sombras ni degradados; en `default` y `destructive` el hover aclara el fondo un 7 % (`brightness-[1.07]`).
- Con ícono, solo el lado del ícono reduce su padding (`has-[>svg:first-child]:ps-*`, `has-[>svg:last-child]:pe-*`): el ícono
  puede ir al inicio o al final y el lado del texto conserva el suyo. El ícono va como hijo directo, sin envolverlo.
