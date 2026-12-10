# Manual de operación: la app instalable de la persona trabajadora

Para quien opera Humetria en producción (Dokploy). Describe lo que la app instalable de la persona (marcar con QR, marcar
sin conexión, avisos push) trae al servidor: variables, interruptores, llaves, señales en logs, medidas y la revisión en
teléfonos reales. El diseño está en `docs/superpowers/specs/2026-11-20-worker-pwa-offline-design.md`; la norma, en
`docs/normas/jornada/criterios.md` (3.3.1 y 5.2). Este manual, el diseño y el código dicen lo mismo:
`tests/Unit/OperationsDocsTest.php` falla si una variable, una señal o una cifra de aquí deja de ser la del código.

## 1. Qué es

- **Manifest** por empresa: `/me/{slug}/manifest.webmanifest` (nombre de la empresa, íconos 180, 192, 512 y maskable). Con registro
  de jornada lleva `shortcuts` (Marcar, Mi semana, Mi portal: dejar presionado el ícono en Android). Las páginas de `/me/{slug}` y el
  cascarón llevan `apple-mobile-web-app-title` con el mismo `short_name`, el nombre que iOS propone al instalar: el que la empresa
  dio en Configuración › Marca (hasta 12 caracteres) o su nombre comercial cortado a 12 (`CompanySummary::shortName`).
- **Ícono por empresa** (Configuración › Marca, `SetTenantAppIcon`): de una marca cuadrada (PNG, JPG o WebP de 512 px o más; nunca
  SVG) se generan con GD, re-codificados, `any` 192 y 512 (con su transparencia), `maskable` 512 (la marca al 56 % sobre su fondo,
  dentro de la zona segura de radio 40 %), `apple-touch-icon` 180 opaco y favicon 32 y 48, en `icons/{empresa}/{uuid}` del disco de
  los logos. Los usan el manifest, `apple-touch-icon` y el favicon del panel y de `/me` (`partials/icons.blade.php`; en una visita
  de Inertia los cambia `lib/brand-icons.ts`). Sin ícono, los de Humetría. Cada ícono nuevo va en una carpeta nueva: un teléfono
  guarda el ícono por su dirección. **Los teléfonos que ya instalaron la app conservan el ícono y el nombre anteriores** (en iPhone,
  hasta volver a instalarla); Android los actualiza cuando Chrome revisa el manifest. `id`, `scope` y `start_url` no cambian nunca:
  otro `id` sería otra app, con otro permiso y otra suscripción.
- **Service worker**: `/me/{slug}/sw.js`, con alcance `/me/{slug}`. El archivo vive en una carpeta más angosta que su alcance,
  por eso la respuesta lleva la cabecera `Service-Worker-Allowed`. Guarda solo archivos del build y el cascarón; nunca HTML de
  Inertia ni datos de personas.
- **Cascarón**: `/me/{slug}/offline`, lo que abre el ícono sin conexión (Marcar). Lleva el nombre y el acento de la empresa
  (en el HTML), el `theme-color` de la página, sus íconos y el `notice-icon` que lee el aviso push; el logo no, porque el worker no
  guarda imágenes de la empresa. El cascarón se guarda al instalar el worker: un acento o un ícono nuevos llegan sin conexión (y al
  aviso) con la siguiente revisión.
- **Avisos push**: el cuerpo cifrado lleva solo el tipo; el texto es fijo en el service worker (`sw-rules.ts`), titulado «Registro de
  jornada» («Tiene un aviso nuevo» si no se lee), sin ningún nombre, ni el de la plataforma; nunca se pide a la red al llegar.
  El ícono es el de la empresa (el `notice-icon` del cascarón guardado: su `any` de 192), o el de Humetría si no subió uno o no hay
  cascarón guardado; se lee de la caché, nunca de la red, y si la lectura falla el aviso sale igual con el de Humetría.
- **Marcar conoce a la persona** de la sesión del portal (o de quien marcó en ese navegador): la saluda y ofrece solo su siguiente
  paso, nunca sus marcas; «¿No es usted?» cierra su sesión, borra el nombre recordado y deja de saludarla hasta que alguien marque.
  Quien firma la marca sigue siendo quien verifica la llave.
- **Una firma abre la sesión**: marcar o leer «Mi semana» con la llave abre la sesión de la persona como entrar con ella (id nuevo,
  30 min sin uso, 8 h, prueba reciente); si ya era de llave de esa persona solo renueva la prueba. La tableta del centro y la
  entrega sin conexión nunca abren sesión ni dejan cookie.
