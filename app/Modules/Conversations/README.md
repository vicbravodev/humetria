# Conversations

La bandeja de WhatsApp del equipo de Humetría con quien pidió una demo (`/admin/conversations`, solo personal de la
plataforma). Datos de plataforma, sin `tenant_id`: una conversación por teléfono, sus mensajes, sus archivos y las
preferencias de aviso de cada persona del equipo. Diseño: `docs/superpowers/specs/2026-12-02-whatsapp-inbox-design.md`;
operación: `docs/operations/whatsapp.md`.

## Cómo entra y sale

- Messaging recibe el webhook y ofrece cada mensaje y cada estado sin entrega a `Messaging\Contracts\ChatInbox`, que
  este módulo implementa (`Support\ConversationChatInbox`). Un teléfono sin conversación no es suyo: responde `NotMine`
  y no escribe ninguna fila.
- Lo que el equipo manda sale por `Messaging\Contracts\WhatsAppChat` (texto libre en la ventana de 24 h, plantillas
  fuera de ella). WhatsApp sale solo por Messaging.
- Los archivos viven en el disco `filesystems.conversation_files` (`CONVERSATION_FILES_DISK`), en una carpeta por
  conversación.

## Retención y derechos (ARCO)

- `conversations:purge` (diario, 03:35 hora de México) borra cada conversación con `conversations.retention_months` (12)
  o más desde su último mensaje (`last_message_at`), con sus mensajes y la carpeta de sus archivos. Cada una va en su
  transacción, bloqueada y revisada otra vez: un mensaje que llegó mientras tanto la conserva. Si el disco no borra la
  carpeta, la conversación se queda entera para la noche siguiente y el comando sale con 1 (`schedule.command_failed`).
  Deja `conversations.purged` con conteos, sin teléfono ni texto.
- `messaging:forget` borra también la conversación del teléfono (`ChatInbox::forget`), con sus mensajes y archivos; si
  el disco no borra la carpeta, no borra nada y se puede correr otra vez.
- Ninguna de las dos toca la baja de alcance `chat` (`messaging_opt_outs`, solo la huella del teléfono): es lo que nos
  impide volver a escribir. Un ALTA del mismo teléfono, con o sin conversación, la borra.
- Las preferencias de aviso del equipo son datos del equipo, no de la persona: no entran en la purga ni en
  `messaging:forget`.
- La purga y el olvido borran la carpeta en cada disco que usan sus mensajes (`file_disk`) y en el configurado; un disco
  que ya no está configurado cuenta como uno que no borró: la conversación se queda.

## Avisos al equipo

El primer mensaje de la persona aparta `team_notified_at` y encola `SendTeamNotices` (correo y WhatsApp, según las
preferencias de cada quien); no vuelve a avisar hasta que alguien abre la conversación (`OpenConversation` lo limpia).
`SendTeamNotices` solo encola: un correo por persona (con sus reintentos) y un `SendTeamWhatsAppNotice` por persona con
WhatsApp (solo ids, un intento, después del commit), así un envío lento o fallido no detiene a los demás ni repite avisos.
Si `SendTeamNotices` falla antes de encolar, su `failed()` libera `team_notified_at` y el siguiente mensaje avisa.
**Pendiente:** si nadie tiene un canal encendido, el aviso queda apartado hasta que alguien abra la conversación.

## Humi

No está conectado: son conversaciones de ventas de la plataforma, no algo que una empresa tenga o consulte (exención con
su razón en `tests/Feature/Assistant/ModuleCoverageTest.php`).
