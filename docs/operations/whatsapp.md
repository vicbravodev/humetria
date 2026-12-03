# WhatsApp: operación

WhatsApp es un canal de salida de Humetría (módulo `Messaging`): un solo número, con su nombre y su logo, manda por todas
las empresas, solo con plantillas: invitaciones a encuestas y avisos de los trámites de la persona (asistencia, vacaciones,
gastos, documentos, nuevo ingreso) y del candidato (reclutamiento). Casi todas son UTILITY; Meta tomó como MARKETING 7 de las
que se envían y 3 invitaciones v1 ya retiradas (§4 bis). `proof_code_v1` no está en Meta: el código de prueba va por correo.
No hay publicidad, no hay conversaciones. Diseño y decisiones: `docs/superpowers/specs/2026-11-18-whatsapp-channel.md` y,
para los avisos, `docs/superpowers/specs/2026-11-30-avisos-whatsapp-y-preferencias-design.md`. El correo se maneja aparte
(`docs/operations/resend-webhook.md`).

## 1. Interruptores

| Variable | Qué hace |
|----------|----------|
| `WHATSAPP_ENABLED` | `false` por omisión: la función no existe en ese despliegue (gateway nulo, el ajuste de canales no ofrece WhatsApp). Se enciende al último, después de la Fase 3. |
| `WHATSAPP_PAUSED` | Parada de emergencia: ningún mensaje sale para ninguna empresa, sin quitar la función. Los mensajes quedan `paused` y no se reenvían solos. |
| `WHATSAPP_TEMPLATES_ENABLED` | Plantillas que se suman, separadas por coma, a las que el código ya sabe aprobadas (`config/whatsapp.php`, `templates.enabled`). Vacía por omisión. Ver §4 bis. |
| `WHATSAPP_WORKER_INVITE` | La invitación al portal (`worker_invite_v2`) sale también por WhatsApp. `false` por omisión. |

Además hay una **pausa automática**: `messaging:watch-failures` (cada 5 minutos) abre una pausa de toda la función cuando,
en la ventana, los bloqueos y reportes de spam llegan al umbral. Solo la quita un operador con `messaging:resume`, después
de revisar por qué. Los valores están en `config/whatsapp.php` (`auto_pause`: 5 %, 50 mensajes, 60 minutos; supuestos por
confirmar por Victor antes de la Fase 3). El tope mensual de la plataforma (`WHATSAPP_PLATFORM_MONTHLY_CAP`) abre la misma
clase de pausa. Quitar una pausa **no reenvía nada**.

## 2. Alta en Meta y secretos en Dokploy

1. En Meta Business: la app con el caso de uso de mensajería de WhatsApp Business, el número de Humetría y un usuario de
   sistema con token permanente.
2. Secretos en Dokploy (nunca en el repositorio): `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`,
   `WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN`, y las claves del hash del teléfono en `MESSAGING_RECIPIENT_KEYS`
   (`1:<base64>,2:<base64>`). `WHATSAPP_API_VERSION` es la versión de la Graph API (`v23.0` por omisión).
3. Después de cargar los secretos, el webhook de Meta (y, además, **suscribir la app al WABA** con `POST /{waba}/subscribed_apps`: sin eso no llega ningún evento, ver `docs/operations/whatsapp-validacion.md`): dirección `https://<dominio>/webhooks/whatsapp`, el token de
   verificación es `WHATSAPP_VERIFY_TOKEN`, y se suscribe el campo `messages` (y `phone_number_quality_update`). La
   firma `X-Hub-Signature-256` de cada POST se comprueba con el secreto de la app sobre el cuerpo crudo.
4. Las plantillas (es_MX) se envían a Meta para su aprobación; su texto, tal como se mandó, está en `TemplateRegistry`. Las
   primeras fueron `survey_invite_v1` (NOM-035) y `engagement_invite_v1`; clima manda hoy `engagement_invite_v2` (la v1
   quedó registrada como se envió). La lista de todas, con su estado en Meta, está en
   `docs/superpowers/specs/2026-11-28-whatsapp-plantillas-levantamiento.md`; cuáles salen, en §4 bis.
