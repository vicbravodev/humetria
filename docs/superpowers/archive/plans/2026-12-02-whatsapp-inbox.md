# Conversaciones de WhatsApp en la consola — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** que superadmin y soporte inicien y atiendan por WhatsApp, desde la consola, a quienes pidieron una demo.

**Architecture:** módulo nuevo `Conversations` (datos de plataforma, sin tenant). `Messaging` sigue siendo el transporte: define dos contratos, `ChatInbox` (lo implementa `Conversations`, recibe entrantes y estados) y `WhatsAppChat` (lo implementa `Messaging`, envía y descarga). La pantalla se actualiza con `usePoll`.

**Tech Stack:** Laravel 13, Inertia + React (TS strictest), Pest, Postgres, Horizon. Sin dependencias nuevas.

**Spec:** `docs/superpowers/specs/2026-12-02-whatsapp-inbox-design.md`

## Global Constraints

- `CLAUDE.md` completo: TDD (ver fallar), un commit = un comportamiento en verde, sin supresiones de PHPStan ni de TS, clases `final`, módulos solo por `Contracts`/`Events`/`Data`, límites de 300/100 líneas en el frontend.
- Durante cada tarea solo sus tests (`php artisan test --compact --filter=…`), Pint y PHPStan. Nunca la suite completa.
- Textos de UI en es-MX tuteando; identificadores en inglés. Todo en UTC.
- Ningún teléfono, texto de mensaje, nombre de archivo ni `wamid` en logs, bitácora o PostHog.
- Un mensaje de un teléfono sin conversación no escribe ninguna fila.
- Sin push ni PR; commits sin atribución.
- Toda clase nueva de `Actions`, `Support` o `Jobs` lleva su `mutates()` en un test o su exención con razón (`tests/Unit/MutationCoverageTest.php`).
- Todo job nuevo lleva solo ids en su payload y se despacha con `->afterCommit()` (`redis-long` tiene `after_commit=false`).
- Cambios de pruebas existentes: solo los que este plan nombra; son comportamiento que el dueño aprobó.
- Valores: ventana 24 h; retomar máx. 2 sin respuesta y 72 h entre envíos; retención 12 meses desde `last_message_at`; subida: imagen 5 MB, resto 16 MB; entrante máx. 100 MB.
- Plantillas (en revisión de Meta desde 2026-12-02): `demo_followup_v1`, `demo_resume_v1` (MARKETING), `team_new_message_v1`; `es_MX`, variables con nombre, pie `Humetría`, textos del §7 del spec. No se agregan a `whatsapp.templates.enabled` hasta estar aprobadas.

## Review Focus

1. Un teléfono que es de prospecto **y** de trabajador responde STOP: la conversación se cierra, las bajas **por empresa** se crean como hoy y **nunca** una global. (Tarea 3)
2. Meta reenvía el mismo entrante: un mensaje, un aviso al equipo, una respuesta automática. (Tarea 5)
3. Dos personas oprimen «Escribir por WhatsApp» a la vez: una conversación, una plantilla. (Tarea 6)
4. La ventana vence entre que se abrió la pantalla y se oprime «Enviar»: el servidor lo rechaza con su motivo y el texto no se pierde. (Tareas 7 y 10)
5. Llega un sticker, ubicación, contacto o reacción: se guarda como «mensaje no compatible» (la reacción se ignora) y nada truena. (Tarea 5)

## Estructura de archivos

```
app/Modules/Messaging/Contracts/{ChatInbox,WhatsAppChat}.php
app/Modules/Messaging/Data/{InboundChatMessage,ChatStatus,ChatReceipt,ChatTraffic,ChatMediaFile}.php
app/Modules/Messaging/Support/{CloudApiWhatsAppChat,FakeWhatsAppChat,NullWhatsAppChat,NullChatInbox}.php
app/Modules/Conversations/{Contracts,Data,Actions,Models,Enums,Support,Jobs,Notifications,Console,Http,Providers}/
routes/conversations.php · config/conversations.php · database/migrations/*_create_conversations_tables.php
resources/js/pages/conversations/index.tsx · components/conversations/ · hooks/ · lib/conversations.ts · types/
```