- **«Mi semana» con sesión de llave** se ve y cambia de semana sin firmar; con sesión de enlace de correo, o sin sesión, pide la
  llave. Confirmar y «No estoy de acuerdo» siempre firman su acta.
- **Historial del navegador**: las páginas de `/me` se guardan cifradas en el historial (Inertia, como el panel). Entrar, firmar
  como otra persona, «Salir» y «No soy» olvidan la llave del historial: «Atrás» vuelve a pedir la página al servidor y no enseña
  la semana, las marcas ni las horas de quien estaba antes. `week.show` con la semana responde `Cache-Control: no-store, private`.
- **El teléfono recuerda el nombre 30 días**: toda sesión abierta con llave deja la cookie `worker_known` (cifrada, httpOnly,
  ruta `/me/{slug}`) con la persona, la llave y cuándo se dejó. Solo saluda con el nombre y el siguiente paso: no abre sesión ni
  enseña marcas. Deja de valer si esa llave se revoca, si `valid_after` se movió después, si la persona se da de baja, si la
  empresa se bloquea o a los 30 días (el servidor lo revisa, no confía en el navegador). Un enlace nunca la deja; «Salir» y
  «¿No es usted?» la borran.
- **Cola de marcas** en el teléfono (almacenamiento del navegador): las marcas hechas sin conexión esperan ahí hasta entregarse.
- **Boletos**: `POST /me/{slug}/tickets` (`attendance.device.tickets`). Un boleto firmado con `APP_KEY` es la cota inferior de la
  hora de una marca sin conexión: el servidor lo entrega con cada respuesta firmada y el teléfono guarda los últimos.
- **Entrega**: `POST /me/{slug}/punch/offline` (`attendance.device.punch.offline`). Cada marca se autoriza con su propia firma y
  su boleto, de un solo uso.
- Boletos y entrega van **sin sesión, cookies ni CSRF** (como el canal de denuncias): después de un apagón puede no haber sesión.
  Los protegen la firma, el boleto, los limitadores y `RejectCrossSiteRequests`.

## 2. Parámetros

Fuente única: la configuración. Esta tabla es lo que hoy tiene el código.

