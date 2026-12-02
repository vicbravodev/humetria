# Conversaciones de WhatsApp en la consola — diseño

Fecha: 2026-12-02. Estado: **aprobado por el dueño** el 2026-12-02; lo marcado «Propuesta» quedó aprobado con él.

Marcas: **[Decidido]** lo decidió el dueño; **[Propuesta]** lo propone quien diseña y se puede cambiar.

## 1. Intención

Quien pide una demo deja su WhatsApp. Humetría quiere iniciar ahí la conversación desde la consola, con el número oficial,
y atenderla de principio a fin (agendar la demo, dar seguimiento hasta la conversión) sin apps externas.

## 2. Objetivos, no objetivos y anti-objetivos

**Objetivos:** iniciar desde una solicitud de demo con plantilla aprobada; bandeja tipo WhatsApp Web, usable en celular;
texto libre dentro de la ventana de 24 h con su tiempo restante; retomar con plantilla; imágenes, documentos, audio y video
en ambos sentidos; estados enviado, entregado, leído y fallido; no leídos, «Sin contestar»/«Contestada» y avisos al equipo.

**No objetivos (v1):** clientes que nunca pidieron demo; bots o Humi contestando; envíos masivos; editor de plantillas;
etiquetas o reasignación aparte del «responsable» de la solicitud; grabar notas de voz desde el navegador; llamadas.

**Anti-objetivos:** guardar mensajes de trabajadores, candidatos o desconocidos; que un aviso de una empresa deje de salir
o cambie por este trabajo; teléfonos o textos en logs, PostHog o grabaciones.

## 3. Restricciones

- Reglas de `CLAUDE.md`: TDD, módulos con solo `Contracts`/`Events`/`Data` públicos, PHPStan max, sin dependencias nuevas.
- El número es compartido con los avisos de todas las empresas: las quejas bajan la calidad para todas.
- Meta: fuera de las 24 h desde el último mensaje de la persona solo salen plantillas aprobadas. Desde 2026-10-01 los
  mensajes libres se cobran después de los primeros 1,000 al mes por número y la cuenta necesita método de pago.
- Meta (consultado 2026-12-02): el id de un archivo entrante dura 7 días y su URL 5 minutos. Máximos: imagen JPEG/PNG 5 MB,
  audio y video 16 MB, documento 100 MB.
- El único negocio que lista el conector de Meta («Mariana Rdz», 2026-12-02) aparece **sin verificar**; falta confirmar que
  tiene el número de producción. Los Flows exigen negocio verificado.
- No hay websockets en el proyecto.

## 4. Enfoques

| Enfoque | Qué gana | Qué cuesta |
|---|---|---|
| **A. Módulo `Conversations`** | `Messaging` sigue siendo transporte; la privacidad de los avisos no se toca; admite clientes después | Más estructura: eventos y contratos nuevos |
| B. Dentro de `Demos` | Menos piezas hoy | Mezcla embudo y mensajería; difícil de extender |
| C. Dentro de `Messaging` | Junto al envío | Rompe su invariante: no guarda teléfonos ni contenido |

**[Decidido] A.** También se descartó una herramienta externa de bandeja (va contra «sin apps externas» y suma tecnología).
Tiempo real: consulta periódica (`usePoll`), como en la sala de demo; no websockets.

## 5. Decisiones del dueño

- **[Decidido]** Solo se guardan conversaciones que se inician desde la consola de solicitudes de demo. Un mensaje de un
  teléfono sin conversación se descarta como hoy (STOP y ALTA siguen igual), aunque sea de alguien que pidió demo.
- **[Decidido]** Ven y atienden superadmin y soporte.
- **[Decidido]** Dejar el WhatsApp en el formulario es el consentimiento; no se agrega casilla. STOP sigue dando de baja.
- **[Decidido]** Avisos al equipo por consola, navegador, correo y WhatsApp, que cada quien enciende o apaga.
- **[Decidido]** Se conserva 12 meses desde el último mensaje.
- **[Decidido]** Primero las plantillas. Textos aprobados (§7).

## 6. Arquitectura

### 6.1 Módulo `Conversations`

Datos de plataforma, sin tenant (excepción con su razón en `TenantScopedModelsTest`; exento en `ModuleCoverageTest` de Humi
porque no es algo que una empresa tenga o consulte).

- `conversations`: id, `demo_request_id` (la última desde la que se abrió), `phone` E.164 **único**, `last_inbound_at`, `last_message_at`,
  `unread_count`, `awaiting_reply` (el último mensaje es de la persona), `team_notified_at`.
- `conversation_messages`: id, conversación, dirección, tipo (`text`, `template`, `image`, `document`, `audio`, `video`,
  `button`, `unsupported`), cuerpo, plantilla, `provider_message_id` único, estado (`pending`, `sent`, `delivered`, `read`,
  `failed`), causa de falla, `sent_by_user_id`, archivo (disco, ruta, nombre, mime, tamaño, estado de descarga), horas.
