Panel lateral derecho para dar de alta o editar un registro sin perder de vista la lista; es `FormSheet`
(`components/humetria/form-sheet.tsx`), sobre `Sheet` de shadcn.

**Cuándo:** alta o edición de un registro con varios campos, y hay una lista detrás → panel lateral derecho.
Confirmar, destruir o una acción de uno o dos campos → modal centrado (`Dialog.md`).

**Recibe:** `title`, `description`, `form` (el `.form()` de Wayfinder), `submit` (el verbo de la acción),
`trigger` opcional (un `SheetTrigger`) y los campos como `children(errors)`.

- Un solo panel: fondo `popover`, a todo lo ancho en el celular (`w-full`) y de 520 px desde la tableta, separado
  8 px del borde, con radio `radius-xl` y `shadow-float`; su X, a 4 px del borde, redondea 14 − 4 = 10 (`rounded-lg`,
  por `data-sheet-close`). No se copia su clase en otro archivo: se usa `FormSheet`.
- Entra en 300 ms y sale en 200 con la curva de cajón (`ease-drawer`); `Sheet` ya trae `shadow-float` en todos los
  anchos y su botón de cerrar lleva el foco del sistema (`outline` sólido de 2 px con 2 px de separación, solo con
  teclado).
- Encabezado con título en 18/26 y descripción bajo un divisor; los campos se desplazan dentro del panel; el pie
  (Cancelar en `outline` y la acción) queda fijo abajo, bajo un divisor.
- Se cierra cuando el servidor acepta el formulario y la página conserva su scroll; con errores se queda abierto.
- El foco entra al panel al abrirlo, `Escape` lo cierra y el foco regresa al botón que lo abrió.
- **Con cambios, pregunta antes de cerrar:** `Escape`, el clic afuera, la X o «Cancelar» abren «¿Descartar los cambios?»
  (`DiscardChangesDialog`) con «Seguir editando» en `outline` y con el foco, y «Descartar»; sin cambios cierra directo.
  «Cambios» es lo que el formulario mandaría frente a lo que tenía al abrirse, así que cuenta también un `Combobox` o un
  `DatePicker`, que no avisan al escribir (`hooks/use-discard-guard.ts`). `FormDialog` hace lo mismo.
- Lo usan: empleados, compensación, acciones e hileras del programa de intervención, centros de trabajo, días
  festivos y tipos de permiso, compromisos y pulso de clima, y los registros de teletrabajo. Una prueba
  (`tests/Unit/FormSheetArchitectureTest.php`) impide que esos formularios regresen a un diálogo.
- **Se quedan como modal:** la zona de asistencia (su mapa necesita el ancho del modal), todo `ConfirmDialog` y las
  acciones cortas sobre algo que ya existe (rechazar, cerrar, compartir, publicar, extender, registrar un pago, ajustar
  un saldo…).
- La consola y los cobros siguen la misma regla (desde el 2026-11-25): sus altas de varios campos que hoy son
  diálogo (empresa, cuenta, cargo…) se mueven a este panel en la auditoría. Ver «Formularios» en `design-system.md`.
