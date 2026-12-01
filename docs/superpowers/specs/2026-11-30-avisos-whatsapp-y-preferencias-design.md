# Avisos por WhatsApp en todos los módulos + preferencias de avisos (diseño)

Estado: **aprobado por Victor el 2026-11-30**, con las seis decisiones de la revisión (§ Decisiones). Rama `claude/avisos-whatsapp`
desde `origin/main` @ c010760fd, un solo PR. Lo coordina la sesión orquestadora: sin push ni PR propios; al terminar, commit y
«lista: <rama> @ <sha>». Revisado por dos revisores (Opus): constructor y huecos contra el código.

## Por qué

Victor probó Gastos en producción: le llegaron correos y ningún WhatsApp, aunque Meta ya aprobó las plantillas (50 enviadas el
2026-11-28, `docs/superpowers/specs/2026-11-28-whatsapp-plantillas-levantamiento.md`). Los logs de PostHog lo confirman:
`expenses.*` sin errores, cero `messaging.*`. Quiere que **todo** aviso con plantilla aprobada salga por WhatsApp y que la
empresa y la persona elijan qué temas reciben por ese canal, sin que nadie se quede sin enterarse.

## Estado actual (verificado en el código)

1. **Gastos, Nuevo ingreso, Reclutamiento** nunca se conectaron: solo correo (`ExpenseNotifier` «by mail only»; README de Gastos
   «Solo correo»). Sus plantillas tampoco están en `Messaging\Support\TemplateRegistry`.
2. **17 plantillas del portal** ya pasan por `WorkerAccess\Contracts\PortalNotices` (attendance_correction, attendance_dispute_answered,
   attendance_mark_corrected, attendance_missing_exit, attendance_week_to_confirm, engagement_feedback, leave_days_expiring,
   leave_days_granted, leave_decision, leave_to_decide, policy_to_confirm, seating_questions, seating_risks, support_waiting,
   telework_answered, telework_invite, telework_reminder), pero `WHATSAPP_PORTAL_NOTICES=false` las tiene en correo porque el texto
   de consentimiento del dueño (`config/whatsapp.php` → `consent`, versión `2026-11-18`) solo cubre invitaciones a encuestas.
3. **Un solo canal.** `ChannelRules::route` devuelve el primer canal encendido que sirve (salvo la demo, que usa todos). Sin fila
   en `CompanyChannels`, el correo va primero: quien tiene correo nunca recibe WhatsApp. `PortalNoticeSender` devuelve
   `$routes['mail'] ?? null`, así que cuando sale WhatsApp no sale correo.
4. **Consentimiento.** `whatsAppOpen` compara la versión aceptada con `config('whatsapp.consent.version')`. Subir la versión apaga el
   WhatsApp de toda empresa hasta que el dueño reacepte; hoy el único aviso es `needsConsent` dentro del formulario de Canales.
5. **Avisos sin disparador** (ni correo): `interview_cancelled_v1` (no hay acción de cancelar entrevista), `interview_reminder_v1`,
   `offer_expiring_v1`, `onboarding_documents_v1`, `onboarding_documents_reminder_v1`, `first_day_reminder_v1`,
   `expense_return_due_v1` (a la persona; `cancelledOwing` solo avisa a contabilidad), `expense_paid_v1` (`MarkPaid` no avisa),
   `custom_survey_extended_v1` (`ExtendApplication` no avisa).
6. **MARKETING.** Meta reclasificó 7: trauma_invite, leave_days_granted, support_waiting, telework_reminder, telework_invite,
   seating_questions, engagement_feedback. El código no lo sabe: `TemplateCategory` solo tiene Utility y Authentication,
   `TemplateDefinition` siempre es Utility y Billing tiene un solo costo (UTILITY, 0.17 MXN). El error 131049 (límite de marketing)
   se mapea a `EcosystemBlocked`, que no cae a correo.
7. **`engagement_invite_v2`** está registrada pero Clima sigue mandando `engagement_invite_v1` (`EngagementInvitationLinks.php:23`).
8. **Cupo.** Avisos e invitaciones comparten el cupo mensual de WhatsApp del plan (1000). `reserve` lanza excepción (un
   lanzamiento NOM-035 falla); `tryReserve` cae a correo.
