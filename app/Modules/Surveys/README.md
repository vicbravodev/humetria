# Surveys (Encuestas)

Encuestas personalizadas: la empresa arma sus propias encuestas, las aplica (anónimas o identificadas) por enlace personal,
enlace abierto, QR o tableta, y lee sus resultados con los mínimos de siempre. Diseño:
`docs/superpowers/specs/2026-11-28-custom-surveys-design.md`.

- **Módulo de empresa** `custom_surveys` (`Tenancy\Enums\Module::CustomSurveys`, «Encuestas»): ningún plan lo incluye y
  una empresa sin plan no lo conserva (`keptWithoutPlan()` es falso); solo se enciende por concesión desde la consola.
  Sus rutas del panel son `tenant.surveys.*` (`ModuleRoutes`).
- **Permisos:** `view-surveys` (owner, hr, viewer), `manage-surveys` (owner, hr) y `view-all-surveys` (owner; sensible).
  Con `view-surveys` se ven las propias y las compartidas; con `view-all-surveys`, todas, sin poder gestionarlas.
- **Rutas:** el panel en `routes/surveys.php` (desde `routes/company.php`); lo que contesta la persona en
  `routes/surveys-respond.php` (desde `routes/web.php`).
- **Mínimos** (`config/surveys.php`): el de grupo es el de la empresa (`GroupMinimums`), congelado al lanzar;
  `SURVEYS_MIN_COMMENTS` (piso 10) y `SURVEYS_MIN_RECOMMEND` (piso 30) no se pueden bajar.
- **Definición** (`Support/Definition`, espejo en `resources/js/lib/survey-definition*.ts`, casos en
  `tests/Fixtures/surveys/definitions`): una definición guardada antes de una llave la lee con su valor por omisión
  (`legacy/`): un campo sin `required` es opcional, un número sin `min`/`max` no tiene límites, y sin `mainQuestionKey` ni
  `goal` la pregunta principal es la primera de recomendación, sin meta. La meta va en la escala de esa pregunta: el índice
  de -100 a 100, o el % favorable de una escala o matriz de 0 a 100.
- **Lectura de resultados** (`Support/Results`): `MainIndicator` (indicador principal contra su meta y la aplicación
  anterior), `PriorityMatrix` (peso de Pearson contra la pregunta principal, desde 30 respuestas) e `Insights` (hallazgos;
  el texto lo arma el panel con plantillas fijas). Todo pasa por los mínimos de `Scope`/`QuestionTally`.
- **Humi** lee el módulo solo por `Contracts\SurveysStanding` (conteos y estados de lo que la persona puede ver, nunca
  nombres, preguntas ni respuestas), en `Assistant\Support\Readers\SurveysReader`.
- **Portal de la persona** (`Support/SurveysWorkerSection`, clave `custom_surveys`): «Encuestas pendientes» con cuántas
  esperan, mientras tenga una invitación con su enlace enviado a una aplicación abierta sin contestar; lleva al enlace
  personal de la primera (derivado de su versión, nunca rotado ahí). No nombra la encuesta; sin módulo o bloqueada
  (`SendingStop`), nada.
- **Invitaciones** (`Actions/QueueInvitations`, `Jobs/SendInvitations`): un solo canal por persona (`ChannelPicker`), con el
  cupo de cada canal apartado antes; al abrir en su día, el canal que no cabe queda fallido y el otro sale. Por WhatsApp,
  Messaging lee el enlace al mandar (`Support/SurveyInvitationLinks`, una instancia por modo, cada una con su tipo y su
  plantilla) y, si falla para siempre, `Listeners/FallBackToMail` rota el enlace y lo manda por correo. El recordatorio
  (`RemindPending`) y el aviso de la ampliación (`ExtendApplication`, solo abierta y solo a quien ya fue invitado y no ha
  contestado) van como la invitación (`Enums/SurveyMessage`): por WhatsApp, con su plantilla y el mismo enlace, solo a quien la
  invitación le llegó por ahí y si la plantilla está encendida; al resto, por correo. Si uno de ellos falla, no se rota el enlace.

## Qué garantiza el anonimato