| Parámetro | Llave de configuración | Variable de entorno | Valor |
|---|---|---|---|
| Función sin conexión en el cliente | `attendance.offline.enabled` | `ATTENDANCE_OFFLINE_ENABLED` | encendida |
| Boletos por lote | `attendance.offline.ticket_batch` | — | 8 boletos |
| Boletos guardados en el teléfono | cliente (`MAX_TICKETS`) | — | 16 boletos |
| Horizonte del boleto | `attendance.offline.ticket_horizon_days` | — | 35 días |
| Corte de intervalo ancho | `attendance.offline.wide_interval_minutes` | — | 240 min |
| Ventana vieja del QR | `attendance.offline.qr_old_window_minutes` | — | 30 min |
| Marca ya registrada en línea | `attendance.offline.already_recorded_window_minutes` | — | 10 min |
| Marca vieja sin verificar | `attendance.offline.review_age_days` | — | 7 días |
| Marcas por entrega | `attendance.offline.delivery_batch_max` | — | 20 marcas |
| Cuerpo de la entrega | `OfflinePunchRequest` | — | 64 KB |
| Nota de la persona | `OfflinePunchRequest` | — | 500 caracteres |
| Bloqueo por días sin cubrir (solo empresas con Vacaciones y permisos) | `attendance.week.block_uncovered_days` | `ATTENDANCE_WEEK_BLOCK_UNCOVERED` | encendido |
| Llaves del dispositivo activas | `worker_access.device_keys_max` | `WORKER_ACCESS_DEVICE_KEYS_MAX` | 3 llaves |
| Vigencia del pase | `worker_access.pass_hours` | `WORKER_ACCESS_OFFLINE_PASS_HOURS` | 24 h |
| Apagado del service worker | `worker_access.pwa_sw_kill` | `PWA_SW_KILL` | apagado |
| Límite de entrega por IP | limitador `attendance-offline` | — | 600 peticiones por minuto |
| Límite de boletos por IP | limitador `attendance-tickets` | — | 300 por minuto |
| Espacio entre pedidos de boletos | cliente | — | 30 s |
| Límite de la llave del dispositivo | limitador `worker-device-key` | — | 30 por minuto por IP, 20 por minuto por sesión |
| Espera de navegación y `punch/options` | cliente | — | 4 s |
| Espera de `punch/store` | cliente | — | 20 s |
| Espera de la cola entre entregas | cliente | — | de 5 s a 15 min |
| Suscripciones push por persona | `StoreSubscription::MAX_PER_PERSON` | — | 5 suscripciones |
| TTL del aviso push | `SendPush::TTL` | — | 3600 s |
| Llaves VAPID | `services.vapid.*` | `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | sin valor en `.env.example` |

Solo `ATTENDANCE_OFFLINE_ENABLED`, `ATTENDANCE_WEEK_BLOCK_UNCOVERED`, `PWA_SW_KILL`, las dos de `WORKER_ACCESS_*` y las de VAPID
son variables; el resto son constantes del código: cambiarlas es un cambio de código.

## 3. Interruptores y qué no apagan

| Variable | Qué hace |
|---|---|
| `ATTENDANCE_OFFLINE_ENABLED=false` | Apaga la cola y la interfaz sin conexión del cliente (lo lee por `context.offline`). |
| `PWA_SW_KILL=true` | `/me/{slug}/sw.js` sirve el worker de apagado: borra sus cachés y se desregistra. Las páginas dejan de registrarlo. |
| `ATTENDANCE_WEEK_BLOCK_UNCOVERED=false` | Deja de bloquear «Confirmar» la semana por días sin cubrir; los días se siguen calculando y logueando. Sin esto, el bloqueo ya no aplica a una empresa sin el módulo de Vacaciones y permisos (no hay cómo justificar el día): se confirma y solo se loguea el conteo. |

**Ninguno apaga la entrega**: lo que ya está guardado en los teléfonos se entrega igual. Cambiar uno exige reiniciar `web` (la
configuración se cachea al arrancar).

## 4. Llaves

- **`APP_KEY`**: firma los boletos y los pases. Al rotarla, la anterior va en `APP_PREVIOUS_KEYS` (separadas por comas) y debe
  quedarse ahí **al menos 35 días**, el horizonte de un boleto (`attendance.offline.ticket_horizon_days`). Rotar `APP_KEY` sin
  ponerla ahí invalida boletos y pases y deja marcas «No aceptada» en los teléfonos.
  También son HMAC con `APP_KEY` las huellas de CURP, RFC y NSS (`employees.curp_hash`, `rfc_hash`, `nss_hash`), que
  `APP_PREVIOUS_KEYS` no cubre: tras rotarla, `php artisan organization:rehash-identity-documents` las recalcula. El
  procedimiento completo: `docs/operations/app-key.md`.
- **VAPID** (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT`): se generan con `sail artisan notifications:vapid-keys`
  (las imprime; no escribe el `.env`) y se cargan en Dokploy. `VAPID_SUBJECT` empieza con `mailto:` o `https://`. Sin las tres,
  no se manda ningún aviso (señal `push.unconfigured`). **Rotarlas invalida toda suscripción**: la app se vuelve a suscribir al
  abrirse.
- **Hosts permitidos de push** (`PushHosts`): `fcm.googleapis.com`, `push.services.mozilla.com`, `push.apple.com` y
  `notify.windows.com`, o un subdominio de ellos, siempre `https`, sin usuario ni puerto. Una suscripción a otro host se rechaza:
  el servidor no publica a donde la persona escriba.
- `minishlink/web-push` usa `ext-gmp` o `ext-bcmath` «para rendimiento»; no las exige (sí exige `curl`, `mbstring` y `openssl`,
  que la imagen base ya trae). El `Dockerfile` las instala junto con `gd` y `exif` (etapa `base`); se comprobó construyendo esa
  etapa y listando las extensiones (`php -m`). Falta solo el primer envío real a FCM, Apple y Mozilla (sección 9).

## 5. Señales en logs

Todas son eventos de una línea en JSON, ya redactados como todo log; ninguna lleva a la persona, la posición, la nota, el boleto,
el pase ni el QR (los que traen `employee_id` lo traen como cualquier log de asistencia).