9. **Preferencias:** no existen. Solo STOP/ALTA (`HandleMetaEvents`) apaga todo el WhatsApp de un número.
10. **Usuarios con cuenta** (contabilidad, dueño, RH) no tienen celular: `ExpenseToAccounting`, `ExpenseOverdueAlert`,
    `ExpenseNeedsOwner` y similares solo pueden ir por correo.
11. Correos a personas del Roster sin plantilla: `Leave/Notifications/RequestCancelled` (al jefe) y
    `Engagement/Notifications/ManagerFeedbackReady`. Siguen solo por correo (fuera de alcance; anotado).
12. Hallazgo 3 del levantamiento (Ley Silla y trauma con `survey_invite_v1`) ya está corregido en main.

## Decisiones (Victor, 2026-11-30)

1. **WhatsApp se suma al correo en los avisos.** Todo aviso (no invitación) sale por correo a quien tiene correo, siempre, y
   además por WhatsApp cuando aplica. Las invitaciones con enlace de un solo uso (NOM-035, clima, Ley Silla, encuestas
   personalizadas, portal) siguen con la regla actual de un canal.
2. **Se construyen en este PR los avisos sin disparador** (§ Avisos nuevos), cada uno con su correo, su tarea programada si aplica
   y su WhatsApp.
3. **MARKETING (enmendada el 2026-11-30): no se crea ninguna plantilla nueva.** Las 7 que Meta tomó como MARKETING salen como
   están (ya aprobadas). El registro conoce la categoría, Billing las cobra a la tarifa de MARKETING y un 131049 cae a correo (que
   de todos modos ya salió, decisión 1).
4. **Por omisión, todos los temas encendidos** por WhatsApp en una empresa que nunca abrió «Avisos». La pantalla muestra el costo
   aproximado por tema. Los avisos se detienen al **80 % del cupo mensual**, que queda para invitaciones y lanzamientos.
5. **Candidatos:** casilla de WhatsApp en la solicitud pública (opcional, sin marcar). Si RH captura a alguien a mano, no recibe
   WhatsApp hasta que lo acepte en su página de estado. Victor aprueba en el PR el texto de la casilla y el ajuste al aviso de
   privacidad.
6. **Usuarios con cuenta, fuera de alcance:** siguen por correo. Trabajo aparte si se quiere (celular en «Mi perfil»).

## Objetivos

1. Toda plantilla aprobada que avisa a una persona trabajadora o candidata se usa.
2. Consentimiento del dueño con texto nuevo y versión nueva; respuestas de STOP/ALTA sin «invitaciones»; desaparece el interruptor
   `WHATSAPP_PORTAL_NOTICES` (sustituido por la lista de plantillas aprobadas).
3. Preferencias en dos capas: empresa (por tema: WhatsApp sí/no y «la persona puede apagarlo») y persona (portal → Mis avisos).
4. Humi sabe el estado de WhatsApp de la empresa y sus temas (conteos y estados, nunca personas).

## No objetivos / anti-objetivos

- Nadie se queda sin aviso por culpa de una preferencia: el correo de los avisos nunca se apaga.
- STOP/ALTA igual (lo exige Meta).
- Sin WhatsApp a usuarios con cuenta, sin SMS, sin push nuevo, sin WhatsApp en Denuncias (anonimato).
- Sin lista de «quién apagó qué»: solo conteos por tema (evita paginar y exponer personas).

## Mecánica de envío

- **Avisos** (`PortalNotices`): el módulo manda **siempre** el correo si la persona tiene correo. `PortalNoticeSender` decide
  aparte el WhatsApp: persona activa con celular alcanzable, WhatsApp de la empresa abierto (encendido + versión vigente),
  tema encendido por la empresa, tema no apagado por la persona (si puede), plantilla habilitada (no MARKETING pendiente), cupo de
  avisos por debajo del 80 %. El contrato cambia a algo como `send(PortalNotice): void` + el módulo manda su correo; los 17 usos se
  ajustan. Si el WhatsApp falla para siempre, el correo ya salió: `PortalNoticeUndelivered` deja de pedir correo y solo queda el
  log (quien no tiene correo ni WhatsApp no tiene otro canal).