---

### Task 1: Las tres plantillas en el registro

**Files:** Modify `app/Modules/Messaging/Support/TemplateRegistry.php`; Test `tests/Unit/Messaging/DemoTemplatesTest.php` (o junto a las pruebas existentes del registro).

**Interfaces — Produces:** claves `demo_followup_v1` (vars `nombre`, `empresa`; quick replies `Elegir horario`, `Prefiero una llamada`, `Dejar de recibir`), `demo_resume_v1` (`TemplateCategory::Marketing`; `Elegir horario`, `Dejar de recibir`), `team_new_message_v1` (var `empresa`, sin botones).

**Pruebas existentes que cambian** (`tests/Unit/Messaging/TemplateRegistryTest.php`; comportamiento nuevo: «registrada, no habilitada hasta que Meta apruebe»): la de plantillas habilitadas (las tres se suman a `proof_code_v1` como no habilitadas), el catálogo y su conteo (57 → 60), la lista de ejemplos (`nombre`), la de «Dejar de recibir» (`team_new_message_v1` sin ella) y el conteo de MARKETING (+1). Revisar `TemplateLabelsTest` y `ExportTemplatesTest`.

- [ ] Test que compara cuerpo, pie `Humetría`, categoría y botones de cada una contra el §7, y que `enabled()` es `false` para las tres. Verlo fallar.
- [ ] Registrar las definiciones; agregar el ejemplo `nombre => 'Laura'`. Actualizar la lista de nombres en español de la consola de mensajería si su test lo exige.
- [ ] Verde. Commit `Plantillas de WhatsApp para conversaciones de demo`.

### Task 2: `WhatsAppChat`, el envío y la descarga

**Files:** Create los archivos de `Messaging` de la estructura (menos `ChatInbox*`); Modify `PhoneForMeta`, `MessagingServiceProvider`; Test `tests/Feature/Messaging/WhatsAppChatTest.php`.

**Interfaces — Produces:**
```php
interface WhatsAppChat {
    public function available(): bool;                       // WhatsAppSwitch
    public function optedOut(string $e164): bool;            // cualquier baja vigente, global o de empresa
    public function templateEnabled(string $key): bool;
    /** @param list<string> $parameters */
    public function template(string $to, string $key, array $parameters, string $callbackId): SendOutcome;
    public function text(string $to, string $body, string $callbackId): SendOutcome;
    public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome;
    public function markRead(string $providerMessageId): void;
    public function download(string $mediaId, string $toPath, int $maxBytes): ?ChatMediaFile; // null si falla o excede
}
final readonly class ChatMediaFile { public function __construct(public string $path, public string $mime, public string $name, public int $size) {} }
// path: SIEMPRE un archivo temporal local. Conversations copia disco → temporal antes de media(), temporal → disco tras download(), y borra el temporal.
```
`SendOutcome` gana `?string $recipientWaId` (el `contacts[0].wa_id` que devuelve Meta; opcional, no rompe lo actual).
`PhoneForMeta::toMetaInternational(?string $e164): ?string` — México igual que `toMeta`; cualquier otro E.164 válido, sus dígitos. `toMeta` no cambia.

- [ ] Tests con `Http::fake()`: cuerpo exacto de plantilla, texto y archivo (subida a `/{phone}/media` y envío por id), todos con `biz_opaque_callback_data`; teléfono de EE. UU. sale; error de Meta y `ConnectionException` devuelven `SendOutcome::failed` (`TimedOut` en el segundo); `download` sigue id → URL con token, escribe en streaming (`sink`) y devuelve `null` sobre `maxBytes`; `available()` falso con pausa.
- [ ] Implementar `CloudApiWhatsAppChat`, `NullWhatsAppChat` (con `WHATSAPP_ENABLED=false`) y `FakeWhatsAppChat` (registra envíos, respuestas programables) para las tareas siguientes.
- [ ] Verde. Commits por comportamiento (plantilla/texto, archivo, descarga).

