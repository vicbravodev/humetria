Aviso breve que confirma una acción o informa un fallo; equivale a `Sonner` en shadcn.

**Recibe:** `variant` (`default` o `error`), `title`, `description` y, si la acción se puede deshacer, `undo` (la dirección
que la deshace, armada en el servidor: el `toast` del flash de Inertia la lleva y `lib/flash-toast.ts` la convierte).

- Confirma con el resultado (“Recordatorio enviado · llegará a 44 personas”), no con “¡Éxito!”.
- Los errores se quedan hasta que la persona los cierra; las confirmaciones desaparecen a los 5 s.
- Esquina inferior derecha en escritorio y abajo al centro en móvil.
- Lo que ya dice una ventana que se abre con el resultado no lleva además un aviso: en el celular el aviso le taparía el
  título (el gafete recién emitido de Asistencia sale solo en su ventana).
- **Deshacer:** una acción reversible (descartar un borrador de Difusión) ocurre al instante, sin diálogo, y su aviso dice
  lo que pasó («Borrador descartado.») con el botón «Deshacer». Ese aviso se queda 8 s, para alcanzar el botón con el
  teclado (Tab, o Alt+T de Sonner). El botón es un `<button>` real, de 32 px con 44 de toque (un `::before` invisible, como
  `Button sm`), con el acento `primary`, el radio `--radius-md`, el texto `--text-sm` y el anillo de foco de `Button`
  (`app.css`); el aviso se anuncia en la región `aria-live` de Sonner. «Deshacer» hace `POST` a `undo` y el
  aviso siguiente confirma («Borrador recuperado.»); si el servidor no puede (ya hay otro borrador), un aviso de error
  dice por qué. Lo irreversible no lleva «Deshacer»: va detrás de un `ConfirmDialog` (`Dialog.md`).
