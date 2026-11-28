Ventana modal centrada; equivale a `Dialog`/`AlertDialog` de shadcn (`ConfirmDialog` y `FormDialog` en
`components/humetria/`).

**Cuándo sí:** confirmar una decisión (sobre todo la que no se puede deshacer), destruir algo, o una acción corta de uno
o dos campos sobre algo que ya existe (rechazar, cerrar un caso, compartir, publicar, extender una fecha, registrar un
pago), y un formulario que necesita el ancho de un mapa (la zona de asistencia). La consola y los cobros siguen la misma
regla que el resto (ver «Formularios» en `design-system.md`). Registrar un pago se queda en `FormDialog`. El diálogo
ancho con vista previa de la suscripción y del traslado de una empresa (`billing/subscription-dialog`,
`billing/transfer-company-dialog`) queda a cargo del rediseño de la consola (rama `claude/admin-console-design-ux-48fa74`),
decidido por el dueño el 2026-11-27: esta regla no lo toca hasta entonces.
**Cuándo no:** dar de alta o editar un registro con varios campos con una lista detrás va en el panel lateral
(`Sheet.md`).

**Recibe:** `title` (pregunta concreta), `description` (consecuencia), `footer` (acciones) e `inline` solo para la vista previa.

`FormDialog` sostiene un formulario de uno o dos campos con «Cancelar» y la acción principal al pie, y se cierra cuando
el servidor lo acepta. Con `keepOpen` se queda abierto para mostrar lo que el servidor devolvió (el enlace temporal de
un informe, que se ve una sola vez), y con `cancel` la acción segura dice «Cerrar». Extender la fecha de una evaluación,
compartir el informe de NOM-035 o el reporte de compensación y cambiar la política de vacaciones de un grupo ya lo usan
(`FormDialogArchitectureTest`); elegir en el campo no guarda: lo hace la acción del pie. Cuando lo abre su propio botón, ese botón va en `trigger` (como en
`ConfirmDialog`): al cerrar, el foco vuelve a él y no se pierde en la página. Con `onError` devuelve el foco al campo
que el servidor rechazó, como la contraseña que pide «Eliminar cuenta» (`tone="destructive"`).

- El título pregunta lo que va a pasar (“¿Cerrar la campaña Planta Apodaca?”) y la descripción dice la consecuencia con datos.
- La acción segura va primero y en `outline`; la destructiva, a la derecha.
- Fondo `popover`, radio `radius-xl`, `shadow-float`, velo oscuro al 48 %. Título en 20/28 y 600.
- Las acciones van en una franja a todo lo ancho (`DialogFooter`), sobre `muted` y bajo un divisor.
- Entra con un desvanecido y desde `scale(0.96)` en 200 ms; sale en 150 ms. Se abre centrado, no desde su botón.
