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
  plantilla) y, si falla para siempre, `Listeners/FallBackToMail` rota el enlace y lo manda por correo. Los recordatorios van
  solo por correo: quien solo tiene WhatsApp conserva el enlace que ya recibió.
