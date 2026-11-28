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
- **Humi** lee el módulo solo por `Contracts\SurveysStanding` (conteos y estados de lo que la persona puede ver, nunca
  nombres, preguntas ni respuestas), en `Assistant\Support\Readers\SurveysReader`.
