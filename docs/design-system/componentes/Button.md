Botón de acción; mapea 1:1 al `Button` de shadcn/ui con las variantes `default`, `secondary`, `outline`, `ghost`, `destructive` y `link`.

**Recibe:** `variant`, `size` (`default` 44 px · `sm` 36 px visibles con área táctil de 44 px · `lg` 52 px · `icon` 44×44), `asChild` para que un enlace se vea como botón y `children` (el ícono de `lucide-react` y el texto en verbo + objeto). Ancho completo con `w-full`.

- Un solo `default` (primario) por vista o tarjeta. Las demás acciones van en `outline` o `ghost`.
- `destructive` solo para eliminar o cerrar algo que no se puede deshacer, y siempre detrás de un `Dialog`. Su texto usa `on-destructive` (blanco en claro, `#0F1716` en oscuro): en shadcn cambia `text-white` por `text-on-destructive` en la variante.
- `outline` usa el borde `input` (≥ 3:1), no `border`.
- Botón de solo ícono: siempre con `aria-label`.
- Nada de sombras ni degradados; en `default` y `destructive` el hover aclara el fondo un 7 % (`brightness-[1.07]`).
- Con ícono, solo el lado del ícono reduce su padding (`has-[>svg:first-child]:ps-*`, `has-[>svg:last-child]:pe-*`): el ícono
  puede ir al inicio o al final y el lado del texto conserva el suyo. El ícono va como hijo directo, sin envolverlo. Mide 16 px en `default` y `sm` y 20 px en `lg`;
  un `size-*` propio del ícono manda sobre ambos.
- Un botón en píldora (los del encabezado del sitio público) no escribe `rounded-full px-*`: lleva `pill-{alto}` y
  `pill-pad-{n}` (`pill-9 pill-pad-4 max-sm:pill-11`), que en `cn` reemplazan su `h-*`, `rounded-md` y `px-*`.
- Mientras guarda, `loading`: el botón queda con `aria-disabled` y `aria-busy` (no `disabled`: conserva el foco si se
  activó con el teclado y no se atenúa al 50 %), un clic o Enter en un campo no manda nada, el spinner gira encima, pleno, y el contenido sigue en
  su lugar, transparente, así el botón no cambia de ancho ni mueve a sus vecinos, y su texto sigue siendo su nombre para un
  lector de pantalla. Nunca escribas `{processing && <Spinner />}` dentro de un `Button`. Con `asChild` `loading` no aplica: un `Slot`
  pinta un solo hijo y no tiene dónde poner el spinner; un enlace no carga.
- Guardado en su lugar, `done` (el `recentlySuccessful` del formulario, 1 s): una palomita encima (16 px en `default` y `sm`, 20 en `lg`,
  como sus íconos), del mismo ancho, solo
  visual; el aviso del servidor dice qué se guardó. Solo en formularios que se quedan en pantalla, no en `FormSheet` ni
  `FormDialog`, que se cierran.