- El orden de canales de `CompanyChannels` deja de afectar a los avisos; sigue rigiendo invitaciones.
- **Invitaciones**: igual que hoy, pero `ChannelPicker::route(..., $whatsAppAllowed)` recibe además el tema para que una empresa
  que apagó «Encuestas» por WhatsApp no las mande. Las llamadas que deciden canal antes de despachar (Disclosure
  `RequestAcknowledgments`, Seating `RequestAcknowledgmentsForCenter`, Telework `RequestAcknowledgements` y `RegisterAspirant`)
  usan la misma regla para que el reparto de cupo coincida.
- **Demo:** sigue mandando por todos los canales, respetando la preferencia de la persona (test en `DemoChannelRulesTest`).
- Notificaciones de tareas nocturnas se retrasan con `PortalNotice::morning`.
- Enmiendas (Victor, 2026-11-30, preflight del plan):
  (a) si se agota el cupo de correo, el WhatsApp de un aviso sale igual (solo se retiene el correo);
  (b) el aviso de documentos de nuevo ingreso se retrasa 5 minutos tras abrir el expediente;
  (c) cancelar entrevista manda el ICS de cancelación a los entrevistadores, solo por correo.

## Temas

Tema `NoticeTopic` (inglés) como valor público en `Data` (solo `Contracts`, `Events` y `Data` cruzan módulos). Cada plantilla de aviso declara su tema y si es **obligatoria** (no se puede
apagar por la persona). Regla: obligatoria = la plantilla no lleva el botón «Dejar de recibir», o tiene plazo legal, o le toca a un
jefe decidir.

| Tema | Plantillas | La persona puede apagarlo (por omisión) |
|---|---|---|
| Asistencia | attendance_week_to_confirm, attendance_missing_exit, attendance_mark_corrected, attendance_correction | sí |
| | attendance_dispute_answered | no (obligatoria) |
| Vacaciones | leave_decision, leave_days_granted, leave_days_expiring | sí |
| Gastos | expense_rejected, expense_advance_released, expense_approved, expense_paid, expense_settled, expense_receipt_rejected, expense_proof_due | sí |
| | expense_proof_overdue, expense_return_due | no |
| Le toca aprobar | leave_to_decide, expense_to_approve | no |
| Documentos y políticas | policy_to_confirm, seating_risks, seating_questions, telework_invite, telework_reminder, telework_answered | no |
| Encuestas (resultados) | engagement_feedback | sí |
| Bienestar | support_waiting | no |
| Nuevo ingreso | onboarding_documents, onboarding_documents_reminder, onboarding_document_rejected, contract_to_acknowledge, first_day_reminder | no |
| Reclutamiento (candidatos) | application_update, interview_scheduled/rescheduled/cancelled/reminder, offer_sent, offer_expiring | lo decide la casilla del candidato |

Fuera de temas: Acceso (`worker_invite`, `access_link`, `key_registered`, `proof_code`) e invitaciones a encuestas, que la empresa
controla con un tema propio «Invitaciones a encuestas» (solo capa empresa; la persona no lo apaga: plazos NOM-035).
La empresa puede apagar por WhatsApp cualquier tema (sale solo por correo); «la persona puede apagarlo» solo se ofrece en los temas
no obligatorios. Sin fila = encendido y abierto a la persona según la columna.

## Avisos nuevos (decisión 2; cada uno con correo + WhatsApp + tests)

| Aviso | Disparador | Destinatario |
|---|---|---|
| `expense_paid_v1` | `MarkPaid` | persona |
| `expense_return_due_v1` | anticipo aprobado con saldo a devolver, o `cancelledOwing` | persona (además de contabilidad, que ya se avisa) |
| `custom_survey_extended_v1` | `ExtendApplication` | quienes no han contestado, como invitación con su mismo token |
| `interview_cancelled_v1` | acción nueva «Cancelar entrevista» en Reclutamiento | candidato |
| `interview_reminder_v1` | tarea diaria: entrevistas de mañana, a las 8:00 (hora de la empresa) del día anterior | candidato |
| `offer_expiring_v1` | tarea diaria: ofertas que vencen en 2 días hábiles | candidato |
| `onboarding_documents_v1` | al abrirse el expediente de nuevo ingreso, **después** de la invitación al portal (sin portal no hay a dónde llegar) | persona |
| `onboarding_documents_reminder_v1` | tarea diaria: documentos pendientes cada 3 días hábiles, máximo 2 recordatorios | persona |
| `first_day_reminder_v1` | tarea diaria: el día hábil anterior al primer día (`Onboarding/Support/FirstDay`) | persona |

