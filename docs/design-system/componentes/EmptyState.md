Lo que muestra una lista antes de tener contenido (`components/humetria/empty-state.tsx`).

**Recibe:** `icon` (Lucide), `title`, el texto de qué hará que aparezca algo, `steps` opcional y `action` opcional (el botón al siguiente paso; ver abajo cuándo es obligatorio).

- Caja `card` con borde punteado y radio `radius-xl`; ícono de 24 px en `primary` dentro de un cuadro `accent` de 48 px; título en 20/28 y 600; texto en `muted-foreground`, máximo 28 rem.
- El texto dice qué acción llena la lista (“Cuando des de alta una empresa…”), nunca solo “No hay nada”.
- Con `steps` (`{ title, body }[]`), una herramienta que empieza vacía muestra los pasos a lo primero como lista
  numerada, cada número en el círculo de `StepNumber`, en tres columnas desde `sm` (clima, vacaciones). No se copia la
  caja punteada en otro archivo (`DesignSystemReuseTest`).

### La acción (`action`)

Lo que quien mira puede hacer para que la lista tenga algo, en tres casos:

- **Vacío por un filtro o una búsqueda:** «Quitar filtros» o «Quitar la búsqueda», un enlace a la misma vista sin ellos y
  en su primera página: `ClearFiltersAction` (`components/humetria/clear-filters-action.tsx`), con las llaves que quita
  (`q` por omisión).
- **Vacío con alta posible:** el mismo botón del encabezado que da de alta (abre el mismo `FormSheet` o la misma
  página), detrás del permiso de quien puede darla.
- **Vacío de espera o terminado,** donde quien mira no puede hacer nada (lo llena otra persona, otra página o el
  tiempo): sin acción; el texto dice qué lo llenará. Cada uno se nombra con su razón en
  `tests/Unit/EmptyStateNextStepTest.php`, que además exige que todo `EmptyState` de la app tenga su acción o esté
  nombrado ahí.

  En NOM-037 y Ley Silla son de espera: «Todo al día» y «Nada te espera» de lo que revisa la Comisión (su bandeja y las
  listas por revisar), los avisos que manda la persona desde su portal, quién falta de confirmar un documento, quién
  llega a una capacitación (sale del padrón) y los reportes de asientos dañados (salen del portal). Las personas que
  evaluar de Ley Silla llegan al asignarlas en cada puesto, y la Comisión sin registrar solo espera para quien no la
  gestiona. Sin centros de trabajo no es de espera: lleva a Centros de trabajo, como en NOM-035.

  En NOM-035, clima y difusión son de espera: los tamizajes de la Guía I (alguien aparece solo cuando la contesta y lo
  necesita), los compromisos de clima que la persona lee en su portal (los escribe la empresa) y, en los acuses de una
  política, «Nadie tiene pendiente confirmar» y «Aún nadie confirma» (cada persona confirma desde su enlace). «Aún no hay
  a quién pedirle que la lea» no es de espera: lleva a Empleados, para registrar a las personas en sus centros.

  En vacaciones, compensación, asistencia e intervenciones son de espera: los días que la persona aún no tiene en su
  portal (se otorgan en su aniversario, no se piden), quién falta hoy o esta semana, una vista de saldos sin nadie
  (nadie debe días ni prescribe), «Nada archivado» de prestaciones y escenarios (se archiva desde cada uno), el reporte
  de asistencia que espera el centro que se elige justo arriba y las acciones del Programa para quien solo lo lee. No
  son de espera: el expediente de una persona sin periodos lleva a cargar sus saldos iniciales y sin solicitudes a
  «Registrar ausencia», y un Programa sin acciones lleva a sus filas, donde cada una agrega las suyas; los tres solo para
  quien gestiona.

  En la administración y la consola es de espera solo la bandeja de demos sin ninguna solicitud (llegan de la landing);
  la bandeja vacía en un estado lleva a «Ver todas». En Accesos, sin nadie lleva a Empleados y sin llaves o sin
  invitaciones en espera a «Sin invitar»; «Todas las personas tienen llave o invitación» es terminado, sin botón. «Sin plan» no es de espera: su acción es escribirnos para contratar
  uno, `SupportLink` con `button`, que no da botón cuando no hay dirección de soporte.