En una encuesta anónima, **nadie en la empresa puede saber qué contestó una persona**. Las mismas garantías que
Engagement, con sus propios tests:

- **Sin llaves hacia la persona.** `survey_responses` guarda solo la aplicación, el grupo grueso y las respuestas;
  `survey_comments`, solo la aplicación, la pregunta y el texto, sin grupo ni liga a su respuesta (un texto reconocible no
  arrastra las demás respuestas de su autor). Ninguna tiene columna ni llave hacia empleado, invitación, token ni
  dispositivo; la invitación solo guarda «ya contestó». `ResponseStorageTest` fija las columnas y las llaves exactas.
- **Sin fecha ni hora.** Ninguna de las dos tablas tiene columna de fecha u hora; el id es un UUID v4 aleatorio, nunca
  ordenable por tiempo.
- **Solo inserción.** Un trigger de Postgres rechaza UPDATE, DELETE y TRUNCATE de ambas tablas, también en SQL directo.
- **Instantánea gruesa.** Por plantilla, la respuesta copia de su invitación solo el centro, el área y el rango de
  antigüedad tomados al lanzar, nunca la invitación (`SubmitResponseTest`). Por enlace abierto o tableta no lleva grupo, y
  esas aplicaciones no se cortan.
- **Mínimos de respondentes.** Todo agregado pasa por el mínimo por grupo de la aplicación (`Thresholds`), que es el de la
  empresa (`GroupMinimums`) **congelado al lanzar** en `survey_applications.min_group`. Se aplica por pregunta después de
  los saltos (una sección que vieron 3 personas no muestra nada), con un solo corte a la vez y supresión complementaria,
  sin decir nunca cuántos tiene un grupo oculto. Los textos piden 10 (`SURVEYS_MIN_COMMENTS`) y el índice de recomendación
  30 (`SURVEYS_MIN_RECOMMEND`); ninguna de las dos llaves baja de su piso. Con mínimo 1, la encuesta avisa que un grupo muy
  pequeño podría permitir identificar respuestas y no promete ocultar (`ResultsPrivacyTest`, `OpenLinkTest`).
- **Sumas y comparaciones.** Una suma por campo solo junta aplicaciones cerradas que, cada una por sí sola, llegaron a su
  mínimo en esa pregunta (y a 10 textos, para los textos), así que restar dos sumas nunca revela un grupo oculto. Los
  hallazgos y la matriz de prioridades siguen los mismos mínimos (`InsightsPrivacyTest`).
- **Resultados solo al cerrar.** Mientras una aplicación anónima está abierta no hay resultados ni se lee una respuesta.
- **Props de Inertia.** Ninguna página del panel recibe respuestas ni textos de una encuesta anónima; `PagesPrivacyTest`
  recorre todos los GET del panel con 12 respuestas y 12 textos guardados. El CSV de una anónima es solo de agregados.
- **Cada modo en sus tablas.** Una encuesta anónima nunca lee `survey_identified_responses`, ni una identificada las
  anónimas, en resultados, sumas, hallazgos ni CSV (`ResultsPrivacyTest`, `InsightsPrivacyTest`, `ExportTest`).
- **Humi.** Lee solo `Contracts\SurveysStanding`: conteos, fechas y si la última cerrada llegó al mínimo, de las encuestas
  que la persona puede ver; nunca nombres, preguntas ni respuestas (`SurveysStandingTest`). `ArchitectureTest` le prohíbe
  todo lo demás del módulo.

## El modo identificado

La excepción, como la Guía I (`CLAUDE.md`, «Privacidad»):

- **Se elige al crear y se congela al lanzar.** El modo cambia mientras ninguna aplicación se ha lanzado; lanzar la
  primera lo congela (`mode_locked_at`), y para usar el otro se duplica la encuesta (`AuthoringTest`). Número y fecha solo
  existen en identificada: una edad o fecha exacta podría señalar a alguien en una anónima (`SurveyDefinitionTest`).
- **Quien contesta lo lee antes de empezar:** «Esta encuesta registra su nombre junto con sus respuestas y RH puede
  verlas.» (`RespondPage::IDENTIFIED_NOTICE`).