### Task 3: `ChatInbox`: entrantes, estados, STOP y pausa

**Files:** Create `Contracts/ChatInbox.php`, `Data/{InboundChatMessage,ChatStatus,ChatReceipt,ChatTraffic}.php`, `Support/NullChatInbox.php`; Modify `Actions/{HandleMetaEvents,RecordOptOut,WatchFailures,ForgetRecipient}.php`, `Jobs/SendWhatsAppServiceReply.php` (docblock), `config/whatsapp.php`; Test `tests/Feature/Messaging/ChatInboundTest.php`.

**Interfaces — Produces:**
```php
interface ChatInbox {
    public function receive(InboundChatMessage $message): ChatReceipt;   // NotMine | Duplicate | Stored
    public function status(ChatStatus $status): bool;                    // true si el mensaje es de una conversación
    public function trafficSince(DateTimeInterface $since): ChatTraffic; // (int $sent, int $blockedByMeta)
    public function forget(string $e164): int;
}
final readonly class InboundChatMessage { // providerMessageId, phone (E.164), type, ?text, ?mediaId, ?mime, ?fileName, int timestamp, bool isStop, bool isStart }
final readonly class ChatStatus { // providerMessageId, ?callbackId, DeliveryStatus-como-string status, int timestamp, ?string failureCause }
```
`RecordOptOut::handle(string $e164, string $source, bool $allowGlobal = true): int`.
**Baja de conversación:** migración `messaging_opt_outs.scope` (`notices` por omisión | `chat`), incluido en su índice único. `ChannelRules`, `PlatformTraffic` (conteos de bajas) y las consultas actuales de `OptOut` ignoran `chat`; `WhatsAppChat::optedOut` lee ambas. Así el STOP sobrevive a la purga y a `messaging:forget`.
`whatsapp.replies`: `chat_closed` = `Listo, ya no te escribiremos sobre tu demo. Si cambias de opinión, responde ALTA.`; `chat_reopened` = `Listo, retomamos la conversación sobre tu demo.`

Reglas en `HandleMetaEvents`:
- Todo entrante con id y teléfono se ofrece a `receive`, de forma síncrona. `NotMine` → comportamiento actual, sin escribir nada más.
- `receive`, la baja o alta y el despacho de la respuesta van en **una sola** `DB::transaction` en `HandleMetaEvents`: si algo falla, el reintento de Meta no llega como `Duplicate`.
- `Stored` + STOP → fila `chat` y `RecordOptOut(..., allowGlobal: false)`; responde **un** texto: `opted_out` si escribió bajas por empresa, si no `chat_closed`.
- `Stored` + ALTA → borra la fila `chat` y corre `LiftOptOut`; responde `opted_in` si levantó bajas de empresa, si no `chat_reopened`. `Duplicate` → nada.
- Estado sin `Delivery` → `status()`; si devuelve `true`, no entra al `WebhookInbox` ni a huérfanos.
- `ReplayOrphanEvents` también ofrece el huérfano a `status()` antes de descartarlo (un estado puede ganarle al commit).
- Los avisos al equipo salen con `callbackId` `team:{uuid}`; `HandleMetaEvents` ignora sin guardar todo estado con ese prefijo (no son huérfanos ni disparan `whatsapp.orphans_discarded`).
- `WatchFailures` suma `trafficSince` a enviados y bloqueados; `ForgetRecipient` suma `forget`.
- El tipo `reaction` no se ofrece.