- `staff_notification_preferences`: `user_id`, `email`, `browser`, `whatsapp`, `whatsapp_phone`.
- **[Propuesta]** Una conversación por teléfono; si otra solicitud usa el mismo, abre la misma, que pasa a mostrar esa
  solicitud (encabezado, empresa, responsable); no se repite la primera plantilla, se ofrece retomar.

### 6.2 Contratos y eventos

- `Messaging` define dos contratos: `ChatInbox` (lo implementa `Conversations`: recibe entrantes y estados, cuenta su
  tráfico para la pausa automática y olvida un teléfono) y `WhatsAppChat` (lo implementa `Messaging`: envía plantilla, texto
  y archivo, marca leído, descarga y dice si hay pausa o baja). `biz_opaque_callback_data` lleva el id de nuestro mensaje
  para resolver estados que lleguen antes que el id de Meta.
- `Messaging` no registra nada de estos mensajes (ni el id). La llamada a `ChatInbox` es síncrona y sin logs con teléfono ni
  texto (en cola, el teléfono de un desconocido quedaría en Redis). `Conversations` deduplica con el `provider_message_id`
  único y, si guardar falla, Meta reintenta. Sin conversación para ese teléfono no se escribe nada.
- `Demos`: `DemoLead` suma el teléfono; `Conversations` lee nombre, empresa y responsable por `DemoLeads`. El botón de la
  solicitud es un enlace a la ruta de `Conversations` (los componentes no cruzan módulos).
- **[Propuesta]** Para estos mensajes se admiten teléfonos de otros países (los avisos siguen solo con México).

### 6.3 Flujo

1. **[Decidido]** Nada sale solo al llegar una solicitud. Solicitud → «Escribir por WhatsApp» → confirma y envía `demo_followup_v1`. Se crea la conversación.
2. La persona responde o toca un botón; se abre la ventana de 24 h. **[Propuesta]** «Elegir horario» contesta solo
   «Dinos qué día y hora te acomodan.» y «Prefiero una llamada», «¿A qué hora te llamamos?». «Dejar de recibir» es un STOP.
   Una respuesta automática no marca la conversación como contestada; el toque cuenta como no leído y avisa al equipo.
3. El equipo contesta con texto o archivo. Con la ventana cerrada, la caja de texto se sustituye por «Retomar»
   (`demo_resume_v1`). Si la primera plantilla nunca tuvo respuesta, igual se ofrece retomar.
4. Abrir la conversación la marca leída (también en WhatsApp) y rearma los avisos.

**[Decidido]** Si el teléfono tiene conversación, el STOP, «Dejar de recibir» o «Cancelar» cierra la conversación, con su
propio texto de confirmación, y **nunca crea una baja global**. **[Propuesta]** Si además alguna empresa ya le había escrito,
sus bajas por empresa se crean como hoy (el aviso de privacidad lo promete). Sin conversación, todo sigue como hoy. Una baja
de avisos vigente también bloquea la conversación y la pantalla lo dice. ALTA la reabre.
El STOP de una conversación se recuerda como baja de alcance «chat» (solo huella del teléfono): sobrevive a la purga y al
olvido, y no frena avisos de ninguna empresa. Si además creó bajas por empresa, la confirmación es la de avisos.
**[Propuesta]** Sin respuesta de la persona, «Retomar» sale como máximo dos veces y con 72 h entre envíos. Los envíos de
conversaciones respetan la pausa y **cuentan para la pausa automática** (el número es el mismo); no cuentan en topes por
empresa. Mientras una
plantilla no esté aprobada, su botón aparece deshabilitado y dice que Meta la está revisando; MARKETING se acepta. Con `WHATSAPP_PAUSED` o la pausa
automática tampoco sale nada. Con `WHATSAPP_ENABLED=false` la función no se ofrece. Un envío fallido muestra su causa y
«Reintentar»; un envío de resultado incierto no se reintenta solo.

### 6.4 Archivos

Entrantes: un job (conexión `redis-long`) los descarga al recibirlos, en streaming a disco y con tope de 100 MB, a un disco privado (`CONVERSATION_FILES_DISK`, `local` por omisión, R2 en
producción) y se sirven en streaming por una ruta con permiso. Salientes: se validan tipo y tamaño, se guardan, se suben a
Meta y se envían. **[Propuesta]** Tope de subida desde la consola: 16 MB (imagen 5 MB); la app ya admite documentos de 20 MB en otros módulos.

### 6.5 Avisos al equipo

