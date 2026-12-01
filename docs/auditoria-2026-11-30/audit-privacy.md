# Auditoría: invariante de privacidad y anonimato

Alcance: Responses, Results, Engagement, Seating (encuesta), Surveys, Campaigns (enlaces), Assistant (Humi), logs y bitácora.
Método: lectura de código siguiendo cada tabla anónima hasta su salida (props, CSV, reporte compartido, correo, Humi, logs).
**No se ejecutó ningún test**: este worktree no tiene `vendor/`. Todo lo marcado CONFIRMADO está trazado en código, no corrido.

Veredicto: el invariante está bien defendido en NOM-035, Ley Silla y Clima y pulso. Hay un hueco real, solo en Encuestas
personalizadas (C1): rompe el anonimato, que la regla 4 de CLAUDE.md trata como bug crítico. Es Crítico si el primer cliente
recibe Encuestas personalizadas (hoy solo por concesión); si no la recibe, no le afecta. Lo demás son dos puntos menores.

---

## Crítico

### C1. Encuestas personalizadas anónimas: restar un corte de otro revela a un grupo menor al mínimo

- **Dónde:** `app/Modules/Surveys/Support/Results/ResultsBuilder.php:94-112` (`cut()`), `app/Modules/Surveys/Support/Results/ApplicationAnswers.php:125-134` (`anonymousRows`), `app/Modules/Surveys/Support/ApplicationAudience.php:47-63` (`invite`), `app/Modules/Surveys/Actions/SubmitResponse.php:88-97`.
- **Qué pasa:** cada respuesta anónima guarda centro, área y antigüedad tal cual, sin generalizar. El corte agrupa por un solo
  atributo y aplica la supresión complementaria solo dentro de ese corte. Nada impide que dos cortes de atributos distintos
  difieran por 1 a 4 personas. Engagement sí lo resuelve (`Engagement/Support/Results/CutReport.php:31` generaliza las
  respuestas con `SegmentGeneralizer` antes de cortar, y `SnapshotAudience` las invitaciones); Surveys no tiene nada equivalente
  (no encontré generalización en el módulo; los tests de resta que vi en `tests/Feature/Surveys/ResultsPrivacyTest.php` cubren sumas entre aplicaciones, no cortes entre sí; busqué por palabras clave, no leí todos los tests).
- **Escenario (mínimo 5):** Sucursal Norte: 6 personas, todas de Ventas. Corporativo: 8 personas, 2 de Ventas y 6 de
  Administración. Contestan todas (14).
  `?cut=work_center`: Norte n=6 y Corporativo n=8; los dos pasan el mínimo, no hay nada que suprimir.
  `?cut=area`: Ventas n=8 y Administración n=6; igual, los dos se muestran.
  Ventas (8) menos Norte (6), opción por opción, da exactamente lo que contestaron las 2 personas de Ventas en Corporativo,
  que RH sabe quiénes son por el padrón. (Corporativo menos Administración da lo mismo.)
  Con antigüedad pasa igual: un área nueva, Soporte, con 6 personas todas de «menos de 1 año»; Administración con 7, una de
  ellas también de «menos de 1 año» y 6 en otra banda. Por área: Soporte 6, Administración 7. Por antigüedad: «menos de 1
  año» 7, la otra banda 6. Todo visible. «Menos de 1 año» (7) menos Soporte (6) = las respuestas de 1 persona.
  Los conteos salen exactos en pantalla y en el CSV (`ResultsCsv.php:119`, columna `respuestas`).
- **Impacto para el primer cliente:** la encuesta le dice a quien contesta que es anónima y que no se muestran grupos de
  menos de N. Con una estructura común (un área que vive en un solo centro, una sucursal de una sola área) RH puede
  reconstruir respuestas de 1 a 4 personas identificables. Es justo la promesa que el producto vende.
- **Arreglo sugerido:** reusar la generalización de Engagement en Surveys: generalizar las filas de respuesta
  (centro, área, antigüedad) con el mínimo congelado antes de cualquier corte, como hace `CutReport::of`.
- **Estado:** CONFIRMADO por lectura (lógica determinista de `GroupMinimum::suppress`); no ejecutado.
- **Condición:** Encuestas personalizadas está fuera de todo plan (solo por concesión). Si el primer cliente no la recibe, no le afecta.

---

## Alto

Ninguno.

---

## Medio

### M1. Clima y pulso: el piso de 10 comentarios se cumple con 5 personas (decisión del dueño, no bug)

- **Dónde:** `app/Modules/Engagement/Http/Controllers/ManagerResultsController.php:103-105`, `app/Modules/Engagement/Jobs/SummarizeComments.php:53,68`.
- **Qué pasa:** la regla escrita es «10 comentarios» (`config/engagement.php:12-14`, README del módulo, línea 24), y el código
  la cumple. Pero en el grupo de un jefe y en el resumen se suman los textos de dos preguntas (`manager.keep` +
  `manager.change`, u `open.best` + `open.improve`), así que una persona que escribe en ambas cuenta doble. El docblock de
  `Engagement/Support/Thresholds.php:42` sí habla de «a group of $n people», lo que sugiere que la intención era personas.
- **Escenario:** un jefe con equipo de 10. Solo 5 escriben en las dos preguntas sobre el jefe: 10 textos. Quien tiene
  `manage-climate` lee los 10 textos literales, de solo 5 personas de un equipo conocido.
- **Impacto:** el texto libre es lo más reidentificable; el piso reforzado queda en la práctica en 5 autores. Nunca baja del
  mínimo por grupo.