- [ ] Tests con un doble de `ChatInbox`: cada regla; las de `HandleMetaEventsTest` actuales siguen verdes sin tocarlas; STOP de teléfono con entregas de empresa A y conversación → baja de A, ninguna global (Review Focus 1); sin conversación → idéntico a hoy.
- [ ] Implementar; `NullChatInbox` ligado por omisión con `bindIf`, para que no pise al de `Conversations` sea cual sea el
  orden de los proveedores. Incluir la prueba: STOP de un prospecto sin entregas no deja ninguna fila de baja.
- [ ] Verde. Commits: entrantes, STOP/ALTA, estados, pausa y olvido.

### Task 4: Módulo `Conversations`: tablas y modelos

**Files:** Create migración, `Models/{Conversation,ConversationMessage,StaffNotificationPreference}.php`, `Enums/{MessageDirection,MessageType,MessageStatus,DownloadStatus}.php`, factories en `database/factories/Conversations/`, `Providers/ConversationsServiceProvider.php`, `config/conversations.php`; Modify `bootstrap/providers.php`, `config/filesystems.php` (`conversation_files` ← `CONVERSATION_FILES_DISK`, `local`), `.env.example`, `tests/Feature/TenantScopedModelsTest.php`, `tests/Feature/Assistant/ModuleCoverageTest.php`.

**Interfaces — Produces:** columnas —
`conversations`: uuid, `demo_request_id`, `contact_name`, `company` (copias para listar y buscar sin joins ni N+1), `phone` (unique, check E.164), `wa_id?` (índice), `last_inbound_at?`, `last_message_at`, `unread_count` (≥0), `awaiting_reply`, `closed_at?`, `unanswered_templates` (≥0), `last_template_at?`, `team_notified_at?`.
`conversation_messages`: uuid v4, `conversation_id` (cascade), `direction`, `type`, `body?`, `template?`, `provider_message_id?` (unique), `status`, `failure_cause?`, `automatic`, `sent_by_user_id?`, `file_disk?`, `file_path?`, `file_name?`, `file_mime?`, `file_size?`, `media_id?`, `download_status?`, `occurred_at`.
`staff_notification_preferences`: `user_id` unique, `email` (true), `browser` (true), `whatsapp` (false), `whatsapp_phone?`; check: `whatsapp` exige teléfono.
`Conversation::windowOpen(CarbonInterface $now): bool` = `last_inbound_at > now − 24 h`.
Gate `attend-conversations`: superadmin y soporte; otros `denyAsNotFound`.

- [ ] Tests: ventana a 23:59:59 abierta y a 24:00:00 cerrada; teléfono duplicado lo rechaza la base; gate por rol. Excepciones con razón en los dos tests de arquitectura («datos de plataforma»).
- [ ] Implementar. Verde. Commit.

### Task 5: Recibir

**Files:** Create `Support/ConversationChatInbox.php` (implementa `ChatInbox`), `Actions/{ReceiveMessage,ApplyMessageStatus}.php`, `Jobs/{DownloadMedia,SendAutoReply}.php`; Modify `ConversationsServiceProvider` (liga `ChatInbox`), `config/horizon.php` (`supervisor-conversations`: `redis-long`, cola `conversations`, timeout 300, memory 128, en todos los entornos); Test `tests/Feature/Conversations/{ReceiveTest,MediaTest,PrivacyTest}.php`.

**Consumes:** Tareas 2–4. **Produces:** `ReceiveMessage::handle(InboundChatMessage): ChatReceipt`.

`ConversationChatInbox` implementa los cuatro métodos: `trafficSince` cuenta salientes de la ventana con estado enviado o
posterior (`sent`) y los fallidos con causa `SpamLimited` o `EcosystemBlocked` (`blockedByMeta`); `forget` borra la conversación de
ese teléfono, sus mensajes y archivos, y devuelve cuántos mensajes borró.

