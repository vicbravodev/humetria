Panel lateral derecho para dar de alta o editar un registro sin perder de vista la lista; es `FormSheet`
(`components/humetria/form-sheet.tsx`), sobre `Sheet` de shadcn.

**Cuándo:** alta o edición de un registro con varios campos, y hay una lista detrás → panel lateral derecho. Un alta
nunca va incrustada como tarjeta bajo la lista: la abre su botón en el encabezado y, si la lista está vacía, el mismo
botón en el `EmptyState`. Un formulario largo que termina algo (el fin del teletrabajo) también va aquí, con
`tone="destructive"`. Confirmar o destruir sin campos, o una acción de uno o dos campos → modal centrado (`Dialog.md`).

**Recibe:** `title`, `description`, `form` (el `.form()` de Wayfinder), `submit` (el verbo de la acción),
`trigger` opcional (un `SheetTrigger`), `tone` opcional (`destructive` pinta la acción en rojo, como en `FormDialog`),
`onSuccess` opcional (lo que además pasa cuando el servidor acepta, después de cerrar: dejar sin elegir el tipo de
documento, limpiar la selección de la lista) y los campos como `children(errors)`. Un registro que se edita desde un enlace (`?edit=`) abre su propio panel sin
`trigger`, ya abierto; el botón del encabezado siempre da de alta uno nuevo.

- Un solo panel: fondo `popover`, a todo lo ancho en el celular (`w-full`) y de 520 px desde la tableta, separado
  8 px del borde, con radio `radius-xl` y `shadow-float`. No se copia su clase en otro archivo: se usa `FormSheet`.
- Encabezado con título en 18/26 y descripción bajo un divisor; los campos se desplazan dentro del panel; el pie
  (Cancelar en `outline` y la acción) queda fijo abajo, bajo un divisor. Los campos pueden ir en secciones
  (`SettingRow`): la primera pierde su divisor de arriba.
- Se cierra cuando el servidor acepta el formulario y la página conserva su scroll; con errores se queda abierto.
- El foco entra al panel al abrirlo, `Escape` lo cierra y el foco regresa al botón que lo abrió.
- Lo usan: empleados, compensación, acciones e hileras del programa de intervención, centros de trabajo, días
  festivos y tipos de permiso, compromisos y pulso de clima, los registros de teletrabajo, sus documentos, el fin del
  teletrabajo, los acuses en papel y las visitas y comprobaciones de la Comisión; en Ley Silla, asientos, documentos,
  la declaración del centro, medidas, acuerdos de pausas y el lanzamiento de la encuesta; y «Cómo se atiende» del
  canal de quejas. Una prueba (`tests/Unit/FormSheetArchitectureTest.php`) impide que esos formularios regresen a un
  diálogo.
- **Se quedan como modal:** la zona de asistencia (su mapa necesita el ancho del modal), todo `ConfirmDialog` y las
  acciones cortas sobre algo que ya existe (rechazar, cerrar, compartir, publicar, extender, registrar un pago, ajustar
  un saldo…), salvo el fin del teletrabajo, que tiene varios campos.
- La consola y los cobros siguen la misma regla (desde el 2026-11-25): la empresa, su marca, la cuenta y el cargo ya
  abren en este panel. Ver «Formularios» en `design-system.md`.
