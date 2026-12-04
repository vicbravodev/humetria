# Messaging (WhatsApp y eventos de correo)

Solo **transporte**: el gateway hacia WhatsApp (Cloud API de Meta, un número central de Humetría, plantillas UTILITY, 9 que se
envían como MARKETING (dos de las conversaciones de demo) y 3 invitaciones v1 retiradas que Meta también tomó como MARKETING; `proof_code_v1` está
registrada pero no en Meta, y el código de prueba va por correo), los webhooks de Meta y de Resend, el registro de plantillas, el consentimiento y el historial de estados de cada
mensaje. El módulo que manda un aviso (Campaigns, Engagement, Surveys…) sigue eligiendo sus canales en su propio `via()`. Diseño completo:
`docs/superpowers/specs/2026-11-18-whatsapp-channel.md`; los avisos de trámites y sus temas:
`docs/superpowers/specs/2026-11-30-avisos-whatsapp-y-preferencias-design.md`. Operación: `docs/operations/whatsapp.md`.

## API pública (solo `Contracts`, `Events` y `Data`)

| Contrato             | Para qué                                                                                                                                                                                                                            |
| -------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `WhatsAppGateway`    | `send(OutboundMessage)` y `sendText(to, body)`: `SendOutcome` (Cloud API, nulo con `WHATSAPP_ENABLED=false`, falso en pruebas)                                                                                                      |
| `ChannelConsent`     | `canSend(tenantId, channel, phone)`: canal activo con opt-in vigente y sin baja                                                                                                                                                     |
| `ChannelPicker`      | un solo canal por persona (el de menor preferencia entre los activos con dato de contacto); en la demo, todos los que sirven. Con un tema (`Tenancy\Data\NoticeTopic`), WhatsApp solo si la empresa lo dejó encendido para ese tema |
| `TemplateCatalog`    | `enabled(key)`: la plantilla está registrada y habilitada (`whatsapp.templates.enabled`); `notice(key)`: su tema y si es obligatoria                                                                                                |
| `TracksDelivery`     | la notificación dice a qué invitación pertenece, para seguir su entrega                                                                                                                                                             |
| `InvitationLinks`    | cada módulo entrega el enlace y los parámetros de su plantilla (Campaigns, Engagement, Surveys, WorkerAccess y sus avisos del portal)                                                                                               |
| `DeliverySummary`    | agregados por canal de una campaña o encuesta (mínimo de 5); aceptados por tema de aviso y categoría (costo de «Avisos»)                                                                                                            |
| `DeliveryOutcomes`   | cuáles mensajes no se entregaron, para la conciliación de Billing                                                                                                                                                                   |
| `PlatformDeliveries` | la consola de la plataforma: conteos por canal y por plantilla, empresas con 5 o más rechazos, último webhook, conexión y bajas                                                                                                     |
| `WhatsAppChat`       | WhatsApp como conversación (lo usa Conversations): plantilla, texto, archivo, leído, descarga, encendido (`enabled`: `WHATSAPP_ENABLED`), pausa y baja (`optedOut` ve las dos clases de baja)                                       |
| `ChatInbox`          | lo implementa Conversations (Messaging liga uno nulo con `bindIf`): recibe entrantes y estados, cuenta su tráfico para la pausa y olvida un teléfono                                                                                |

Los contratos se agregan en el commit que los usa; el diseño fija sus firmas.

## Plantillas

`Support/TemplateRegistry` guarda los textos tal como se mandaron a Meta (`docs/superpowers/specs/2026-11-28-whatsapp-plantillas-levantamiento.md`).
La plantilla de cada mensaje la decide quien lo manda (`InvitationReference::$template`: un recordatorio, el tipo de campaña, un aviso)
y queda en la entrega; sin ella, la del tipo de invitación. Cada plantilla lleva su categoría de Meta (`TemplateCategory`:
UTILITY o MARKETING), con la que Billing cobra el mensaje, y la de un aviso su tema (`NoticeTopic`) y si es obligatoria.

Una plantilla sale solo si está en `whatsapp.templates.enabled`: las que Meta aprobó (`config/whatsapp.php`) más las de
`WHATSAPP_TEMPLATES_ENABLED`; si no, el módulo manda el correo. Si Meta la rechaza al enviar, el envío falla con
`TemplateNotApproved` y cae a correo. El error 131049 (límite de Meta de mensajes MARKETING por persona) es
`FailureCause::MarketingLimited`: cae a correo y no cuenta para la pausa automática.

## Rutas (`routes/messaging.php`)

`GET|POST /webhooks/whatsapp` y `POST /webhooks/resend`. El proveedor no tiene cuenta: la **firma del cuerpo crudo** es la
credencial (se verifica antes de procesar nada). Sin sesión ni cookies, con throttle por dirección (`messaging-webhooks`) y
tamaño máximo (`LimitWebhookBody`).

## Baja y alta por mensaje (decisión de Victor, 2026-11-18)