Comportamiento: se reconoce por `phone` o por `wa_id` (Meta puede contestar con un id distinto al número, fuera de México). Sin conversación → `NotMine`. Nuevo → guarda, `unread_count+1`, `awaiting_reply=true`, `last_inbound_at`, `unanswered_templates=0`; STOP pone `closed_at`, ALTA lo quita. Botón `Elegir horario` → respuesta automática `Dinos qué día y hora te acomodan.`; `Prefiero una llamada` → `¿A qué hora te llamamos?`; la automática no cambia `awaiting_reply`. Estados solo avanzan (`pending<sent<delivered<read`; `failed` solo si no está entregado) y se buscan por `provider_message_id` o por `callbackId` uuid. Archivo: `DownloadMedia` (solo con id de mensaje) guarda en `conversation_files`; si falla tras sus intentos, `download_status=failed`.

- [ ] Tests: una por el webhook firmado real, con los enlaces reales del contenedor (si queda ligado el nulo, falla); cada
  regla; `trafficSince` y `forget`; webhook repetido (Review Focus 2); sticker/ubicación/contacto → `unsupported` (Review Focus 5); estado antes que el id; archivo sobre 100 MB; teléfono desconocido deja la base igual y ningún log contiene teléfono ni texto.
- [ ] Implementar. Verde. Commits: mensaje, botones, estados, archivos.

### Task 6: Iniciar y retomar

**Files:** Modify `Demos/Data/DemoLead.php` (+`public string $whatsapp`, `public ?int $ownerUserId`, `public string $statusLabel`) y `Demos/Support/DemoLeadRegistry.php`; Create `Actions/{StartConversation,ResumeConversation}.php`, `Support/SendRules.php`, `Enums/{SendRefusal,SendKind}.php` (`SendKind`: `Start, Resume, Text, Attachment`), `Exceptions/CannotSend.php`; Test `tests/Feature/Conversations/StartTest.php`.

**Interfaces — Produces:** `StartConversation::handle(string $demoRequestId, int $userId): Conversation`; `ResumeConversation::handle(Conversation, int $userId): ConversationMessage`; `SendRules::refusal(Conversation, SendKind $kind): ?SendRefusal` y `SendRules::refusalToStart(DemoLead): ?SendRefusal` (para el botón cuando aún no hay conversación) con casos `Unavailable, OptedOut, Closed, TemplatePending, WindowClosed, ResumeTooSoon, ResumeExhausted`, cada uno con `label()` en es-MX.

Reglas: una conversación por teléfono (`lockForUpdate` / `insertOrIgnore` + transacción); si ya existe, cambia `demo_request_id`, `contact_name` y `company`, y solo reenvía la primera plantilla si **todas** las salidas previas están `failed` (una `pending` cuenta como enviada). La conversación y el mensaje `pending` se confirman en la base **antes** de llamar a Meta, y la llamada va fuera del candado; igual en retomar, contestar y adjuntar. Se guarda el `wa_id` devuelto. Parámetros: nombre = contacto, empresa. Retomar: ventana cerrada, `unanswered_templates < 2` (cuenta **solo** retomas; vuelve a 0 al responder la persona) y `last_template_at` (primera plantilla o retoma) ≥ 72 h. Bitácora `conversation.started`, con su etiqueta en `resources/js/lib/audit.ts` (`AuditEventLabelsTest`).

- [ ] Tests: camino feliz, límites 71:59/72:00 y tercer retomar, cada rechazo, doble inicio (Review Focus 3), solicitud inexistente.
- [ ] Implementar. Verde. Commits.

### Task 7: Contestar, adjuntar, reintentar, abrir

**Files:** Create `Actions/{SendReply,SendAttachment,RetryMessage,ReadConversation,OpenConversation}.php`, `Support/AttachmentRules.php`; Test `tests/Feature/Conversations/ReplyTest.php`.