Los días y horas de arriba son decisión del diseño; van a `docs/normas/reclutamiento/criterios.md` y a los criterios de nuevo
ingreso antes del código (los criterios mandan).

## Gastos: mapeo

`ExpenseDecided` y compañía se reestructuran como `Leave/Jobs/RequestToDecide` (correo + `PortalNotices`); dejan de regresar en
silencio cuando la persona no tiene correo.

| Caso | Plantilla | `{{monto}}` / otros |
|---|---|---|
| Le toca al jefe | `expense_to_approve_v1` | `amount_cents` |
| Rechazada | `expense_rejected_v1` | `amount_cents` |
| Anticipo liberado | `expense_advance_released_v1` | `released_cents`; `{{fecha}}` = `proof_due_on` |
| Reembolso aprobado | `expense_approved_v1` | `ProofClosing::toPay` |
| Reembolso pagado | `expense_paid_v1` | lo pagado |
| Debe devolver | `expense_return_due_v1` | `ProofClosing::owed` |
| Liquidado | `expense_settled_v1` | `{{forma}}`: «comprobación completa», «devolución», «descuento por nómina» o «registro como ingreso» según el camino (`ProofClosing::settle`, `ConfirmReturn`, `OverdueResolution`) |
| Comprobación por vencer / vencida | `expense_proof_due_v1` / `expense_proof_overdue_v1` | monto, `proof_due_on` |
| Comprobante rechazado | `expense_receipt_rejected_v1` | — |

Botones: `PortalCode` solo acepta rutas GET del portal sin parámetros extra, así que llevan a `portal.expenses.show` (persona) o
`portal.expenses.team.show` (jefe), no al detalle de la solicitud.

## Reclutamiento

- Celular en `Candidate.mobile` (E.164). Consentimiento: nuevo `ConsentPurpose` versionado con el aviso de privacidad del candidato;
  casilla en `ApplyRequest`; en `AddCandidateRequest` no hay casilla (RH no consiente por la persona); la página de estado permite
  aceptarlo o retirarlo. `MergeCandidates` conserva el consentimiento más reciente.
- Botón: código corto propio de Reclutamiento, por empresa, no PortalCode, que lleva a `careers.status.show`, donde se pide un enlace nuevo por
  correo (el correo del candidato es obligatorio). Nunca un token de un solo uso dentro del WhatsApp.
- El texto del dueño no cubre a candidatos (que escriben su propio número): la casilla es su consentimiento.

## Encuestas personalizadas

Recordatorios y ampliación van como **invitación** (`InvitationReference` + `ChannelPicker`), reenviando el mismo token, no por
`PortalNotices`. Se registran `custom_survey_reminder_anonymous_v1`, `custom_survey_reminder_identified_v1` y
`custom_survey_extended_v1`. Anonimato intacto: la invitación sigue sin ligarse a la respuesta.

## Consentimiento del dueño

- Texto nuevo (aprobado por Victor el 2026-11-30): «Declaro que las personas cuyo celular {empresa} registra en Humetría aceptaron
  recibir por WhatsApp, desde el número de Humetría, las invitaciones a sus encuestas y los avisos de sus trámites (asistencia,
  vacaciones, gastos, documentos y nuevo ingreso), y que pueden darse de baja respondiendo STOP.» Versión `2026-12-01` (o la fecha
  del merge).
- Respuestas a STOP/ALTA: «mensajes» en lugar de «invitaciones».
- Al subir la versión (decisión del diseño, sin clientes todavía): pendiente para el dueño en «Pendientes» y banner en Canales
  («WhatsApp en pausa: acepta el texto nuevo»), correo único al dueño de cada empresa con WhatsApp encendido, y Humi lo sabe.
  La demo reacepta al preparar sesión (ya lo hace); se documenta en `docs/operations/demo.md` que una sesión preparada antes del
  deploy se vuelve a preparar.

