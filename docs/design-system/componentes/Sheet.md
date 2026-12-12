Panel lateral derecho para dar de alta o editar un registro sin perder de vista la lista; es `FormSheet`
(`components/humetria/form-sheet.tsx`), sobre `Sheet` de shadcn.

**Cuándo:** alta o edición de un registro con varios campos, y hay una lista detrás → panel lateral derecho. Un alta
nunca va incrustada como tarjeta bajo la lista: la abre su botón en el encabezado y, si la lista está vacía, el mismo
botón en el `EmptyState`. Un formulario largo que termina algo (el fin del teletrabajo) también va aquí, con
`tone="destructive"`. Confirmar o destruir sin campos, o una acción de uno o dos campos → modal centrado (`Dialog.md`).

**Recibe:** `title`, `description`, `form` (el `.form()` de Wayfinder), `submit` (el verbo de la acción),
`trigger` opcional (un `SheetTrigger`), `wide` opcional (el panel ancho, abajo), `tone` opcional (`destructive` pinta la acción en rojo, como en `FormDialog`),
`onSuccess` opcional (lo que además pasa cuando el servidor acepta, después de cerrar: dejar sin elegir el tipo de
documento, limpiar la selección de la lista) y los campos como `children(errors)`. Un registro que se edita desde un enlace (`?edit=`) abre su propio panel sin
`trigger`, ya abierto; el botón del encabezado siempre da de alta uno nuevo.

- Un solo panel: fondo `popover`, a todo lo ancho en el celular (`w-full`) y de 520 px desde la tableta, separado
  8 px del borde, con radio `radius-xl` y `shadow-float`, sobre un velo oscuro con la página desenfocada 4 px (`backdrop-blur-[4px]`); su X, a 4 px del borde, redondea 14 − 4 = 10 (`rounded-lg`,
  por `data-sheet-close`). No se copia su clase en otro archivo: se usa `FormSheet`.
- Entra en 300 ms y sale en 200 (`duration-slow`, `duration-base`) con la curva de cajón (`ease-drawer`); su botón de
  cerrar lleva el foco del sistema (`outline` sólido de 2 px con 2 px de separación, solo con teclado).
- **Ancho** (`wide`): un formulario con su vista previa al lado, lo que costaría o lo que haría antes de guardarlo (el
  plan y el traslado de una empresa en los cobros). Mide 880 px desde 1024 px, con los campos y la vista previa en una
  columna de 300 px (`lg:grid-cols-[minmax(0,1fr)_300px]`); abajo de 1024 px es el panel de siempre y la vista previa va
  bajo los campos. La vista previa es un bloque interno sobre `muted` con su título en `card-title`. Lo fija
  `FormSheetArchitectureTest`.
- Encabezado con título en `h2` (24/32, `text-2xl`) y descripción bajo un divisor; los campos se desplazan dentro del panel; el pie
  (Cancelar en `outline` y la acción) queda fijo abajo, bajo un divisor. `secondary` opcional pone al inicio del pie una
  segunda salida que no manda el formulario: «Rechazar» al revisar una solicitud de alta. Los campos pueden ir en secciones
  (`SettingRow`): la primera pierde su divisor de arriba.
- Se cierra cuando el servidor acepta el formulario y la página conserva su scroll; con errores se queda abierto. También
  se queda abierto, con lo escrito, si el servidor lo rechaza con su motivo en un aviso de error (nadie decide sobre su
  propio registro de asistencia, criterio 5.4 de jornada; `refused` de `lib/flash-toast.ts`).
- El foco entra al panel al abrirlo, `Escape` lo cierra y el foco regresa al botón que lo abrió.
- **Con cambios, pregunta antes de cerrar:** `Escape`, el clic afuera, la X o «Cancelar» abren «¿Descartar los cambios?»
  (`DiscardChangesDialog`) con «Seguir editando» en `outline` y con el foco, y «Descartar»; sin cambios cierra directo.
  «Cambios» es lo que el formulario mandaría frente a lo que tenía al abrirse, así que cuenta también un `Combobox` o un
  `DatePicker`, que no avisan al escribir (`hooks/use-discard-guard.ts`). `FormDialog` hace lo mismo.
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
  abren en este panel, y el plan y el traslado de una empresa en el panel ancho. Ver «Formularios» en `design-system.md`.

## Hoja desde abajo del portal (`BottomSheet`)

En el portal (celular primero) los datos que pide una tarea suben en una hoja desde abajo, nunca en un diálogo
centrado: `BottomSheet` (`components/humetria/bottom-sheet.tsx`), sobre `Sheet` de shadcn con `side="bottom"`.

**Recibe:** `title`, `description`, `open` y `onOpenChange`, `trigger` opcional (un `SheetTrigger`) y los campos como
`children`.

- A todo lo ancho, pegada abajo, con radio `rounded-t-xl` (`radius-xl`, 14 px, el mayor de la escala), fondo `popover` y alto máximo de 92 dvh; lo que no cabe se
  desplaza dentro de la hoja.
- Título en 24 px y descripción en 16 px; las etiquetas de los campos también en 16 px, el tamaño del portal. La acción
  ocupa el ancho y mide 48 px (`h-12`), por arriba de los 44 px del área táctil.
- Se cierra cuando el servidor acepta el formulario; con errores se queda abierta. `Escape` y la ✕ la cierran.
- La usan los avisos por escrito de NOM-037 (`telework/portal/portal-notice-dialog.tsx`), la corrección de una marca
  (`correction-sheet`), «No estoy de acuerdo» con la semana (`week-dispute-sheet`), la marca sin internet
  (`punch-offline-sheet`) y «Pedir días» (`request-sheet`). Una hoja desde abajo de otro archivo es una copia
  (`DesignSystemReuseTest`), salvo la decisión de una solicitud de vacaciones en el celular del panel
  (`leave/requests-workspace`): no es una tarea del portal y su `DecisionPanel` trae su propio título en los tamaños del
  panel.