**Produces:** `SendReply::handle(Conversation, string $body, int $userId): ConversationMessage`; `SendAttachment::handle(Conversation, ChatMediaFile, ?string $caption, int $userId): ConversationMessage`; `RetryMessage::handle(ConversationMessage, int $userId)`; `ReadConversation::handle(Conversation): void` (cero no leídos y `markRead` del último entrante; sin bitácora) y `OpenConversation::handle(Conversation, int $userId): void` (llama a la anterior, `team_notified_at=null`, bitácora `conversation.opened` con su etiqueta en `lib/audit.ts`; una vez por apertura). Envío síncrono. Tipos: JPEG/PNG (5 MB); PDF, DOC(X), XLS(X), PPT(X), TXT, MP4, 3GP, AAC, AMR, MP3, M4A, OGG (16 MB). `TimedOut` no se reintenta. Un envío humano aceptado pone `awaiting_reply=false`.

- [ ] Tests: ventana vencida rechaza sin crear mensaje (Review Focus 4); límites de tamaño exactos; tipo no admitido; fallo muestra causa; reintento; `TimedOut` sin reintento.
- [ ] Implementar. Verde. Commits.

### Task 8: HTTP y pantalla

**Files:** Create `routes/conversations.php` (incluido en `routes/web.php`), `Http/{Controllers,Requests}/…`, `Actions/ListConversations.php`, `Contracts/ConversationBadges.php`, `Data/ConversationBadge.php`, `resources/js/pages/conversations/index.tsx`, `components/conversations/*`, `types/conversations.ts`; Modify `lib/staff-navigation.ts` (`salesNavItems`: «Conversaciones» tras «Solicitudes de demo»), `HandleInertiaRequests` (prop `conversations: {unread}` solo a staff), `Demos` (controlador y `demo-request-actions.tsx`), `lib/session-recording.ts` (`'conversations/'`), `lang/es/validation.php`, `RedactSensitiveData`; Test `tests/Feature/Conversations/ScreenTest.php`, `tests/js`.

**Interfaces — Produces:** rutas `conversations.index` (`GET admin/conversations?view=all|unread|unanswered&q=&c={id}&request={demoRequestId}`), `.start` (POST), `.open`, `.read`, `.reply`, `.attach`, `.resume`, `.retry`, `.file` (GET, streaming); `ConversationBadges::forDemoRequests(list<string> $ids): array<string, ConversationBadge>` (`?conversationId`, `unread`, `?refusal` como texto) y `unreadTotal(): int`.

`.file` sirve como `Expenses/Support/ReceiptFiles`: tipo de una lista propia, `attachment` salvo imagen, audio y video, `nosniff`, `private, no-store`, nombre saneado. Vistas previas sin `blob:` (la CSP no lo admite).

La prop compartida `conversations.unread` va con `Inertia::defer` (no cambia los conteos de consultas actuales). El contador de la solicitud suma **una** consulta: `expectsDatabaseQueryCount(6)` → `7` en `DemoRequestConsoleTest` y `DemoConsoleViewsTest` (comportamiento nuevo aprobado: botón con no leídos).

Registrar `conversations/index` en las dos `PaginatedListsTest`; los mensajes van como paginador. La prueba de humo `tests/Browser/ConversationsTest.php` nace aquí (`BrowserCoverageTest`).

Pantalla según el lienzo https://claude.ai/artifact/4nTEGcdE2fu387TB7UQvax : `PageHeader`, `SearchField`, `CountTabs`, `Pagination`, `Initials`, `Badge`, `Notice`, `EmptyState`; lista paginada en servidor (25) y mensajes de 50 en 50 con «Ver mensajes anteriores»; `usePoll(4000)` con `only` en la conversación abierta. Mientras está abierta y la pestaña visible, un entrante nuevo se marca
leído (llama a `.read`), para que no sume no leídos de lo que alguien está viendo. En `< lg` lista y conversación son vistas separadas. El botón de plantilla muestra su vista previa y, deshabilitado, el motivo de `SendRefusal`.