| Señal | Cuándo | Datos útiles |
|---|---|---|
| `worker_access.entered` | Se abrió una sesión (`via: key` también al abrirla una firma de marca o de semana) | `employee_id`, `via`, `key_id` (solo con llave) |
| `worker_access.left` | «Salir» o «¿No es usted?» cerró una sesión | `employee_id` |
| `attendance.offline_mark_received` | Una marca sin conexión entró | `basis`, `interval_minutes`, `queue_age_minutes`, `signer_type`, `review_flags` |
| `attendance.offline_mark_rejected` | Una marca llegó y no se aceptó | `reason`, `queue_age_minutes`, `signer_type`; con fila también `basis`, `interval_minutes` |
| `attendance.offline_mark_already_recorded` | La copia en la cola era de una marca hecha con conexión | `type` |
| `attendance.offline_queue_reported` | El teléfono pidió boletos e informó su cola | `count`, `oldest_age_minutes` (nada de personas) |
| `attendance.week_uncovered_days_computed` | Se confirmó una semana con días sin cubrir (bloqueo apagado, o empresa sin Vacaciones y permisos) | `uncovered_days` (conteo), `week_start` |
| `push.unconfigured` | Faltan llaves VAPID o el sujeto no es válido; o faltan las de la app instalada (solo si hay teléfonos de ese servicio) | `reason`: `missing_keys`, `subject_invalid`, `apns_missing`, `fcm_missing` o `fcm_invalid` |
| `push.subscribed` | Una suscripción nueva | `replaced` |
| `push.sent` / `push.expired` / `push.failed` | Resultado de un envío (aceptado; suscripción o token vencido y borrado; otro rechazo) | `subscription_id` (web) o `token_id` (app instalada), `status` o `reason` (`invalid_keys`, `exhausted`, o el motivo de Apple o Google) |
| `push.app_registered` | La app instalada dio el token de su teléfono (APNs o FCM) | `token_id`, `platform`, `replaced` |
| `push.app_tokens_forgotten` | Se dieron de baja tokens de la app instalada (salir, quitar el teléfono o la empresa retiró el acceso) | `count`, `reason` |
| `push.subscriptions_forgotten` | Se dieron de baja (salir de la app, o la empresa retiró el acceso) | `count`, `reason` |
| `push.vapid_keys_generated` | Alguien corrió el comando de llaves | — |
| `push.demo_blocked` | La empresa demo no manda push | — |

Motivos (`reason`) de una marca no aceptada: `ticket_invalid` y `signature_invalid` (no dejan fila: no hay a quién atribuirla),
`person_inactive`, `ticket_expired`, `pass_expired`, `agreement_not_accepted`, `sequence_conflict` y `wrong_center`.

Las consultas se hacen en PostHog Logs filtrando por el nombre del evento (el mensaje del log) y agrupando por el atributo de la
columna «Datos útiles»; no hay ningún evento de analítica ni nada contado en el teléfono.

## 6. Medidas de éxito

Solo lo que ve el servidor, desde esos logs. Umbrales iniciales, **pendientes del dueño** hasta que los confirme:

| Medida | Cómo se lee | Se revisa si |
|---|---|---|
| Marcas entregadas por día | conteo de `attendance.offline_mark_received` por día, con QR y sin QR (`basis`) | tendencia; sin umbral |
| Proporción no aceptada | `attendance.offline_mark_rejected` entre lo entregado, por `reason` | pasa de 5 % en un día con 20 entregas o más; o `signature_invalid` pasa de 1 %; o `ticket_invalid` aparece más de 3 veces al día |
| Ancho del intervalo | p50 y p95 de `interval_minutes` | el p95 pasa de 240 durante una semana (se revisa el corte de intervalo ancho) |
| Edad en la cola al entregar | p95 de `queue_age_minutes` | pasa de 1 440 (24 h): la app no está entregando sola al volver la conexión |
| Colas que no entregan | `oldest_age_minutes` de `attendance.offline_queue_reported` | alguna pasa de 24 h: se revisa el mismo día |

Responden a «nadie reporta que no pudo marcar»: una marca que no llega deja rastro, ya sea en la cola reportada, en un rechazo o
en su edad al entregar.

## 7. Despliegue y reversa

- La versión de la caché es `app-revision` (`APP_REVISION`, la `GIT_SHA` de la imagen): `humetria-pwa-{slug}-{revision}`. Cada
  empresa tiene su caché y un despliegue nuevo no borra la de otra empresa instalada en el mismo teléfono.
- Un teléfono con el worker viejo y el servidor nuevo sigue entregando (reto `v1`, boleto `v1`).
- Volver a una imagen anterior no deshace el esquema, y no toda migración es aditiva (p. ej.
  `2027_01_25_100000_drop_position_from_seat_reports` borra una columna): antes de un rollback revisa las migraciones de en medio
  y, si alguna borró o cambió algo, restaura la base (`docs/operations/despliegue.md`).
- El worker se compila con `npm run build:sw`, que corre en shell POSIX (Linux y macOS); `npm run build` ya lo incluye.
- Reversa por función, sin desplegar: las tres variables de la sección 3.

## 8. Riesgos aceptados

- Con conexión, alguien puede usar un boleto viejo y declarar una hora anterior: sin bandera gana a lo más 240 minutos; con
  `wide_interval`, lo que el boleto permita (hasta 35 días), contado hasta que Recursos Humanos verifique o corrija.
- Quien usa el plan B (llave del dispositivo) debe entrar a `/me` con sesión a diario: el pase vale 24 h.
- Las marcas sin conexión no se podan.