- **Arreglo sugerido (si el dueño quiere 10 personas):** contar por pregunta (el máximo de las dos) en vez de la suma.
- **Estado:** el comportamiento está CONFIRMADO por lectura; que sea un defecto es PLAUSIBLE: depende de si la regla es textos o personas.
  El caso por pregunta de `CommentsController.php:81-83` cuenta una fila por persona.

---

## Bajo

### B1. Humi dice si «los resultados están listos» con un mínimo distinto al que congeló la encuesta

- **Dónde:** `app/Modules/Engagement/Support/CompanyEngagementStanding.php:41` (usa `$this->thresholds->met(...)` sin `->of($last)`, o sea el mínimo actual de la empresa) y `app/Modules/Assistant/Support/Readers/SurveyLine.php:28` (el texto cita `config('results.min_group')`, el default de la plataforma).
- **Escenario:** la empresa lanzó clima con mínimo 5 y luego el dueño lo sube a 10. Cierra con 7 respuestas. La página
  muestra resultados (mínimo congelado 5); Humi dice «cerró con menos de 5 respuestas: sus resultados no se muestran».
  Al revés también: Humi dice «listos» y la página los oculta.
- **Impacto:** no filtra nada (solo conteos), pero Humi contradice a la pantalla frente al cliente.
- **Arreglo sugerido:** `$this->thresholds->of($last)->met(...)` y que el texto use el mínimo de esa encuesta.
- **Estado:** CONFIRMADO por lectura.

---

## Lo que revisé y está bien

- **Tablas anónimas** (`anonymous_responses`, `engagement_responses`, `engagement_comments`, `survey_responses`, `survey_comments`): sin llave a empleado, invitación ni token; sin timestamps (`#[WithoutTimestamps]`); UUID v4; solo inserción por trigger.
- **Reabrir tras cerrar:** `ExtendCampaign`, `ExtendApplication`, `InviteMissing`, `DrawReplacements`, `ResendInvitations` exigen estado activo; Engagement no tiene vuelta de Closed a Active. No hay ataque de ver, reabrir y restar.
- **Resultados solo con el cierre:** NOM-035 (`CompanyRiskResults`, `ResultsPages`), Ley Silla (`SurveyPages:45`), Engagement (`SurveyResults::rows`), Surveys anónimas (`ApplicationAnswers::hasResults`).
- **Mínimo congelado:** todo camino de NOM-035 y Ley Silla pasa por `->at($campaign->minGroup)`: página, reporte, reporte compartido, correo de cierre, Humi, Disclosure, Interventions.
- **NOM-035 y Ley Silla por área:** supresión complementaria correcta; un área oculta no se puede pedir por `?area=`; las preguntas detrás de un filtro se ocultan por separado. Un solo atributo de corte, así que no hay resta entre cortes.
- **Engagement:** generalización de invitaciones al lanzar y de respuestas al cortar; participación por grupo usa las columnas ya generalizadas; CSV igual a la pantalla.
- **Surveys:** modo congelado al lanzar (`ChangeMode`); vista por persona y pendientes solo en identificadas (404 si no); cada modo lee solo su tabla; textos en orden alfabético con piso propio; las sumas entre aplicaciones están protegidas contra la resta.
- **Orden y tiempo:** comentarios listados por id aleatorio o alfabético; `completed_at` solo sale como conteo por día y con el total sobre el mínimo; `minutes` solo en un reporte de consola con mínimo.
- **Guía I:** lista y canalización tras `view-trauma-screenings` (404), negado al suplantar; los conteos de «requieren valoración» solo salen con ese permiso (resultados, ruta, tablero) o al dueño (correo de cierre); el recordatorio no nombra a nadie.
- **Humi:** alcance armado en servidor, `ScopeGuard` por empresa, permisos por herramienta; `GetRiskResults` usa el mismo contrato y mínimo que la página y audita; los lectores de clima, pulso y encuestas solo dan conteos; el contexto de página es solo un id validado.
- **Enlaces:** tokens guardados como hash; una respuesta por guía o invitación bajo candado (Campaigns, Engagement y Surveys: `ApplicationAvailability::reasonFor` rechaza la invitación ya contestada, con la invitación bloqueada); el reporte compartido respeta expiración y revocación y no incluye preguntas.
- **Logs:** ningún log lleva el id de la respuesta junto al de la persona; `answers`, `comment(s)`, `note(s)`, `themes`, `token` están en `RedactSensitiveData`; el fallo del resumen de IA loguea solo la clase.
- **Grabación de sesión:** exige empresa y usuario con sesión, así que las páginas públicas de encuesta nunca se graban.

## Lo que no revisé a fondo

- Ley Silla `person_inputs` (calzado, molestias, nota): es dato de salud identificado a propósito (criterio C-18); no verifiqué qué permiso protege cada pantalla que lo muestra (`SeatingPages`, `ComplianceRows`, evaluación).
- Secciones del portal de la persona (`*WorkerSection`, `PortalClimateController`, `PortalFeedbackController`) y la tableta de Surveys (`KioskPass`).
- `Surveys/Support/Results/PriorityMatrix.php`, `MainIndicator.php` y la segunda mitad de `Insights.php` (`distinguishes`).
- `Engagement/Support/Audience/ManagerGroups.php` (la partición por jefe) y `Trend`/`WaveComparison`.
- La pantalla de la bitácora (`AuditPages`) y qué metadatos muestra a cada rol.
- Los tests de props de cada página: no los corrí ni verifiqué que existan para todas.
