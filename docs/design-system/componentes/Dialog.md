Ventana modal centrada; equivale a `Dialog`/`AlertDialog` de shadcn (`ConfirmDialog` y `FormDialog` en
`components/humetria/`).

**Cuándo sí:** confirmar una decisión (sobre todo la que no se puede deshacer), destruir algo, o una acción corta de uno
o dos campos sobre algo que ya existe (rechazar, cerrar un caso, compartir, publicar, extender una fecha, registrar un
pago), y un formulario que necesita el ancho de un mapa (la zona de asistencia). La consola y los cobros siguen la misma
regla que el resto (ver «Formularios» en `design-system.md`). Registrar un pago se queda en `FormDialog`.
**Cuándo no:** una acción que se puede deshacer no pregunta antes: ocurre y su aviso ofrece «Deshacer» (`Toast.md`).
Dar de alta o editar un registro con varios campos con una lista detrás va en el panel lateral
(`Sheet.md`), y un formulario con su vista previa al lado (el plan y el traslado de una empresa), en el panel ancho.

**Recibe:** `title` (pregunta concreta), `description` (consecuencia), `footer` (acciones) e `inline` solo para la vista previa.

`FormDialog` sostiene un formulario de uno o dos campos con «Cancelar» y la acción principal al pie, y se cierra cuando
el servidor lo acepta. Con `keepOpen` se queda abierto para mostrar lo que el servidor devolvió (el enlace temporal de
un informe, que se ve una sola vez), y con `cancel` la acción segura dice «Cerrar». Extender la fecha de una evaluación,
compartir el informe de NOM-035 o el reporte de compensación y cambiar la política de vacaciones de un grupo ya lo usan
(`FormDialogArchitectureTest`); elegir en el campo no guarda: lo hace la acción del pie. Cuando lo abre su propio botón, ese botón va en `trigger` (como en
`ConfirmDialog`): al cerrar, el foco vuelve a él y no se pierde en la página. Un `ConfirmDialog` que se abre con `open`
(«¿Descartar los cambios?») devuelve el foco a lo que lo tenía, el campo donde se pulsó Escape. Con `onError` devuelve el foco al campo
que el servidor rechazó, como la contraseña que pide «Eliminar cuenta» (`tone="destructive"`). Con `onAccepted` avisa que el
servidor lo aceptó, antes de cerrarse: así quien lo abrió desde otra ventana vuelve a ella solo si se desistió.

- El título pregunta lo que va a pasar (“¿Cerrar la campaña Planta Apodaca?”) y la descripción dice la consecuencia con datos.
- La acción segura va primero y en `outline`; la destructiva, a la derecha.
- Un `FormDialog` con cambios pregunta «¿Descartar los cambios?» antes de cerrarse, como `FormSheet` (`Sheet.md`); y como
  él, se queda abierto con lo escrito si el servidor lo rechaza con su motivo en un aviso de error.
- Fondo `popover`, radio `radius-xl`, `shadow-float`, velo oscuro al 48 % con la página desenfocada 4 px detrás (`backdrop-blur-[4px]`). Título en 20/28 y 600. El botón de
  cerrar, a 8 px del borde, redondea 6 px (14 − 1 − 8).
- Las acciones van en una franja a todo lo ancho (`DialogFooter`), sobre `muted` y bajo un divisor. En el celular la franja
  queda fija al ras del borde inferior del diálogo.
- Entra con un desvanecido y desde `scale(0.96)` en 200 ms; sale en 150 ms. Se abre centrado, pero **nace de su botón**:
  empieza 10 px hacia el lado de lo que lo abrió y sale hacia allá (`lib/dialog-origin.ts`). «Lanzar e invitar» es el único
  botón que se transforma en su diálogo (View Transitions). Con movimiento reducido solo se desvanece.