## 9. Revisión en teléfonos reales

La lista consolidada del PR. Quien la corre anota resultado y fecha.

| Teléfono / sistema | Acción | Resultado esperado | Umbral | Resultado y fecha |
|---|---|---|---|---|
| ≥ 2 Android (uno viejo o con Play services desactualizado), app instalada | Firmar sin conexión con la llave de acceso, con «reintentar una vez» | Firma | ≥ 4 de 5 intentos por teléfono; si no, solo llave del dispositivo en Android | Validado por el dueño con los datos del 2026-11-20; no se repite. |
| Android, app instalada | `navigator.storage.persist()` y cerrar la app con marcas en cola | Concedido; el contador sigue | 3 de 3 | |
| iPhone (Safari, manual) y Android (Chrome) | Instalar | Nombre de la empresa (en iPhone, el nombre corto de `apple-mobile-web-app-title`); ícono de la empresa (o el de Humetría sin uno), 192 y maskable sin recorte; en Android, dejar presionado el ícono ofrece Marcar, Mi semana y Mi portal | 1 de 1 por sistema | |
| iPhone y Android, instalada | Cerrar la app, modo avión, abrir desde el ícono | Abre Marcar sin conexión (el cascarón) | 3 de 3 | |
| iPhone y Android | Marcar con QR y sin QR en modo avión; volver la conexión | «Guardada sin conexión», contador, se entrega sola y Recursos Humanos la ve | 3 de 3 | |
| iPhone y Android | Señal intermitente: modo avión justo después de enviar | Al reintentar, `duplicate`; se borra del teléfono | 2 de 2 | |
| iPhone y Android | Un fin de semana sin entregar (≈ 63 h) con varias marcas | Entran con `wide_interval`, cuenta la hora declarada acotada | 1 de 1 | |
| iPhone con llave de iCloud; Android con Google Password Manager | Firma del reto v1 | Verifica en el servidor | 3 de 3 | |
| iPhone con llave de Chrome / Google | Alta: la práctica falla, «Preparar este teléfono», marcar sin conexión | Plan B: marca con la llave del dispositivo | 2 de 2 | |
| iPhone y Android | Llave del dispositivo tras cerrar y reiniciar; Safari y Chrome (dos motores) | Sobrevive y verifica | 2 de 2 | |
| iPhone y Android | Reemitir el acceso con marcas en cola | Las firmadas antes de la revocación entran; las nuevas no se firman | 1 de 1 | |
| iPhone y Android | Lector de QR con moiré, poca luz, Android viejo | Lee; la cámara se apaga al salir | ≥ 4 de 5 | |
| iPhone y Android | Inicio → Marcar y Mi semana → Marcar (navegación de Inertia) | Cámara y ubicación funcionan | 2 de 2 | |
| iPhone y Android | Semana con un día laborable vacío; Recursos Humanos registra el permiso | «Confirmar» apagado con la fecha; después confirma | 1 de 1 | |
| iPhone y Android | Semana confirmada y luego entrega de una marca de esos días | La semana queda pendiente otra vez | 1 de 1 | |
| iPhone (iOS ≥ 16.4, instalada) y Android | Permitir avisos tras la primera marca; Recursos Humanos revisa | Aviso con pantalla bloqueada titulado «Registro de jornada», con el ícono de la empresa: «Recursos Humanos revisó una de sus marcas» o «Respondieron su solicitud de corrección», sin nombres (ni el de la plataforma), hora ni resultado; tocar abre Marcar | 3 de 3; la suscripción sigue tras varios envíos | |
| iPhone y Android | «Salir» con avisos activos | Ya no llega nada | 1 de 1 | |
| Producción (Dokploy) | Envío real a FCM, Apple y Mozilla | 201 (`push.sent`) | 1 de 1 por servicio | |
| iPhone y Android | Dos despliegues seguidos con la app abierta | El worker nuevo toma la versión nueva; el cascarón no queda roto | 2 de 2 | |
| iPhone y Android | `PWA_SW_KILL=true` | La app vuelve a la red, las cachés se borran, las marcas guardadas se entregan | 1 de 1 | |
| Un teléfono con dos empresas instaladas | Abrir cada una sin conexión | Cada una abre su cascarón y no borra la caché de la otra | 1 de 1 | |
| Gmail, Outlook, Facebook, Instagram | Abrir el enlace dentro de la app | Aviso «Ábralo en Safari o Chrome» | 4 de 4 | |
| iPhone y Android, 375 px, claro y oscuro, letra grande | Marcar, Mi semana, cascarón | Legible, sin desborde | 1 de 1 | |
