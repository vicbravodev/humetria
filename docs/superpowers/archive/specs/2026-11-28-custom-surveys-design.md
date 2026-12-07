# Encuestas personalizadas: diseño

Estado: propuesto (2026-11-28), sin construir. Investigación de respaldo:
`docs/superpowers/specs/2026-11-28-custom-surveys-research.md` (Typeform, Google Forms, SurveyMonkey, Qualtrics,
Culture Amp, Lattice y otros, con fuentes). Si este documento y la investigación chocan, manda este documento:
recoge lo que Victor decidió después.

## Intención

Las encuestas de Humetria hoy son predefinidas y persiguen cumplimiento (NOM-035, Ley Silla) o clima y pulso. Las
empresas también hacen encuestas propias sobre cualquier tema: la satisfacción con una capacitación, el comedor, la
talla de playera del aniversario. Hoy lo hacen en papel o en Google Forms, fuera de Humetria y sin su protección.

Queremos un **constructor de encuestas** con varios tipos de pregunta, que se lancen por los canales que la empresa
tiene encendidos y cuyos resultados se lean sin esfuerzo.

Caso que guía el diseño (un cliente real de Victor): da capacitaciones y al terminar cada una aplica la misma encuesta
de recomendación (NPS) a quienes asistieron, hoy en papel. Con Humetria proyecta un QR, cada quien contesta en su
celular (o en una tableta del salón si no trae) y compara el índice entre cursos, instructores y empresas cliente a lo
largo del tiempo.

## Metas

- RH arma una encuesta con un constructor: secciones, 8 tipos de pregunta (más 2 en identificada), obligatoria o no,
  una regla simple de mostrar secciones, vista previa en celular, plantillas y duplicar.
- Cada encuesta se crea **anónima o identificada**; el modo se congela al lanzar y la persona lo lee antes de empezar.
- Una encuesta se **aplica muchas veces**: cada aplicación tiene su nombre, fechas, audiencia, campos y resultados; la
  encuesta compara sus aplicaciones.
- Cada aplicación llega **por plantilla** (enlace de un solo uso a las personas de Organización, por sus canales) **o
  por enlace abierto** (enlace y QR para quien sea, incluida gente de fuera), y por enlace abierto también en una
  **tableta en modo kiosco**.
- Resultados por pregunta con su gráfica, un corte a la vez, comparación entre aplicaciones y CSV.
- Permisos: el dueño ve todo; quien tiene el permiso ve solo las encuestas que creó o le compartieron, salvo que tenga
  el permiso de ver todas.
- Humi sabe del módulo (conteos y estados).

## No metas (v1)

- Ranking, carga de archivos, desplegable, hora, firma, ubicación.
- Lógica compuesta (Y/O), saltos desde opción múltiple, saltos hacia atrás, aleatorizar.
- Banco de preguntas de la empresa (plantillas y «duplicar» cubren la reutilización).
- Aplicaciones programadas automáticamente (estilo pulso). Las aplicaciones se crean a mano; el caso de las
  capacitaciones es así.
- Catálogo de cursos o de empresas cliente: los campos de la aplicación son texto con autocompletado.
- Un tercer modo «confidencial».
- Que el jefe vea los resultados de su equipo: solo quien tiene el permiso.
- SMS, Slack, Teams.

## Antiobjetivos (aunque funcione, es un fracaso)

- Que una respuesta **anónima** pueda ligarse a una persona: por llave, por hora, por grupo diminuto, por log, por props
  de Inertia, por la tableta o por el CSV.
- Que una encuesta **identificada** se vea anónima a quien contesta, o que su modo cambie después de recibir respuestas.
- Que editar una encuesta borre, mueva o reinterprete respuestas ya recibidas.
- Que alguien con `view-surveys` vea una encuesta ajena que nadie le compartió (solo el dueño y quien tiene
  `view-all-surveys` ven todas, identificadas incluidas).
- Que la tableta muestre lo que contestó la persona anterior, o deje salir al panel sin la sesión de quien la abrió.
- Que el constructor se sienta como un formulario sin diseñar (regla del design system).

## Restricciones

Todas las de `CLAUDE.md`. Las que más pesan aquí:

- Módulo nuevo `app/Modules/Surveys`; solo `Contracts`, `Events` y `Data` son públicos. Otros módulos se usan por sus
  contratos: `Organization\Contracts\Roster`, `Tenancy\Contracts\{GroupMinimums,CompanyModules,CompanyChannels,WorkCenters}`,
  `Results\Contracts\SmallGroups`, `Messaging\Contracts\{ChannelPicker,InvitationLinks,TracksDelivery,DeliverySummary}`,
  `WorkerAccess\Contracts\*` para el portal, y los eventos que `Notifications` escucha para el aviso push.