5. La app de Meta se publica al final.

## 3. Rotación

- **Token de acceso** (`WHATSAPP_ACCESS_TOKEN`): se crea el nuevo en Meta, se cambia en Dokploy, se reinicia.
- **Secreto de la app**: se pone el nuevo en `WHATSAPP_APP_SECRET` y el anterior en `WHATSAPP_APP_SECRET_PREVIOUS`; se aceptan
  los dos mientras dura la rotación. Cuando Meta ya firma con el nuevo, se vacía el anterior.
- **Claves del hash** (`MESSAGING_RECIPIENT_KEYS`): se **agrega** una versión nueva (`3:<base64>`) y se conservan las
  anteriores. Una clave no se quita mientras exista una baja o un mensaje con su versión: como solo se guarda el hash y nunca
  el teléfono, no se puede recalcular. Las filas nuevas usan la versión mayor.

## 4. Límites, costo y topes

- `WHATSAPP_MAX_PER_SECOND` (envíos por segundo, a verificar contra el límite vigente del número), la cola `whatsapp` de
  Horizon (`supervisor-whatsapp`) y el limitador del job; un 429 de Meta reintenta con backoff sin perder la reserva.
- `WHATSAPP_DAILY_CAP_PER_COMPANY`: tope diario por empresa; al llegar, el envío espera al día siguiente
  (`whatsapp.daily_cap_reached`).
- Techo mensual por plan y tope del dueño: `billing.versions.v1.plans.{plan}.quotas.whatsapp` y el ajuste «Canales de
  comunicación». Cada mensaje aceptado se cobra: el cupo del plan no son mensajes incluidos, es el techo del mes. El tope que
  elige el dueño lo reemplaza, más bajo o más alto (de 1 a 20,000); sin tope propio rige el del plan, y sin plan no hay
  WhatsApp (`LedgerWhatsAppQuota`). El tope diario por empresa y el mensual de la plataforma siguen frenando por encima de
  ambos. Costo de Meta (por categoría de plantilla: UTILITY o MARKETING) y margen: `billing.whatsapp` (supuestos por confirmar). Cada línea de uso guarda el costo y el
  precio; el estado de cuenta suma «Mensajes de WhatsApp» del mes anterior (a mes vencido: el borrador de diciembre se hace el
  1 de diciembre y cobra los mensajes de noviembre) y `PlatformOverview` muestra el margen del mes.

## 4 bis. Plantillas habilitadas y avisos

**Qué sale.** Una plantilla sale por WhatsApp solo si está registrada en `TemplateRegistry` y su nombre está en
`whatsapp.templates.enabled`: las que Meta aprobó (la lista `$approved` de `config/whatsapp.php`, las MARKETING incluidas)
más las de `WHATSAPP_TEMPLATES_ENABLED`. Si no, su mensaje va por correo. Cuando Meta aprueba una plantilla nueva:

1. Se agrega su nombre a `WHATSAPP_TEMPLATES_ENABLED` en Dokploy (`nombre_v1,otra_v1`) y se reinicia: sale desde ese momento,
   sin deploy.
2. En el siguiente PR se pasa a `$approved` y se quita de la variable. Nunca se agrega una plantilla que Meta no aprobó: su
   envío fallaría con `TemplateNotApproved`.

**`proof_code_v1` (AUTHENTICATION) no está en Meta** (revisión del 2026-12-01): está registrada en `TemplateRegistry` como la
definición por someter, pero fuera de `$approved`; el código de prueba del portal sale por correo (`SendProofCode`, que hoy
solo conoce el correo). Que Meta la apruebe no basta: mandarlo por WhatsApp pide además el cambio en `SendProofCode`.