- **Sus tablas.** `survey_identified_responses` guarda la persona de la plantilla o el nombre que escribió (exactamente uno,
  hasta 120 caracteres), con la hora de envío; una sola respuesta por persona de la plantilla y aplicación. El nombre
  escrito por enlace abierto o tableta no se verifica.
- **Quién la ve.** Solo quien ve la encuesta (`SurveyAccess`): con `view-surveys`, las propias y las compartidas; el dueño
  y `view-all-surveys`, todas. Cualquier otra da 404, como otra empresa. Sus resultados son en vivo y sin mínimo.
- **A la bitácora.** Abrir la vista por persona (`surveys.respondents_viewed`), cada descarga (`surveys.exported`), ver
  resultados con algo que leer, de una aplicación o de una suma (`surveys.results_viewed`, con el corte o el campo, nunca el
  valor escrito) y cada página de textos (`surveys.texts_viewed`, solo la pregunta) van a `RecordAudit` y al log, sin
  ninguna respuesta (`RespondentsPageTest`, `ExportTest`, `ResultsPagesTest`, `PoolResultsTest`, `ResultsTextsTest`).
  Aplica a ambos modos.

## Enlaces y tableta

- **Enlace personal** (`/s/r/{token}`): el token es la credencial y se guarda solo su hash. Abrirlo no lo gasta (un filtro
  de correo abre enlaces); toma una sola respuesta, también si llega dos veces a la vez. Nunca pide nombre: en identificada,
  la persona es la de la invitación (`PersonalLinkTest`).
- **Enlace abierto y QR** (`/s/{token}`): uno para todos mientras la aplicación esté abierta; no toma a nadie de la
  plantilla (`SubmitResponseTest`).
- **Tableta** (`/s/k/{slug}/{application}`): la abre quien gestiona la encuesta, nunca al suplantar; cierra la sesión del
  panel en el aparato y deja una cookie cifrada y httpOnly buena para esa sola aplicación de esa empresa. «Atrás» no regresa
  al panel y no guarda nada de la tableta en la respuesta (`KioskTest`). Nunca desde una sesión que entró por SSO
  (`Sso\Contracts\SsoSession`): la sesión del proveedor sigue en el aparato y la siguiente persona volvería a entrar sin
  contraseña; la tarjeta lo explica en lugar del botón.
- **Nada en el navegador.** Las páginas van con `no-store` y sin referrer, y una respuesta rechazada no queda en la sesión.
  Solo el enlace personal (una persona, su teléfono) deja en el teléfono lo que marcó, nunca lo que escribió, como Clima y
  pulso, y lo borra al enviar o en cuanto el enlace ya no recibe respuestas; el enlace abierto y la tableta no dejan nada
  (`useKeptAnswers`, prueba de navegador `PersonalLinkTest`).
- **Sin conexión al enviar.** Lo dice. El enlace personal reenvía solo al volver la señal (sirve una vez); el abierto y la
  tableta esperan a que la persona envíe otra vez, para no contar dos veces una respuesta que sí llegó.
- **Throttle** por enlace y por dirección (`SurveysServiceProvider`); la tableta, por dirección. Los límites exactos los
  fijan `PersonalLinkTest`, `OpenLinkTest` y `KioskTest`.

## Logs y bitácora

- Ninguna línea de log ni fila de `audit_entries` lleva respuestas, textos ni el nombre escrito; `RedactSensitiveData`
  borra `answers`, `body` y `respondent_name`. `OpenLinkPrivacyTest` contesta por el flujo real y revisa todos los canales
  de log, la bitácora y las demás tablas; un texto que falla al guardarse no sale en el error.
- Van a la bitácora: compartir y dejar de compartir, lanzar y cerrar una aplicación, abrir la tableta, ver por persona y
  exportar (`surveys.*` en `resources/js/lib/surveys/audit-labels.ts`, que `resources/js/lib/audit.ts` incluye).

## Lo que no promete

- Por enlace abierto o tableta nada impide que alguien conteste dos veces; la aplicación cierra en su fecha.
- En identificada, la hora de envío se guarda y RH ve quién contestó qué: es lo que la persona leyó antes de empezar.