- Rutas: el panel en `routes/surveys.php` (incluido desde `company.php`); lo que contesta la persona en
  `routes/survey-respond.php` (nombre libre al builder), en la lista pública de `RouteSecurityTest` con su razón.
- Multi-tenant con `BelongsToCurrentTenant`; las respuestas anónimas llevan `tenant_id` (como Engagement) pero ninguna
  llave a persona, invitación, token, dispositivo ni hora.
- Encuesta para quien contesta: trato de «usted», nunca avanza sola, botón «Siguiente» explícito.
- Listas paginadas en el servidor; módulo en `Tenancy\Enums\Module`; Humi conectado en el mismo PR;
  `ModuleCoverageTest`; prueba de humo de navegador por página; TDD; Larastan max; mutación semanal (el módulo decide
  privacidad: entra).
- Un solo PR con todo el módulo (preferencia de Victor), commits atómicos.

## Enfoques considerados

1. **Módulo nuevo `Surveys` (elegido).** Tablas propias; reusa por contrato canales, mínimos, permisos, portal y Humi.
   Copia el patrón de invitaciones de un solo uso de Engagement (poco código, ya probado). Separa lo identificado de lo
   anónimo desde la base de datos sin tocar el módulo cuya promesa es el anonimato total.
2. **Dentro de Engagement** (`SurveyKind::Custom`). Reusa más, pero mete el modo identificado en un módulo cuyo README
   promete que nadie sabe qué contestaste, obliga a aflojar los tests que fijan sus columnas, y lo propio del clima
   (temas, jefes, compromisos, pulso) estorba. Descartado.
3. **Extraer un motor común de Engagement primero.** Lo más limpio a largo plazo, pero es una refactorización grande de
   un módulo sensible antes de entregar nada. Se puede hacer después, con los dos módulos funcionando.

Victor eligió el 1.

## Decisiones de Victor (2026-11-28)

1. **Anónima o identificada**, a elegir al crear. Lo propuse con congelamiento al lanzar; queda así.
2. **Por plantilla o por enlace abierto**, cualquiera de los dos con cualquiera de los modos.
3. **Celular con QR o tableta** del equipo de la empresa para quien no trae teléfono.
4. **Permisos:** el dueño ve todo; un permiso específico, que alguien asigna, para ver encuestas; con él se ven las
   propias y las compartidas.
5. **Campos de la aplicación** (curso, instructor, empresa cliente…) en vez de un catálogo o de preguntas.
6. **Módulo nuevo.**
7. **Fuera de todo plan.** Es un módulo aparte en `Tenancy\Enums\Module` (`custom_surveys`) que ningún plan incluye: se
   enciende por empresa (concesión desde la consola). Sin límite de encuestas ni aplicaciones; los mensajes de
   WhatsApp y correo cuentan contra las cuotas que ya existen. Victor reestructurará planes y el menú lateral aparte.
8. **Roles de entrada:** hr trae `manage-surveys` y `view-surveys`; viewer trae `view-surveys`; committee y
   complaints, nada; `view-all-surveys` solo el dueño, hasta que lo asigne.
9. **El jefe no ve resultados de su equipo.** Solo quien tiene el permiso ve respuestas y resultados.

## Diseño

### Conceptos

- **Encuesta**: nombre, modo (`anonymous` | `identified`), dueña (quien la creó), compartida con (miembros), y sus
  **versiones**.
- **Versión**: las secciones, preguntas, opciones, reglas y la definición de los campos de la aplicación. Editable
  mientras ninguna aplicación suya se ha lanzado. **Lanzar la primera aplicación la congela** (cambio de la revisión del
  plan, 2026-11-28: congelar a la primera respuesta dejaba una carrera entre quien edita y quien ya tiene la encuesta
  abierta); para cambiar algo, «Nueva versión» copia la congelada como borrador. Las aplicaciones apuntan a una
  versión.
- **Aplicación**: una vez que se lanza la encuesta. Lleva versión, nombre, fechas de apertura y cierre (obligatorias;
  se puede extender el cierre, no reabrir), canal de entrada (`roster` | `open_link`), los valores de los campos de la
  aplicación, el mínimo por grupo congelado al lanzar (de `GroupMinimums`), y su estado (borrador, abierta, cerrada).
- El **modo es de la encuesta**, no de la versión: no cambia nunca después de la primera aplicación lanzada. Duplicar
  la encuesta sí permite otro modo.

Ejemplo: encuesta «NPS de capacitación» (anónima) → versión 1 con 4 preguntas y campos Curso, Instructor, Empresa
cliente → aplicaciones «Seguridad en almacén · 3 dic · Monterrey», «Primeros auxilios · 10 dic · Saltillo»…