- [ ] Tests de feature: props, 404 por rol y sin sesión, paginación y búsqueda, `expectsDatabaseQueryCount` de la lista, archivo solo con permiso, botón en la solicitud con no leídos. Ninguna prop trae `wamid` ni ruta de archivo.
- [ ] Implementar backend, commit; implementar frontend, commit.

### Task 9: Avisos al equipo

**Files:** Modify `Actions/ReceiveMessage.php` (llama a `NotifyTeam`); Create `Actions/{NotifyTeam,SaveNotificationPreferences}.php`, `Jobs/SendTeamNotices.php`, `Notifications/NewConversationMessage.php`, request y componente «Mis avisos», `hooks/use-conversation-notices.ts` (en el marco de la consola); Test `tests/Feature/Conversations/NoticesTest.php`.

Reglas: con el primer sin leer sale uno por canal encendido; `team_notified_at` se reclama con un `UPDATE … whereNull` condicional (dos webhooks a la vez, un aviso). Destinatarios: responsable + superadmins; sin responsable, superadmins + soporte. Correo: asunto `Mensaje nuevo de {empresa}`, sin texto ni teléfono, `tries=3`, `backoff=[60,300]`, mismo `mailBag` que `DemoRequested`. WhatsApp: `team_new_message_v1` solo si está habilitada. Navegador: `Notification` API al subir `conversations.unread` (consulta cada 30 s, solo staff), título `Mensaje nuevo en Conversaciones`; el permiso se pide al encender el interruptor.

- [ ] Tests: cada regla, segundo mensaje no avisa, abrir rearma, WhatsApp sin teléfono es error de validación.
- [ ] Implementar. Verde. Commits.

### Task 10: Pruebas de navegador y revisión visual

**Files:** `tests/Browser/ConversationsTest.php`.

- [ ] Ampliar el humo de la Tarea 8 con `visitPage()` (vacía, con conversación abierta, preferencias): sin errores de JS ni CSP, axe.
- [ ] Camino crítico a 375 px: lista → conversación → contestar; ventana vencida conserva lo escrito (Review Focus 4).
- [ ] `npm run build`, `composer test:browser -- --filter=Conversations`; capturas en claro, oscuro, 375 y 1350 px enviadas al dueño. Commit.

### Task 11: Retención, privacidad y documentación

**Files:** Create `Actions/PurgeConversations.php`; Modify `routes/console.php` (`conversations:purge`, diario 03:35 México), `privacy-notice-content.ts`, `tests/Feature/PrivacyNoticeMatchesCodeTest.php`, `CLAUDE.md` (lista de módulos), READMEs de `Conversations` y `Messaging`, `docs/operations/whatsapp.md`.

- Párrafo en la sección del formulario de demo, textual: `Si pides una demo, podemos escribirte por WhatsApp desde el número de Humetría. Guardamos esa conversación, con tu número y los archivos que nos mandes, para atenderte; la ven solo las personas del equipo de Humetría encargadas de las demos. La borramos 12 meses después del último mensaje. Responde STOP para que dejemos de escribirte.`
- La sección de avisos se acota: `De cada mensaje que manda una empresa guardamos…`.

- [ ] Tests: purga a 12 meses exactos borra filas y archivos; `messaging:forget` borra la conversación; el aviso contiene el párrafo y el plazo coincide con `conversations.retention_months`.
- [ ] Cuando Meta apruebe, el registro lleva la categoría que Meta haya asignado.
- [ ] Operación: activar plantillas en `WHATSAPP_TEMPLATES_ENABLED` cuando Meta apruebe; `CONVERSATION_FILES_DISK` en producción. Commit.

## Fuera de este plan

Flow de agenda (§8, requiere negocio verificado). La frase «sin contestarte nada» del aviso, que no coincide con la confirmación que sí se manda: se reporta, no se cambia aquí.
