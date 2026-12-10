# Notifications

Avisos push a la persona trabajadora (Web Push con VAPID) que **dicen solo de qué tipo son**, cifrados al teléfono. Nunca manda correo ni WhatsApp: el correo lo manda cada
módulo con su carpeta `Notifications/` y WhatsApp sale solo por `Messaging`.

## Qué avisa

El aviso lleva un cuerpo cifrado a las llaves del teléfono (RFC 8291, `aes128gcm`) con una sola palabra: `{"kind": "mark_reviewed"}`,
`{"kind": "correction_resolved"}`, `{"kind": "overtime_reviewed"}` o `{"kind": "survey_pending"}` (`PushKind`). El servicio push (Apple, Google, Mozilla) y quien esté en el camino ven solo texto cifrado.
El service worker (`resources/js/sw/sw.ts`) lo lee y muestra el texto fijo de ese tipo (`noticeOf` de `resources/js/lib/pwa/sw-rules.ts`):

- `mark_reviewed`: «Recursos Humanos revisó una de sus marcas», con el título «Registro de jornada».
- `correction_resolved`: «Respondieron su solicitud de corrección», con el título «Registro de jornada».
- `overtime_reviewed`: «Recursos Humanos revisó sus horas extra», con el título «Registro de jornada». Nunca qué día ni la decisión.
- `survey_pending`: «Tiene una encuesta pendiente», con el título «Encuestas». Nunca dice cuál encuesta; al tocarlo abre el inicio del portal (`/me/{slug}`), que
  lista lo pendiente. Los otros tres abren Mi semana.
- Cualquier otra cosa (un aviso viejo, un cuerpo que no se lee, un tipo desconocido): «Tiene un aviso nuevo» («Abra la app para verlo»).
  Un aviso que no muestra nada hace que iOS revoque la suscripción, así que siempre se muestra algo.

Ningún texto nombra a la plataforma: la app del teléfono es la de la empresa. El texto vive en el service worker y nunca se pide a la red al
llegar el aviso (el teléfono puede no tenerla). El ícono es el que la empresa da en Configuración › Marca (`noticeIcon` lo lee de la meta `notice-icon` del cascarón
guardado al instalar, nunca de la red); sin ícono de la empresa, el de Humetría.

El aviso nunca lleva nombre, hora, empresa, id, encuesta ni el resultado (verificada o incorrecta, aprobada o rechazada): el detalle se ve
en la app al abrirla. `PushNotifier::notify($employeeId, PushKind $kind)` recibe a la persona y el tipo, un enum cerrado; no hay por
dónde pasar texto libre (`PrivacyNoticeMatchesCodeTest` lo exige). Un tipo nuevo necesita su texto en `sw-rules.ts`, su línea en el aviso de
privacidad y su prueba. Requiere `gmp` y `bcmath` (ya están en la imagen).

Lo disparan tres eventos públicos de Attendance y uno de Surveys:

- `OfflineMarkReviewed`: RH verificó una marca sin conexión o la marcó incorrecta (con su corrección).
- `CorrectionResolved`: RH aprobó o rechazó una solicitud de corrección. No se escucha `MarkCorrected`: también sale de una corrección
  que RH hizo por su cuenta y nunca de un rechazo.
- `OvertimeAnswerSent`: Attendance ya avisó a la persona, por correo o WhatsApp, que RH revisó sus horas extra (algún día quedó
  «No autorizado»). Se escucha el aviso y no la decisión: varias tandas de RH en pocos minutos dan un solo aviso.
- `SurveyInvitationsSent` (Surveys): salió el enlace de una encuesta personalizada (la invitación o un recordatorio que sí se mandó) a
  estas personas. Solo ids; `PushNotifier::notifyEach` lee los teléfonos de todo el envío en una consulta.

## Suscripciones

Tabla `push_subscriptions` (`tenant_id`, `employee_id`, `endpoint`, `p256dh`, `auth`, `last_success_at`; `unique(tenant_id, endpoint)`).
`endpoint`, `p256dh` y `auth` no salen de un modelo (`#[Hidden]`), ni de una página, ni de un log (`RedactSensitiveData`).

- Alta: `POST me/{slug}/push` (`portal.push.store`), con la sesión del portal. La persona sale de la sesión, nunca del cuerpo. Tope de
  5 teléfonos por persona (se borra el que se suscribió hace más tiempo). Teléfono compartido, mejor esfuerzo: la dirección pasa a quien
  se suscribió al último.
- La dirección debe ser de un servicio push de navegador (`PushHosts`: Google, Mozilla, Apple, Windows; https, sin usuario ni puerto):
  sin esa lista cualquiera con sesión haría que el servidor mande un POST adonde escriba.
- Baja: `DELETE me/{slug}/push` (`portal.push.destroy`) lo manda la app al tocar «Salir» o «¿No es usted?»; el servicio push que
  responde 404 o 410 también la borra; y `WorkerAccessRevoked` (RH revoca una llave o reemite el acceso, la persona dice «No fui yo»,
  o deja la empresa) borra todas las de la persona. Si el `DELETE` del cliente falla sin red, la suscripción queda y el siguiente
  aviso llega a ese teléfono con el texto fijo de su tipo, sin datos.