## MARKETING y cobro

- `TemplateCategory::Marketing`; `TemplateDefinition` con categoría. Sin `_v2` nuevas en Meta.
- `config/whatsapp.php`: lista `templates.enabled` = las plantillas aprobadas en Meta (incluidas las 7 MARKETING), sustituye
  `portal_notices`; una variable de entorno puede sumar plantillas.
- Billing: costo por categoría (`config/billing.php` → `whatsapp.costs` por categoría; MARKETING con su tarifa de México, supuesto
  por confirmar).
- 131049 → causa que cae a correo.
- Clima pasa a `engagement_invite_v2`.

## Cupo

`WhatsAppQuota` expone el uso del mes; los avisos solo reservan si el uso queda por debajo del 80 % del cupo del plan (o del tope
del dueño). Invitaciones y lanzamientos usan el 100 %. Sin cupo, el aviso va solo por correo (que ya salió). Log
`worker_access.notice_whatsapp_skipped` con la razón (sin persona).

## Pantallas

- **Empresa:** sección «Avisos» dentro de Canales (Tenancy, junto a `CompanyChannels`, solo el dueño — `manage-members`), en el hub
  de Configuración de la empresa. Tabla por tema: WhatsApp sí/no, «la persona puede apagarlo» (deshabilitado en obligatorios),
  costo aproximado al mes y cuántas personas lo apagaron (conteo). Cambios a la bitácora (`RecordAudit`) y log
  `tenancy.notice_topics_saved`.
- **Persona:** «Mis avisos» en el portal, junto a `portal.push.show` (`routes/notifications-portal.php`), en un `*-portal.php`.
  Interruptor de WhatsApp por tema abierto; obligatorios sin interruptor con «Tu empresa te los manda siempre»; si no tiene
  celular registrado, la página lo dice y no muestra interruptores. Log `worker_access.notice_preferences_saved`.
- Parten de Canales y de la página de avisos push existentes; claro, oscuro, 375 px; artefacto de diseño (Design canvas del DS
  Humetría) antes de construir, enlace a Victor.

## Datos

- `company_notice_topics` (Tenancy): `tenant_id`, `topic`, `whatsapp_enabled`, `person_can_mute`; unique (tenant, topic).
- `worker_notice_mutes` (WorkerAccess): `tenant_id`, `employee_id`, `topic`; unique. Solo filas de temas apagados.
- Ambas con `BelongsToCurrentTenant`, FK, aislamiento A/B por consulta y por URL (404).
- Consentimiento del candidato: en las tablas de consentimiento de Recruitment.

## Humi

Lector en `Assistant/Support/Readers` (por contrato de Tenancy): WhatsApp encendido, versión aceptada vigente o en pausa, temas
apagados y cuántas personas silenciaron cada tema. Se ajusta `ModuleCoverageTest` si cambia alguna exención (Messaging y
WorkerAccess siguen exentos; el lector es de Tenancy).

## Documentos que son código (mismo PR)

`docs/normas/gastos/criterios.md` (avisos «por correo»), `app/Modules/Expenses/README.md`, `docs/normas/reclutamiento/criterios.md`,
criterios de nuevo ingreso, `docs/operations/whatsapp.md`, `docs/operations/demo.md`, README de Messaging y WorkerAccess.

## Pruebas que exige el repo

TenantScopedModelsTest, RouteSecurityTest, FormRequestAuthorizationTest, BrowserCoverageTest (`visitPage` de las dos páginas),
`lang/es/validation.php`, ArchitectureTest (solo contratos entre módulos), ExportTemplates (ejemplos nuevos en
`TemplateRegistry::EXAMPLES`: `monto`, `forma`, `cuantos`, `vacante`, `hora`, iguales a los enviados a Meta), log-privacy
(nada de celulares ni respuestas en logs). TDD estricto; pruebas acotadas mientras se trabaja; suite completa, navegador y mutación
solo con turno del orquestador (mutación con `APP_URL=http://localhost`).

## Lo que queda al constructor

Nombres exactos de clases y tablas; en qué módulo vive `NoticeTopic` (Messaging o Tenancy, en `Data`); el orden de commits (uno
por comportamiento).