### Tipos de pregunta

En ambos modos: opción única, opción múltiple, escala 1 a 5 con etiquetas en los extremos, matriz (varias afirmaciones
con la misma escala), índice de recomendación 0 a 10 (así se llama siempre el NPS en Humetria), texto corto, texto
largo, sí/no. Además, un bloque de texto informativo (no es pregunta).

Solo en identificada: número y fecha, y «Otra» con texto en opción única y múltiple.

Cada pregunta puede ser obligatoria. Cada sección puede llevar una regla: «mostrar solo si en la pregunta X (opción
única o sí/no, de una sección anterior) respondió Y».

### Modo anónimo

Mismas garantías que Engagement (su README es la referencia; los tests equivalentes se escriben aquí):

- Tablas de respuestas sin llave a persona, invitación, token, dispositivo ni sesión; sin columnas de fecha u hora;
  UUID v4; solo inserción (trigger).
- Cada respuesta lleva solo su aplicación y, si fue por plantilla, la instantánea gruesa de su grupo (centro, área,
  rango de antigüedad), tomada al lanzar como en Engagement.
- Resultados solo con la aplicación cerrada; todo agregado por `SmallGroups` con el mínimo congelado, un corte a la vez,
  supresión complementaria, y **el mínimo se aplica por pregunta después de los saltos** (una sección que vieron 3
  personas no muestra nada).
- Los textos abiertos viven en su propia tabla, sin liga a la fila de respuestas ni grupo (como `engagement_comments`):
  un texto reconocible no arrastra las demás respuestas de su autor. Se leen por aplicación (o suma), nunca por corte,
  en orden que no refleja el de llegada.
- Textos abiertos: RH los lee solo desde 10 respuestas en el grupo (`ENGAGEMENT_MIN_COMMENTS` es el piso; el módulo
  tiene su propia llave con el mismo piso). El índice de recomendación se calcula desde 30; debajo solo la distribución.
- Comparación entre aplicaciones: una pregunta se compara entre aplicaciones donde es comparable (misma llave, tipo,
  escala y opciones; ver «Resultados») y cada punto cumple el mínimo por pregunta por sí solo.
- CSV solo de agregados.
- Nada de respuestas en logs, bitácora ni props de Inertia; `RedactSensitiveData` con las llaves nuevas.
- Por enlace abierto anónimo nadie puede impedir que alguien conteste dos veces: el texto para RH lo dice, y la
  aplicación cierra en su fecha.

### Modo identificado

**Excepción explícita a la regla «ninguna página de RH recibe respuestas individuales»**, como la Guía I. Se agrega a
`CLAUDE.md` («Privacidad») en el mismo PR:

- Las respuestas identificadas viven en otras tablas, con llave a la persona (plantilla) o con el nombre que la persona
  escribió (enlace abierto/tableta).
- Quien contesta lo lee antes de empezar: «Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas».
- Resultados en vivo, vista por persona (paginada) y CSV por persona. Ver por persona y exportar quedan en la bitácora
  (`RecordAudit`, sin contenido).
- Un test prueba que ninguna página ni export de una encuesta anónima usa las tablas identificadas, y que las tablas
  anónimas siguen sin llaves.
- Para enlace abierto identificado, el nombre es lo que la persona escribe; Humetria no lo verifica, y el texto para RH
  lo dice.
- El aviso de privacidad necesita su línea sobre encuestas identificadas (pendiente fuera del código, abogado).

### Entrada por plantilla

- Audiencia: toda la empresa, o por centro y área.
- Una invitación por persona con enlace de un solo uso, mismo patrón que Engagement (`Invitation` registra solo «ya
  contestó»).
- Canales: el que elija `ChannelPicker` entre los que la empresa tiene encendidos (correo, WhatsApp por `Messaging`
  con una plantilla genérica que nunca lleva el texto de la encuesta y respaldo por correo si WhatsApp falla) y la
  tarjeta en el portal `/me/{slug}`. El aviso push sin contenido entra solo si el aviso push con tipo (`PushKind`, hoy
  sin commit en otra rama) ya está en `main` al llegar a esa tarea; si no, queda para después.
- Recordatorios solo a quien no ha contestado, por correo (Messaging no manda hoy recordatorios por WhatsApp; quien
  solo tiene WhatsApp ya tiene su enlace, como en Engagement). Participación en vivo con la misma granularidad que Engagement.