Con el primer mensaje sin leer de una conversación sale **un** aviso por canal encendido, hasta que alguien la abra.
**[Propuesta]** Lo reciben el responsable de la solicitud y los superadmin; sin responsable, superadmin y soporte.
Por omisión: correo y navegador encendidos, WhatsApp apagado (pide el celular y usa `team_new_message_v1`). El navegador
usa la API de notificaciones con la consola abierta, sin texto del mensaje. Correo y WhatsApp nombran solo la empresa.

### 6.6 Pantallas

- `/admin/conversations`: lista a la izquierda (buscar por nombre, empresa o teléfono; pestañas Todas, Sin leer, Sin
  contestar, con conteo; paginada en servidor) y conversación a la derecha: encabezado con la solicitud y su estado,
  tiempo restante de la ventana, mensajes con estados, caja para escribir y adjuntar. Mensajes anteriores a demanda.
- En celular: lista y conversación son pantallas separadas (375 px).
- Detalle de la solicitud: «Escribir por WhatsApp» o «Abrir conversación», con no leídos.
- Menú de la consola: «Conversaciones» con contador.
- Preferencias de avisos de cada quien, desde la bandeja.
- Sigue el design system de la app; estados vacíos con siguiente paso; claro y oscuro.

### 6.7 Seguridad, privacidad y trazabilidad

- Permiso propio `attend-conversations`: superadmin y soporte; los demás, 404. **[Propuesta]** Soporte atiende
  conversaciones pero agendar, descartar y crear empresa siguen siendo del superadmin.
- Logs `conversation.*` sin teléfono ni texto; bitácora al iniciar y al abrir una conversación; cada mensaje saliente
  guarda quién lo mandó. `RedactSensitiveData` cubre las llaves nuevas.
- Las páginas `conversations/` van en `UNRECORDED`.
- Un job diario borra conversaciones y archivos con 12 meses sin mensajes. `messaging:forget` los borra también.
- Si el teléfono de un prospecto es además el de un trabajador, lo que escriba después de iniciada la conversación entra
  en ella: es el mismo chat en su teléfono.

## 7. Plantillas (es_MX, variables con nombre, pie «Humetría»; categoría según contenido: `demo_followup_v1` y `team_new_message_v1` UTILITY,
`demo_resume_v1` MARKETING)

| Nombre | Cuerpo | Botones |
|---|---|---|
| `demo_followup_v1` | Hola {{nombre}}, recibimos tu solicitud de demo de Humetría para {{empresa}}. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí. | Elegir horario · Prefiero una llamada · Dejar de recibir |
| `demo_resume_v1` | Hola {{nombre}}, queremos retomar tu solicitud de demo de Humetría para {{empresa}}. ¿Todavía te interesa agendarla? | Elegir horario · Dejar de recibir |
| `team_new_message_v1` | Tienes un mensaje nuevo de {{empresa}} en la consola de Humetría. Entra para contestarlo. | — |

Enviadas a revisión el 2026-12-02 en la cuenta «Humetría» (negocio «Mariana Rdz»). Se registran en `TemplateRegistry`; salen solo cuando están en `whatsapp.templates.enabled`. Meta puede
clasificar las dos de demo como MARKETING.

**Aviso de privacidad** (**[Decidido]**, entra en este trabajo): hoy dice que de cada mensaje no se guarda el contenido y del celular
solo una huella. Párrafo propuesto para quien pide demo: «Si pides una demo, podemos escribirte por WhatsApp desde el número
de Humetría. Guardamos esa conversación, con tu número y los archivos que nos mandes, para atenderte; la ven solo las
personas del equipo de Humetría encargadas de las demos. La borramos 12 meses después del último mensaje. Responde STOP
para que dejemos de escribirte.» El párrafo de avisos se acota a los mensajes que mandan las empresas.

## 8. Fase siguiente: Flow de agenda

Cuando el negocio esté verificado: un Flow sin servidor propio (día, horario, comentario) que se manda dentro de la ventana
al tocar «Elegir horario», en lugar del texto de §6.3, y cuya respuesta propone la fecha en «Agendar demo». Antes de
construirlo hay que confirmar en la documentación de Meta el formato de la respuesta en el webhook. No bloquea la v1.

## 9. Pruebas y entrega

Camino feliz, bordes y fallos por comportamiento: ventana en 23:59/24:00, webhook repetido, estado antes que el id,
teléfono sin conversación (no queda rastro), baja, pausa, archivo demasiado grande o de tipo no admitido, descarga fallida,
usuario sin permiso. Prueba de privacidad de logs. Humo de navegador de cada página, más el camino crítico en celular.
Gateway falso y `Http::fake()`. Revisión en claro, oscuro y 375 px. Operación en `docs/operations/whatsapp.md` y README de
los módulos.

## 10. Queda a quien construye

Nombres finos de clases y rutas, intervalo de consulta (3–5 s en la conversación abierta), tamaño de página, índices,
reparto en commits.
