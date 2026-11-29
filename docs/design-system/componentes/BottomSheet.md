# BottomSheet

La hoja que sube desde abajo en el portal de la persona trabajadora cuando una tarea pide datos (pedir días, corregir una
marca, «No estoy de acuerdo», marcar sin internet). Es `BottomSheet` (`components/humetria/bottom-sheet.tsx`); en el
celular la pinta `PhoneSheet` (`components/humetria/phone-sheet.tsx`), sobre `Sheet` de shadcn y el arrastre de Motion.
Decisión del dueño (2026-11-28): propia, con Motion; Vaul está sin mantenimiento.

**Cuándo:** solo en el portal (`/me/{slug}`), para lo que se pide sobre la página. En el panel de RH no: ahí van
`FormSheet` (panel lateral) o un diálogo.

**Recibe:** `open`, `onOpenChange`, `title`, `description` y el formulario como `children`.

- **Celular (< 768 px):** hoja desde abajo, fondo `popover`, radio superior `rounded-t-2xl` (su X, a 4 px, redondea 16 − 4 = 12), hasta 92 % de la altura.
  Arriba un asa de 40 × 4 px y el encabezado, con el título «Title» del diálogo (600, 20/28); el contenido se desplaza debajo y respeta la zona segura inferior
  (`env(safe-area-inset-bottom)`).
- **Se jala para cerrar** desde el asa o el encabezado, nunca desde el formulario (así el formulario se desplaza sin
  pelear con el arrastre). Cierra si baja un cuarto de su altura, o 120 px si eso llega antes, o con un golpe hacia
  abajo (≥ 500 px/s; `lib/bottom-sheet.ts`); si se suelta antes, regresa con `glide`, sin rebote. Hacia arriba no se
  mueve.
- Entra en 300 ms y sale en 200 con `ease-drawer`, como todo `Sheet`. El arrastre va en una capa interna: cada capa
  tiene un solo `transform`.
- **Accesible:** es un diálogo de Radix con `aria-modal="true"`: el foco entra y queda dentro, `Escape` y el velo la
  cierran, y el foco regresa al botón que la abrió. La X sigue ahí para quien no arrastra.
- **Con cambios, pregunta antes de cerrar:** si lo que mandaría su formulario cambió desde que se abrió, jalarla, `Escape`,
  la X o el velo abren «¿Descartar los cambios?» (`DiscardChangesDialog`, de usted: «Lo que escribió se pierde si cierra
  ahora.»), con «Seguir editando» y «Descartar». La hoja jalada regresa con `glide` bajo la pregunta. Sin cambios, o sin
  formulario (marcar sin internet), cierra directo. «Cancelar» pregunta en «Pedir días» (es un `SheetClose`); en la
  corrección y en «No estoy de acuerdo» cierra directo.
- **Movimiento reducido:** no se arrastra; se cierra con la X, `Escape` o el velo, y solo se desvanece.
- **Tableta y computadora:** el mismo contenido en un `Dialog` centrado, sin asa.
- **Abierta no cambia de forma:** hoja o diálogo se decide al abrir y se queda así mientras esté abierta; girar el
  teléfono o ensanchar la ventana no la vuelve a montar ni borra lo escrito.
- Lo usan `leave/request-sheet.tsx`, `attendance/correction-sheet.tsx`, `attendance/week-dispute-sheet.tsx` y
  `attendance/punch-offline-sheet.tsx`. `MotionGrammarTest` impide otra hoja desde abajo en el portal.