- **WhatsApp necesita plantillas nuevas** en `Messaging\Support\TemplateRegistry`: las existentes nombran NOM-035, Ley
  Silla o clima. Dos invitaciones: anónima («nadie verá sus respuestas individuales») e identificada («sus respuestas
  llevan su nombre»), con el nombre de la empresa y la fecha límite, nunca el tema ni el
  texto de la encuesta. Victor las da de alta en Meta tras el merge; mientras no estén aprobadas, la persona recibe su
  enlace por correo, aviso push y portal (el builder revisa cómo trata hoy `Messaging` una plantilla sin aprobar y, si
  no cae sola a correo, lo resuelve en este módulo).

### Entrada por enlace abierto y tableta

- La aplicación tiene un enlace y su QR (descargable para imprimir o proyectar), con throttle, válido solo mientras
  está abierta.
- **Modo tableta** (decisión del diseñador, por seguridad): quien tiene `manage-surveys` entra al panel en la tableta y
  abre «Modo tableta» en la aplicación. Eso **cierra su sesión** y deja en el equipo una credencial propia (cookie
  firmada, como la pantalla del QR de Attendance) que solo sirve para contestar esa aplicación y vence con ella. En la
  tableta no queda ninguna sesión del panel abierta; para salir se vuelve a iniciar sesión. Tras cada respuesta,
  «Gracias» y a los pocos segundos una encuesta en blanco; no queda nada en el navegador (sin almacenamiento local, sin
  «atrás» que muestre la respuesta anterior). La ruta del kiosco va en la lista pública de `RouteSecurityTest` con su
  razón.
- La tableta es solo para aplicaciones por enlace abierto. Las de plantilla son personales.

### Resultados

- Resumen por pregunta con gráfica según tipo: barras con % (opción, sí/no); distribución apilada y % favorable
  (escala, matriz); índice de recomendación con promotores, pasivos y detractores; texto en lista paginada (con los
  mínimos del modo anónimo).
- Comparación entre aplicaciones: un punto por aplicación cerrada. **Identidad estable de la pregunta** (decisión del
  diseñador): cada pregunta lleva una llave que «Nueva versión» copia; se conserva mientras no cambien su tipo, su
  escala ni sus opciones (cambiar la redacción sí la conserva y la gráfica lo marca), así que una pregunta copiada sigue
  comparándose entre versiones.
- Filtro y agrupación por un campo de la aplicación (decisión del diseñador): «Instructor = Laura Pérez» reduce la lista
  de aplicaciones y además da un resultado sumado de esas aplicaciones. En anónima **solo se suman aplicaciones que
  cada una, por sí sola, llegó a su mínimo congelado** (así restar dos sumas nunca revela un grupo oculto), y la suma
  cumple los pisos de su tipo (índice de recomendación desde 30). Un campo a la vez, como los cortes.
- Un corte a la vez por centro, área o antigüedad (solo aplicaciones por plantilla).
- El resumen de comentarios con IA de Engagement **no entra en v1**: exigiría un contrato nuevo en Engagement o moverlo
  a un módulo compartido. Se puede sumar después.

### Permisos

- Permisos nuevos en el mapa de permisos granulares: `view-surveys` (ver las propias y compartidas, con sus
  resultados), `manage-surveys` (crear, editar, lanzar, compartir las propias y compartidas), `view-all-surveys` (ver
  todas, marcado sensible: advertencia y bitácora al darlo). El dueño los tiene todos.
- Compartir: quien la gestiona elige miembros con el permiso de ver; compartir y dejar de compartir van a la bitácora.
- Es el primer permiso por registro de la app: la regla vive en un solo lugar del módulo, con tests de que una
  encuesta ajena no compartida da 404, igual que otro tenant.

### Humi

Lector en `Assistant/Support/Readers` por un contrato público del módulo: encuestas y aplicaciones abiertas, hasta
cuándo, participación (conteo) y si la última cerrada llegó al mínimo. Nunca preguntas de encuestas ajenas, respuestas
ni nombres; respeta los mismos permisos (no le cuenta a quien no puede verla).

### Plantillas de Humetria

5 a 8 encuestas de inicio en código: satisfacción de capacitación (con índice de recomendación), evento, comedor,
transporte, bienvenida a los 30 días, salida de personal. Al usarla se crea una encuesta propia editable.

## Lo que se deja al builder

- Esquema exacto de tablas (cómo guardar preguntas, opciones y reglas; JSON o tablas), nombres de rutas y clases.
- Cuánto se copia del patrón de invitaciones de Engagement y dónde.
- Diseño visual del constructor, partiendo de las pantallas más parecidas de la app y del design system, con su
  artifact de diseño para Victor.
- Cómo se generan y sirven los QR (sin dependencias nuevas sin aprobación).
- Textos finales de UI (es-MX; el panel tutea, la encuesta trata de «usted»).