La persona escribe al número de Humetría: **STOP/BAJA/ALTO/CANCELAR** (o toca «Dejar de recibir») crea su baja (`RecordOptOut`);
**ALTA/START** la elimina (`LiftOptOut`, mismo alcance: cada empresa que cubrió el STOP, o la global). Solo la persona se da de
alta; RH nunca reactiva. Sin baja previa, ALTA no cambia nada. Cada una recibe un texto de confirmación (`whatsapp.replies.*`,
texto libre dentro de la ventana de 24 h que abre su mensaje) por `SendWhatsAppServiceReply`: cola `whatsapp`, 3 intentos, payload
cifrado (lleva el teléfono), sin medidor ni cobro, y con la pausa y `WHATSAPP_ENABLED`. Un mensaje se procesa una sola vez
(`message:{id}`). El alta deja `messaging.opt_out_lifted` en logs y en la bitácora, sin teléfono ni hash.

**Conversaciones** (`docs/superpowers/specs/2026-12-02-whatsapp-inbox-design.md`): todo entrante con id y teléfono (menos las
reacciones) se ofrece primero a `ChatInbox::receive`, síncrono y en la misma transacción que la baja o el alta y el despacho de
la respuesta. `NotMine` (sin conversación) sigue el camino de arriba, salvo que un ALTA borra además la baja `chat` que dejó una
conversación ya purgada u olvidada (`whatsapp.chat_reopened`); `Duplicate` no hace nada; `Stored` no deja nada en Messaging
salvo esto: un STOP crea la baja de alcance `chat` (`messaging_opt_outs.scope`, sin empresa, solo la huella) y las bajas de las
empresas que le escribieron, **nunca una global**, y responde `opted_out` si escribió alguna de empresa o `chat_closed`; un ALTA
borra la `chat`, levanta las de empresa y responde `opted_in` o `chat_reopened`. La baja `chat` no frena avisos ni cuenta en la
consola, `LiftOptOut` no la toca (solo un ALTA, con o sin conversación) y sobrevive a la purga de los dos módulos y a
`messaging:forget`. Un estado sin entrega se ofrece a `ChatInbox::status` (también al reprocesar huérfanos); si es suyo no se
guarda. Los estados con `callbackId` `team:{uuid}` (avisos al equipo) se ignoran sin guardar. La pausa automática suma
`trafficSince` y `messaging:forget` suma `forget`.

## Encuestas personalizadas (Surveys)

Un tipo de invitación por modo (`survey_invitation_anonymous`, `survey_invitation_identified`), cada uno con su plantilla
(`custom_survey_invite_anonymous_v1`, `custom_survey_invite_identified_v1`), y la aplicación como origen (`survey_application`).
La plantilla dice solo la empresa y el último día: nunca el nombre de la encuesta, de la aplicación ni sus preguntas. Los
recordatorios y la ampliación del plazo van como invitación, con el mismo token y por los mismos canales
(`custom_survey_reminder_anonymous_v1`, `custom_survey_reminder_identified_v1`, `custom_survey_extended_v1`). Si WhatsApp falla
para siempre, Surveys rota el enlace y lo manda por correo (`FallBackToMail`).

## El texto que acepta el dueño

WhatsApp de una empresa está abierto solo si su canal está encendido con la versión vigente de `whatsapp.consent.version`. Al subir
la versión, toda empresa que aceptó otra queda en pausa hasta que su dueño acepte la nueva (`Tenancy\Contracts\CompanyChannels::whatsAppAwaitingConsent`);
`tenancy:ask-whatsapp-consent` le avisa por correo una vez. Los avisos de esas empresas siguen saliendo por correo.

## Privacidad (invariante)

- Se guarda el flujo **completo** de cada mensaje con su hora exacta (`messaging_deliveries`, `messaging_delivery_events`, de solo
  inserción), pero RH y la plataforma ven **solo agregados** por canal, con el mínimo de 5. Ninguna pantalla ni prop de Inertia
  entrega filas por persona.
- El teléfono nunca se guarda en estas tablas: solo su HMAC (`recipient_hash`, con claves versionadas).
- Ninguna tabla de respuestas tiene llave, canal, id de mensaje ni teléfono hacia estas tablas. El canal vive solo en
  `invited_via` de la invitación.

## La demo (decisión 5 de la demo guiada)

En la empresa demo, WhatsApp sigue las mismas reglas que en una empresa real (función disponible, canal encendido con las palabras
vigentes, número válido, sin baja, temas de la empresa), pero `ChannelPicker` devuelve **todos** los canales que sirven: el público que Victor da de
alta en vivo recibe la invitación por correo y por WhatsApp a la vez. `invited_via` guarda el primero (correo, el preferido de la
sesión). Las 180 personas sembradas no tienen teléfono, así que a nadie ficticio le sale un mensaje. La demo no cuenta en cobros:
Billing no le aparta cupo de WhatsApp ni le cuenta los mensajes aceptados.

- Nada del payload de Meta ni de Resend llega a logs.

## Orden de validación

1. Local: gateway falso y `Http::fake()`. 2. Número de prueba de Meta. 3. Número real. `WHATSAPP_ENABLED=false` por omisión.