**Invitaciones y avisos.** Las invitaciones a encuestas y los enlaces de acceso de un solo uso siguen saliendo por **un solo
canal**, el primero que sirve en el orden de la empresa (en la demo, por todos). Los avisos de trámites salen **siempre por
correo** a quien tiene correo y, **además**, por WhatsApp (`WorkerAccess\Contracts\PortalNotices`) si: la persona está activa,
la plantilla está habilitada, el WhatsApp de la empresa está abierto y su celular es válido y sin baja, la empresa no apagó el
tema por WhatsApp, la persona no lo apagó (si el tema lo permite) y cabe en el cupo (abajo). Si no, queda
`worker_access.notice_whatsapp_skipped` con la razón (`inactive`, `template_disabled`, `closed`, `muted`, `quota`), sin
persona. La empresa configura sus temas en Canales → Avisos y la persona los suyos en el portal → Mis avisos. A los
candidatos de Reclutamiento les llega WhatsApp solo si marcaron la casilla al postularse (o la aceptaron en su seguimiento),
para el celular de su ficha.

**Cupo de los avisos.** Un aviso solo aparta su mensaje si el uso del mes queda por debajo del 80 % del techo (el cupo
del plan o el tope del dueño; `WhatsAppQuota::NOTICE_PERCENT`). Pasado eso, el aviso va solo por correo y el resto del cupo
queda para invitaciones y lanzamientos, que usan el 100 %. Los candidatos de Reclutamiento siguen la misma regla.

**MARKETING.** Meta tomó como MARKETING 7 plantillas que se envían (`trauma_invite_v1`, `engagement_feedback_v1`,
`seating_questions_v1`, `telework_invite_v1`, `telework_reminder_v1`, `support_waiting_v1`, `leave_days_granted_v1`) y 3
invitaciones v1 que ya nadie manda (`seating_invite_v1`, `engagement_invite_v1`, `worker_invite_v1`, reemplazadas por su v2
UTILITY; siguen registradas y aprobadas, tal como se sometieron). Las 7 salen igual, pero cada mensaje
se cobra a la tarifa MARKETING (`billing.whatsapp.costs`, por categoría; supuesto por confirmar). Meta limita cuántos mensajes
MARKETING recibe cada persona: el error **131049** (`FailureCause::MarketingLimited`) es de esa persona, no del número: no
cuenta para la pausa automática, y una invitación que lo recibe cae a correo (un aviso ya mandó su correo).

**Conversaciones de demo** (`app/Modules/Conversations/README.md`). `demo_followup_v1` y `team_new_message_v1` se
sometieron como UTILITY y `demo_resume_v1` como MARKETING, en revisión de Meta desde el 2026-12-02. Cuando Meta las
apruebe:

1. Se agregan a `WHATSAPP_TEMPLATES_ENABLED` (`demo_followup_v1,demo_resume_v1,team_new_message_v1`, junto a las que ya
   tenga) y se reinicia, como cualquier otra plantilla (arriba).
2. En el mismo PR que las pasa a `$approved`, su categoría en `TemplateRegistry` queda como la que **Meta asignó**, no
   la que se sometió: si Meta toma una como MARKETING, se cobra así, y `PrivacyNoticeMatchesCodeTest` exige decidirlo
   a propósito.

**Antes de encenderlas**, en staging: se revisan los payloads reales de Meta (mensajes, estados, botones) y se manda y
recibe un audio y un video reales, que se descargan y se oyen o ven en la consola.

**No se regresa a una versión anterior** a la de las conversaciones (migración `2027_02_23_100000_add_scope_to_messaging_opt_outs`)
una vez que existe el primer STOP de una conversación: el código anterior no conoce el alcance `chat` y leería cada una
como una baja global de todas las empresas, y el ALTA las borraría. Si hay que regresar, primero se corrige hacia adelante.

Mientras no estén aprobadas, iniciar una conversación o retomarla se rechaza con «Meta está revisando la plantilla» y el
equipo no recibe avisos por WhatsApp (sí por correo).

**El texto que acepta el dueño.** El dueño acepta el texto de `whatsapp.consent` al encender WhatsApp en Canales. Al subir
`whatsapp.consent.version` (hoy `2026-12-01`), el WhatsApp de cada empresa que aceptó otra versión queda **en pausa** hasta que
su dueño acepte el texto nuevo: lo ve en Pendientes y en Canales, y Humi lo sabe. `tenancy:ask-whatsapp-consent` (diario,
09:30 hora de México) le manda al dueño un correo, una sola vez por versión (`tenancy.whatsapp_consent_asked`); nunca a la
demo, que vuelve a aceptar el texto al preparar cada sesión, ni con `WHATSAPP_ENABLED=false`. Se puede correr a mano después
del deploy que sube la versión; correrlo dos veces no repite correos.

