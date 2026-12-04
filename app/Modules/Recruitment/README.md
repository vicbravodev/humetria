# Recruitment (Reclutamiento)

De la requisición a la contratación: el jefe pide una plaza, RH abre la vacante, la publica en la página de empleos de la
empresa, recibe postulaciones, mueve a cada candidato por su proceso (entrevistas con kit y scorecard), hace la oferta y,
aceptada, contrata. La IA apoya, nunca decide. Al contratar, la persona entra a Organización y su expediente lo abre
Ingreso (`app/Modules/Onboarding`).

- Criterios (mandan sobre el código): [`docs/normas/reclutamiento/criterios.md`](../../../docs/normas/reclutamiento/criterios.md)
  y, para la evidencia de la norma de igualdad, [`docs/normas/nmx-r-025/criterios.md`](../../../docs/normas/nmx-r-025/criterios.md).
- Diseño: [`docs/superpowers/specs/2026-11-26-recruitment-design.md`](../../../docs/superpowers/specs/2026-11-26-recruitment-design.md)
  (registro histórico: si choca con el código y los tests, ganan ellos).

## API pública (solo `Contracts`, `Events` y `Data`)

| Pieza                                                                                         | Para qué                                                                                                                                                                                                                                                                                                                    |
| --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Contracts\RecruitmentStanding`                                                               | `current(): RecruitmentStandingData`, los conteos de la empresa para Humi: vacantes abiertas, postulaciones por tipo de etapa, requisiciones y ofertas pendientes, ARCO por vencer, entrevistas y scorecards, contrataciones del mes, mediana de time to fill, borrados del mes. Nunca un candidato, un CV ni una respuesta |
| `Contracts\HiredOffers`                                                                       | `forEmployee(employeeId): ?HiredOfferData`, la oferta aceptada de su última contratación, para el contrato del art. 25 (Ingreso)                                                                                                                                                                                            |
| `Contracts\HiredFiles`                                                                        | `cvFor(employeeId): ?HiredCvData`, el CV con que fue contratada, para su expediente de ingreso                                                                                                                                                                                                                              |
| `Events\CandidateHired`                                                                       | `tenantId`, `employeeId`, `applicationId`; se despacha al confirmarse la contratación (`ShouldDispatchAfterCommit`)                                                                                                                                                                                                         |
| `Data\OfferTerms`, `OfferAnswerData`, `VacancyData`, `RequisitionData`, `ManualApplicantData` | DTOs que arman los controladores para las acciones                                                                                                                                                                                                                                                                          |

Contratar usa `Organization\Contracts\Hires` (persona nueva o reingreso) o `Moves` (candidato interno: cambia de puesto
sin duplicar a la persona). El rango salarial sale de `Compensation\Contracts\GradeSalaries` si la empresa tiene
Compensación; si no, se captura a mano.

## Rutas

- `routes/recruitment.php` (panel, `/admin/{tenant}/recruitment/...`): vacantes y su proceso, candidatos, entrevistas,
  ofertas, requisiciones, métricas, paquete de evidencia NMX (`evidence`), privacidad (ARCO y exportación) y ajustes
  (aviso de privacidad, retención, plantillas de correo, catálogos, procesos, jefes que contratan, página de empleos).
  La IA de apoyo va con throttle por persona (`recruitment-ai`).
- `routes/recruitment-public.php` (sin cuenta, sin sesión ni cookies de la app): la página de empleos
  `/empleos/{empresa}` y cada vacante `/empleos/{empresa}/{vacante}`, indexables (`IndexablePages`, JSON-LD `JobPosting`)
  y con SSR (`SsrPages`); la postulación, protegida como el canal de denuncias (`RejectCrossSiteRequests`, boleto firmado
  en lugar de CSRF, honeypot, throttle por dirección por hora y por día); y el seguimiento del candidato
  (`/empleos/{empresa}/seguimiento/{token}`): el enlace personal sirve una vez durante 7 días, abre una cookie de una hora
  que solo reciben las direcciones de su seguimiento y se renueva por correo (`config/recruitment.php`, `candidate_link`). Desde ahí se retira, acepta o declina la oferta, pide una copia,
  la corrección o el borrado de sus datos, o se opone a su uso (ARCO), se opone a la IA y renueva la bolsa de talento o sale
  de ella al instante. La descarga de sus datos (`/mis-datos/{token}`) usa su propio enlace. Todo con throttle por
  dirección y por enlace (`careers-link`).
- `routes/recruitment-portal.php` (portal de la persona trabajadora, `/me/{slug}/...`): «Contratación» del jefe que
  contrata (`/hiring`: pedir requisiciones, ver las vacantes donde entrevista, la ficha y el CV de sus candidatos, dar su
  scorecard) y «Vacantes internas» (`/jobs`: postularse con un clic, ligado a su `employee_id`). Ver datos de un candidato
  o postularse pide prueba reciente (`worker.proof`).

## Permisos

`view-recruitment`, `manage-vacancies`, `review-candidates` (sensible), `approve-requisitions`, `approve-offers`,
`manage-recruitment-settings` y `manage-candidate-privacy` (sensible), todos con el módulo encendido
(`Tenancy\Support\PermissionCatalog`). El jefe que contrata no es un rol del panel: es una bandera de Reclutamiento sobre
el empleado (`RequireHiringManager`) y nunca mueve etapas, rechaza ni hace ofertas. Una postulación interna la ven solo
RH y quienes entrevistan en esa vacante, no el jefe actual de la persona.

## Privacidad y retención

- **Un correo conocido no escribe sobre nadie.** El formulario público no prueba quién lo manda: una postulación con el
  correo de un candidato que la empresa ya tiene crea otro, marcado `possible_duplicate`, con su propio CV,
  consentimientos y enlace. El conocido no cambia (ni su CV, ni su oposición a la IA, ni su enlace, ni su bloqueo). RH ve
  «Posible duplicado» en su ficha y lo une con «Unir las dos candidaturas» (`MergeCandidates`), que no levanta la
  oposición a la IA del que se queda. Repetir la misma vacante con el mismo correo no guarda nada ni manda correo.

- **Lo que no se pide.** El formulario no pide edad, sexo, estado civil, foto ni salud; nunca un certificado de no
  embarazo, y la vacante lleva la declaración fija de no discriminación (C-01 a C-04).
- **Consentimiento.** Aviso de privacidad de la empresa con su versión; casilla obligatoria del proceso, opcional de la
  bolsa de talento y aviso de la IA si está encendida (C-06, C-08).
- **Retención** (`recruitment:block-candidates` 03:05 y `recruitment:delete-candidates` 03:10): al terminar el proceso
  de alguien no contratado corre el plazo de la empresa (6 meses por omisión); al vencer queda **bloqueado** (fuera de
  listas y búsquedas) y tras el bloqueo (30 días) se borra con sus postulaciones, evaluaciones, consentimientos,
  solicitudes, enlaces y archivos. La bolsa de talento corre su propio plazo (2 años) y se pide renovar 30 días antes
  (`recruitment:remind-talent-pool`). La duración del bloqueo y el aviso al borrar están pendientes de decisión (C-07,
  C-09). Quien fue contratado conserva su postulación, ligada al empleado, mientras trabaja ahí;
  `Listeners\TrackEmployment`, con `EmployeeDeactivated`, guarda el día en que se va (leído por `Newcomers`) y el plazo
  corre desde ese día, o lo borra si regresa (`EmployeeReactivated`) (C-07).
- **ARCO** en 20 días naturales (`config/recruitment.php`, `data_request_days`; la ley da 20 hábiles, C-09), con la
  primera por vencer arriba en «Privacidad» (C-09). Lo que pide para corregir u oponerse va cifrado
  (`data_requests.details`). RH atiende la rectificación con «Corregir datos» (nombre y teléfono, nunca el correo) y la
  cancelación con «Cancelar sus datos»: responde, retira lo que seguía en proceso y bloquea todas las fichas de su
  correo hasta que la retención las borra; a quien trabaja en la empresa no. `data_requests.outcome` guarda qué se hizo,
  para la respuesta y para que agregar a la persona a mano no reviva la ficha cancelada.
- **Cifrado en reposo:** las respuestas de la postulación, las notas de las scorecards y el texto extraído del CV. Los
  archivos viven en el disco privado `recruitment_files` detrás de `StorageGuard`.
- **IA de apoyo** (`Agents/`: analizar la vacante, redactar el anuncio, proponer preguntas, áreas de oportunidad y
  evaluar al candidato), todo por `Assistant\Contracts\AiAccess`. Nunca cambia una etapa ni una disposición (C-10); no
  evalúa a quien se opuso ni a quien el aviso no le llegó, y el CV viaja sin nombre, correo, teléfono, CURP, fecha de
  nacimiento ni edad (C-11). A PostHog solo van números, nunca el prompt ni la respuesta.
- **Bitácora** (`RecordAudit`): ver o exportar la ficha o el CV de un candidato, evaluar con IA, decisiones de
  requisición y de oferta, borrados. Los logs `recruitment.*` no llevan CV ni respuestas.
- **Grabación de sesión:** las pantallas de vacante, candidato, ofertas, privacidad, la página pública y el portal del
  jefe están en `UNRECORDED` (`resources/js/lib/session-recording.ts`).
- Las métricas son conteos de procesos, no respuestas anónimas: no aplica el mínimo por grupo.

## Correos

Por `Notifications/` del módulo, con plantilla por empresa y valores por omisión: postulación recibida, cambio de etapa,
invitación a entrevista con `.ics` (y su cancelación, con el `.ics` que la quita del calendario, también a quienes
entrevistan), rechazo (con envío retrasado), oferta, renovación de la bolsa, enlace del candidato, respuesta ARCO,
recordatorios al candidato (entrevista de mañana, `recruitment:remind-interviews` 08:00; oferta por vencer,
`recruitment:remind-offers` 08:05, las que vencen entre el fin del siguiente día hábil y el del segundo), y a RH
requisiciones pedidas, decididas y por atender (`recruitment:remind-requisitions` 08:20). Los jobs
de un correo llevan `tries=3` y `backoff=[60,300]`. Al publicar y cerrar se avisa a Google Indexing API si hay llave
(`RECRUITMENT_GOOGLE_INDEXING_CREDENTIALS`); sin ella no se hace nada (`NullJobIndex`).

**WhatsApp al candidato.** El correo sale siempre; además, `Support/CandidateWhatsApp` manda por WhatsApp el cambio de etapa
y el rechazo (`application_update_v1`), la entrevista agendada, movida de hora, cancelada y de mañana
(`interview_scheduled_v1`, `interview_rescheduled_v1`, `interview_cancelled_v1`, `interview_reminder_v1`) y la oferta enviada y
por vencer (`offer_sent_v1`, `offer_expiring_v1`), solo si: el candidato aceptó WhatsApp para **el celular de su ficha** (casilla
opcional al postularse, o en su seguimiento; RH nunca la marca por él) y no está bloqueado, la plantilla está habilitada, el
WhatsApp de la empresa está abierto con el tema Reclutamiento encendido y cabe en el 80 % del cupo del mes. Si no, queda
`recruitment.candidate_whatsapp_skipped` con la razón. Cambiar el celular (al unir fichas o al rectificar) retira el
consentimiento; retirarlo alcanza todas las fichas de su correo. El botón lleva el código corto de la empresa
(`CareersStatusCode`) a su seguimiento, donde pide un enlace nuevo por correo: nunca un enlace de un solo uso en el WhatsApp.

Cerrar una vacante (a mano o al cubrirse su última plaza) no manda correo: las postulaciones aún en proceso terminan
`closed`, en su etapa, con el paso `closed` en su historia, y desde ahí corre su retención. El tablero las muestra con
las rechazadas («Vacante cerrada») y no se pueden regresar al proceso.

## Humi

`Assistant/Support/Readers/RecruitmentReader` lee `RecruitmentStanding`: pendiente si hay una requisición o una
solicitud ARCO por atender, en curso con vacantes abiertas. La herramienta `GetRecruitmentStatus` (con `TellsLiveFacts`)
dice qué espera y dónde se atiende: vacantes sin rango salarial, postulaciones sin revisar en más de 5 días, ofertas sin
respuesta, ARCO por vencer. Solo conteos: nunca un candidato, un CV ni una vacante por su nombre. Los criterios entran
solos al buscador.

## Demo

`database/seeders/Demo/Stories/RecruitmentStory.php`: una vacante abierta de operadores de producción con alguien en
cada etapa (el de oferta la tiene enviada, esperando respuesta), una operadora eventual que se postula a una plaza de
planta y es contratada en su mismo puesto (Organización la mueve, sin sumar personas; Ingreso abre su expediente), una
vacante de choferes cerrada porque se canceló la ruta y una requisición del jefe de calidad que espera a RH. Candidatos
ficticios, con correo del dominio de la demo y sin celular; ninguna vacante llama a la IA.