- `GET me/{slug}/push` (`portal.push.show`) da `{ publicKey }`; con `null` la app no ofrece el permiso.

## App instalada (iPhone y Android)

La app de las tiendas (`humetria-app`) recibe los mismos avisos por Apple (APNs) y Google (FCM), contrato `docs/api/avisos.md`.

- Tabla `app_push_tokens` (`tenant_id`, `employee_id`, `credential_id`, `platform` `ios`|`android`, `token`, `last_success_at`;
  `unique(tenant_id, token)` y `unique(tenant_id, credential_id)`): un token por llave de teléfono. `token` no sale de un modelo
  (`#[Hidden]`), ni de una página, ni de un log.
- Alta: `PUT api/worker/v1/companies/{slug}/push` (`notifications.app.push.store`) con la sesión de la app (`WorkerApp`): la
  persona y la llave salen de la sesión. Baja: `DELETE` (`notifications.app.push.destroy`), solo el de ese teléfono.
  `WorkerAccessRevoked` borra el de la llave que cayó o, sin llave, todos los de la persona.
- `PushNotifier` despacha un `DeliverAppPush` por teléfono además de los de Web Push; un servicio sin configurar no despacha nada
  (`push.unconfigured` con `apns_missing`, `fcm_missing` o `fcm_invalid`, solo si hay teléfonos de ese servicio).
- `SendAppPush`: a diferencia de Web Push, Apple y Google piden el texto en el aviso, así que lleva el título y el texto fijos del
  tipo (`PushKind::title()` y `body()`, los mismos de `sw-rules.ts`; una prueba lo exige) y el tipo, nunca nada de la persona.
  APNs por HTTP/2 con token de proveedor ES256 (se firma con la llave `.p8` y se guarda 50 min); FCM HTTP v1 con un token de
  acceso que se cambia por un JWT RS256 de la cuenta de servicio (se guarda hasta 5 min antes de vencer). Ambos se firman con
  OpenSSL (`Support\Jwt`), sin librerías.
- Respuestas: 200 anota `last_success_at`; APNs 410, 400 `BadDeviceToken`/`DeviceTokenNotForTopic` y FCM 404, 400 de token
  inválido o 403 `SenderId mismatch` borran la fila; 429 espera (`Retry-After`, 60 s si no dice); 5xx, sin respuesta, APNs 403
  `ExpiredProviderToken` o FCM 401 reintentan (con credencial nueva); otro 4xx se registra con su motivo y no se borra.

## Envío

`PushNotifier` despacha un `DeliverPush` por teléfono (cola `default`, 3 intentos, espera de 60 y 300 s, después del commit de lo que lo
dijo). `SendPush` hace un POST con el cuerpo cifrado con `minishlink/web-push` (`TTL` 3600, `Urgency: normal`, cabecera VAPID) por el cliente HTTP
de Laravel (`LaravelHttpClient`: `Http::fake()` lo cubre). 201 anota `last_success_at`; 404 y 410 borran la fila; 429 espera lo que
diga `Retry-After` (entre 1 y 3600 s); 5xx o sin respuesta reintenta; cualquier otro 4xx se registra y no se borra (un 403 suele ser
una llave VAPID equivocada y borrar vaciaría a todos por un error de configuración). No sale nada de la empresa demo.

## Configuración

App instalada: `APNS_KEY_ID`, `APNS_TEAM_ID`, `APNS_PRIVATE_KEY` (el texto del `.p8`; los saltos pueden ir como `\n`),
`APNS_BUNDLE_ID` (`mx.humetria.app`), `APNS_ENVIRONMENT` (`production`; `sandbox` para una app compilada desde Xcode) y
`FCM_CREDENTIALS` (el JSON de la cuenta de servicio de Firebase). Sin ellas no sale nada por ese servicio.

Web: `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` y `VAPID_SUBJECT` (`mailto:` con el correo de soporte, o `https://`). Las llaves se generan con
`sail artisan notifications:vapid-keys` (imprime; no escribe el `.env`). Sin cualquiera de las tres, o con un sujeto inválido, no se manda
nada y queda `push.unconfigured` (`missing_keys` o `subject_invalid`). Rotar las llaves invalida toda suscripción: la app se vuelve a
suscribir al abrir.

## Logs

Solo `subscription_id`, `token_id`, `platform`, `status`, `reason`, `count` y `replaced` (`push.subscriptions_forgotten` solo cuando borró algo): `push.subscribed`, `push.subscriptions_forgotten`, `push.sent`,
`push.expired`, `push.failed`, `push.unconfigured`, `push.app_registered`, `push.app_tokens_forgotten`, `push.demo_blocked` y `push.vapid_keys_generated`. Nunca la dirección, las llaves ni
la persona.