## 5. Conciliación mensual

Cuando llega la factura de Meta: `billing:whatsapp-reconcile 2026-11`. Imprime, por empresa, los mensajes cobrados, los
que nunca se entregaron y el crédito sugerido en centavos, y el costo total de la plataforma del mes para compararlo con la
factura. El crédito lo aplica el operador con el ajuste del estado de cuenta (`AdjustStatement`), con la razón
«Crédito WhatsApp {mes}». Un crédito no puede pasar de lo que falta por pagar del estado: si ya se pagó, se revierte el
pago, se emite el crédito y se vuelve a registrar el pago (con la misma referencia); lo que sobre queda sin aplicar, a favor,
para el siguiente estado de cuenta. Lo que Meta cobre de más lo absorbe Humetría. Cada noche `billing:release-holds` libera las
reservas que nadie usó.

## 6. Calidad del número

El log `whatsapp.quality_changed` (nivel warning) avisa un cambio de calidad del número (campo
`phone_number_quality_update` del webhook): revisar en el administrador de WhatsApp qué empresa lo causó y, si hace falta,
`WHATSAPP_PAUSED=true`. El número es compartido: las quejas de una empresa bajan la calidad para todas.

## 7. Retención y derechos de las personas

- `messaging:purge` (diario, 03:25 hora de México) borra los mensajes y su historial con más de
  `MESSAGING_RETENTION_MONTHS` (12 por omisión) y los eventos de proveedor con más de 7 días. Nunca borra las bajas.
- `messaging:forget` (a mano) pide el teléfono en un campo oculto y borra todos los mensajes escritos a ese teléfono, en todas
  las empresas, con su historial (derechos ARCO). No borra la baja. Los correos no guardan dirección ni huella: se van con la
  retención.
- `conversations:purge` (diario, 03:35 hora de México) borra las conversaciones de demo con 12 meses
  (`conversations.retention_months`) o más desde su último mensaje, con sus mensajes y archivos. Sale con 1
  (`schedule.command_failed`) si el disco no borró los archivos de alguna: esa se queda entera para la noche siguiente.
  `messaging:forget` borra también la conversación del teléfono. Ninguna borra la baja de alcance `chat` (el STOP).
- Los archivos de las conversaciones van en `CONVERSATION_FILES_DISK`: en producción `r2`, como dice
  `.env.production.example`. Cada mensaje recuerda el disco de su archivo: la purga y `messaging:forget` borran la carpeta
  de la conversación en cada disco que usan sus mensajes y en el configurado. Si se cambia, el disco anterior se queda en
  `config/filesystems.php` hasta que se purguen sus conversaciones: con un disco que ya no existe, la conversación se queda.
- `messaging:reconcile-unknown` (cada hora) cierra como `unresolved` los mensajes sin estado después de 24 horas;
  `messaging:replay-orphans` (cada minuto) aplica los estados que llegaron antes del id de su mensaje.

## 8. Orden de las fases

1. **Fase 1, local**: gateway falso y `Http::fake()` (el PR).
2. **Fase 2, con Victor y paso a paso** (hecha en parte el 2026-11-18: `docs/operations/whatsapp-validacion.md`): (a) el número de prueba de la app, con hasta 5 destinatarios: un mensaje llega,
   el webhook recibe `sent`, `delivered` y `read`, un STOP crea la baja y llega el texto de confirmación, y un ALTA la elimina y llega el suyo (texto libre dentro de las 24 h: confirmar con el sandbox); se confirma el formato del teléfono (`52` + 10
   dígitos). (b) El ping del webhook desde el panel de Meta. (c) El número real, con las dos plantillas aprobadas.
3. **Fase 3, producción**: con las tres salidas de la Fase 2 y los supuestos confirmados; los secretos primero, después el
   callback en Meta y `WHATSAPP_ENABLED` al último.
