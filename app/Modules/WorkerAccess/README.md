# WorkerAccess (Acceso de la persona trabajadora)

La identidad de la persona que trabaja, que no tiene cuenta: su llave (de acceso, WebAuthn, o la del teléfono en la app),
sus enlaces de un solo uso y su sesión. Diseño: `docs/superpowers/specs/2026-11-14-worker-access-design.md`. Existe para toda empresa no bloqueada; no
es una herramienta del catálogo.

## Tablas

- `worker_credentials`: las llaves, de dos clases (`kind`): `passkey`, la llave de acceso del portal web, y `device`, la del
  teléfono registrado en la app (`credential_id` `device:{uuid}`, `public_key` SPKI ECDSA P-256, `platform`; a lo más una en uso
  por persona, índice único parcial). `credential_id` y `public_key` nunca llegan a una página, un log ni la bitácora.
  `registered_via` (`issued_link`, `session`) y `revoked_reason` (`reissued`, `revoked_by_hr`, `not_me`, `left_company`, y del
  teléfono `replaced`, `removed`). Lo que firma o cuenta llaves de acceso filtra `passkey` (`WorkerCredentials::hasPasskey`);
  revocar, «Accesos» y «tiene llave» leen las dos.
- `personal_access_tokens` (Sanctum): las sesiones de la app; el dueño del token es la llave del teléfono, nunca un usuario.
- `worker_device_keys`: la llave del dispositivo de la app (plan B de las marcas sin conexión): solo su llave pública (SPKI),
  nunca a una página, un log ni la bitácora. `revoked_reason` (`reissued`, `not_me`, `replaced`, `left_company`).
- `worker_badges`: el gafete de quien marca en la tableta del centro sin teléfono (criterio 5.5). Solo el SHA-256 del código
  (12 caracteres de Crockford base32, normalizado: sin guiones, mayúsculas, O→0, I/L→1) y el bcrypt del PIN de seis números,
  que la persona elige y RH nunca ve; `failed_attempts`, `locked_until` (cinco PIN equivocados, 15 min) y `revoked_reason`
  (`reissued`, `revoked_by_hr`, `left_company`). A lo más uno en uso por persona (índice único parcial). El código y el PIN nunca
  van a una página (salvo el código una vez, al emitirlo), un log ni la bitácora.
- `worker_access_links`: enlaces de un solo uso. Solo el hash del token; `issued` (RH, 48 h, permite crear una llave) o
  `requested` (la persona, 30 min, solo abre sesión). Un UPDATE condicional lo gasta una vez.
- `worker_access_states`: una fila por persona con `valid_after`; toda sesión abierta antes deja de valer.
- `worker_portal_codes`: el código corto de una página del portal de una empresa (`/m/{code}`), el mismo para toda su gente; no
  es credencial.
- `worker_sent_notices`: un aviso del portal que va por WhatsApp (persona, plantilla, sus palabras, página y de qué trata); se
  borra al mes (`model:prune`).
- `worker_notice_mutes`: los temas de avisos que la persona apagó por WhatsApp (solo los que se pueden apagar: asistencia,
  vacaciones, gastos y resultados de encuestas); una fila por tema apagado. El correo nunca se apaga. Se configuran en el
  portal → Mis avisos.

## Sesión

Una sesión, dos entradas: la llave o un enlace. Vive en la entrada `worker` de la sesión de Laravel; solo
`Support/WorkerSessionStore` la toca (guard `worker` en `config/auth.php`). Vale si es de la empresa del slug, se usó en
los últimos 30 min, se abrió hace menos de 8 h, es posterior a `valid_after`, la persona sigue activa y la empresa no está
bloqueada; si no, se borra. Entrar y salir regeneran el id; «Salir» borra solo esa entrada y destruye el id viejo. Valores en
`config/worker_access.php`.

Quién abre sesión con llave: entrar con ella (`EntryController`) y, por el contrato `WorkerSignIn` (`Support/KeySignIn`), una
firma verificada al marcar o al leer «Mi semana» (Attendance). Si ya hay sesión de llave de esa persona solo renueva la prueba
reciente (mismo id); en cualquier otro caso (sin sesión, de otra persona o de enlace) abre una de llave con id nuevo y registra
`worker_access.entered` (`via: key`). Una sesión de enlace pedido nunca gana el derecho de crear llaves: solo una firma de llave
real la convierte en sesión de llave. La tableta del centro y la entrega sin conexión nunca la abren.
Cerrarla («Salir», «No soy») emite `WorkerSessionClosed`, sin ids: Attendance olvida a quien marcó o leyó su semana en ese
navegador, para que nadie empiece el acta de otra persona.

Toda sesión que `start()` abre con llave deja que el teléfono recuerde a la persona 30 días (`Support/KnownPerson`: cookie
`worker_known` cifrada, httpOnly, ruta `/me/{slug}`, con la persona, la llave y cuándo se dejó). `WorkerSignIn::remembered()` la
acepta solo si esa llave sigue en uso, se dejó después de `valid_after` y hace menos de 30 días, la persona sigue activa y la
empresa no está bloqueada. Solo sirve para saludar (nombre y siguiente paso en Marcar): nunca abre sesión. Un enlace no la deja.
`WorkerSignIn::close()` («¿No es usted?» en Marcar y «Salir») cierra la sesión, la borra y registra `worker_access.left`.
`WorkerSignIn::withKey()` da la persona solo si su sesión se abrió con llave.

Una página de la persona (`/me/{slug}/...`) lleva `ResolveWorkerTenant` y `RequireWorkerSession` (no `auth:worker`, que haría
a la persona el usuario de la petición). Sin sesión, la página lleva a la entrada de esa empresa y guarda el destino
(`Support/WorkerDestination`: solo una página `/me/{slug}/...` de la misma empresa en este sitio, en su propia llave de
sesión y solo por 10 minutos, nunca en `url.intended` del panel); al entrar con llave, con un enlace pedido o tras crear la llave de un enlace de RH,
la persona llega ahí una vez. `WorkerSession` se lee una vez por petición (`Support/RequestWorkerSession`).

## API de la app

`/api/worker/v1` (`routes/worker-api.php`), contrato en `docs/api/registro-e-inicio.md`: **manda**. Sin cookies, sin sesión
web ni CSRF y sin CORS; toda petición dice su versión (`X-App-Version`; por debajo de `worker_access.app.min_version`, 426) y
todo error es `{"code": "..."}`.

- **Registro:** `invitations/preview` enseña la empresa de una invitación de RH y da un reto, sin gastarla, por su token o por
  su código corto (`WorkerAccessLink::codeFor`, 8 caracteres derivados del enlace, guardado solo su hash; entonces devuelve
  el token); `registrations`
  (`Actions/RegisterAppPhone`) verifica la firma, gasta el enlace, reemplaza el teléfono anterior, guarda la llave, abre sesión
  y avisa por correo con «No fui yo», todo o nada.
- **Entrada:** `sessions/challenge` y `sessions` (`Actions/EnterWithAppPhone`); el teléfono firma `session:` + los 32 bytes
  del reto (`register:` al registrarse), para que una firma de marca no abra sesión.
- **Sesión:** `Middleware/RequireAppSession` (30 min sin uso, 8 h máximo, `valid_after`, llave y persona vigentes), con las
  mismas reglas que la web; `RequireAppProof` pide haberla abierto hace menos de 5 minutos. `DELETE session` sale;
  `DELETE device` (`RemoveAppPhone`) revoca el teléfono. La persona se lee con `AppSession::of($request)`.
- **Inicio:** `home` da el día (`WorkerDays`: centro, zona, horario de hoy, marcas, qué sigue) y las secciones
  (`WorkerSections`); una sección `external` (encuestas, denuncias, página del centro) sigue en la web y viaja con su
  dirección, que la app no guarda ni registra.
- **Otros módulos en la API:** sus rutas (como `routes/attendance-app.php`, Marcar) llevan los alias `worker.app.version`
  y, tras entrar a la empresa, `worker.app`, y leen por el contrato `WorkerApp`: quién y con qué teléfono, un reto de 60 s por
  propósito (`mark`, `agreement`) y si el teléfono firmó `{propósito}:` + sus 32 bytes (`signed`, `challenge_expired`,
  `signature_invalid`). Una firma de un propósito no sirve para otro ni para entrar.
- Ni el token de invitación, la llave pública, el reto, la firma, el token de sesión ni `externalUrl` llegan a logs o bitácora.

## Confirmación sin firma

Un acuse que se firma (módulo `Signatures`) conserva su ruta vieja de un toque solo para quien **no tiene llave en uso**: el
alias **`worker.keyless:{página}`** (`Http/Middleware/RequireNoKey`), después de `RequireWorkerSession`, responde 409 a quien
tiene una, con la dirección de la página del módulo donde firma (`X-Inertia-Location`, así una visita de Inertia va ahí).

## Prueba reciente

Lo delicado pide que la persona haya probado que es ella hace menos de 5 minutos (`proof_at` de su sesión,
`worker_access.proof.minutes`). Cada módulo lo pide en su archivo de rutas con el alias **`worker.proof`**
(`Http/Middleware/RequireRecentProof`), después de `RequireWorkerSession` (`RouteSecurityTest` lo exige). Sin prueba reciente
el servidor no entrega el contenido ni acepta el envío:

- Una página (`GET`) lleva a `worker.proof.show` (`/me/{slug}/proof`) y, ya probada, regresa a ella (`WorkerDestination`).
- Un envío regresa a la página de donde salió (solo una de `/me/{slug}/...` de esa empresa; si no, al inicio) con el flash
  `proofRequired` (el paso de prueba). `components/worker-access/recent-proof-dialog.tsx`, montado una vez en `app.tsx`,
  lo abre y, ya probada, reenvía el último envío de Inertia de la página (mismos datos).
- JSON: 403 con `proofRequired: true` (401 sin sesión).

Cómo prueba la persona (`Support/ProofSteps`): con al menos una llave activa, firma con ella (reto de contexto
`proof:{sesión}`; una llave ajena, revocada o de otra empresa da la misma respuesta) y **no se le ofrece código**. Sin llave,
pide un código de seis dígitos por correo (`SendProofCode`, `Notifications/ProofCode`, inmediato, nunca en cola): en caché
solo su HMAC ligado a la persona y a la sesión, 10 minutos, 5 intentos (el sexto se rechaza aunque sea correcto), uno nuevo
anula el anterior y nunca es igual; 3 envíos por persona y por sesión cada 10 minutos (`Support/ProofCodes`). Sin llave ni
correo no puede probar: que pida su acceso a Recursos Humanos. Entrar con llave ya es una prueba; entrar con un enlace no.
Logs: `worker_access.proof_given` (`via`: `key` con `key_id`, o `code`), `worker_access.proof_refused`,
`worker_access.proof_code_sent`; nunca el código ni el correo. Sin bitácora.

Rutas delicadas: `portal.support.show` (el mensaje de apoyo de la NOM-035); `portal.policy.acknowledge`;
`portal.seating.acknowledgments.store`; `portal.vacations.requests.store`, `portal.vacations.statements.acknowledge`,
`portal.vacations.team.approve`, `portal.vacations.team.reject`; `portal.documents.acknowledge`, `portal.equipment.respond`,
`portal.visits.confirm`; `worker.device-key.options` y `worker.device-key.store` (registrar la llave del dispositivo); en «Contratación» (Reclutamiento, solo
jefes que contratan), todo lo que muestra candidatos o se envía: `portal.hiring.vacancies.show`,
`portal.hiring.applications.show`, `portal.hiring.applications.cv`, `portal.hiring.scorecards.store` y
`portal.hiring.requisitions.*` (su inicio, `portal.hiring.show`, solo lleva conteos y no la pide); en «Vacantes internas», sus postulaciones y cómo va cada una (`portal.internal-jobs.mine`) y postularse (`portal.internal-jobs.apply`); la lista de vacantes abiertas (`portal.internal-jobs.index`) no la pide.

## Reglas

- Quién es la persona lo lee de `Organization\Contracts\Newcomers` (`Support/PortalPeople`), no del `Roster`: quien
  recién entró llega sin sexo (lo trae su CURP, que captura en «Mi ingreso») y quizá sin área ni centro, y aun así recibe su
  enlace, abre su sesión y prueba que es ella. Solo quien no tiene nombre (un padrón sindical que no lo dio) no tiene portal.
  Las listas de RH («Accesos», invitar a un centro) siguen en el `Roster`: ahí solo aparece quien ya tiene centro y área.
- Crear una llave: solo con una sesión que entró con un enlace `issued` o con otra llave, hasta 3 activas. Un enlace
  `requested` nunca. Cada llave nueva avisa a la persona con «No fui yo» (dirección firmada), que la anula, mueve
  `valid_after`, anula sus enlaces y avisa al contacto de la empresa.
- Pedir un enlace, fallar una firma y abrir un enlace que no sirve responden igual exista o no la persona. La pantalla
  de entrada no muestra nombres.
- Ni el token, ni su hash, ni el correo escrito llegan a logs, bitácora o props (`tests/Feature/WorkerAccess/PrivacyTest.php`).

## Llave del dispositivo y pase sin conexión

Plan B de las marcas sin conexión cuando la llave de acceso no firma: la app guarda en el teléfono una llave ECDSA P-256 no
extraíble y la persona la registra con conexión. Todo es JSON, con sesión y el CSRF normal (`routes/worker-access.php`,
`DeviceKeyController`, limitador `worker-device-key`):

- `POST device-key/options` da un reto de 32 bytes (en caché 60 s, de una empresa y una sesión, un solo uso) y
  `POST device-key` registra la llave: la prueba de posesión es la firma de los **32 bytes crudos** del reto. Ambos piden
  prueba reciente (403 `proofRequired` sin ella, que la app resuelve con el diálogo de prueba). Responde 201
  `{deviceKeyId, pass, passId, passExpiresAt}`.
- Hasta 3 en uso por persona (`worker_access.device_keys_max`): la cuarta reemplaza a la menos usada (`replaced`), nunca 409.
  `RegisterDeviceKey` cuenta bajo el candado de la persona.
- El **pase** (`Support/OfflinePasses`, sin tabla) es `v1.{payload}.{hmac}`: HMAC con `APP_KEY` y `APP_PREVIOUS_KEYS`, ligado a
  la llave y la persona, de 24 h (`worker_access.pass_hours`). `POST device-key/pass` lo renueva con sesión al abrir `/me`
  (sin prueba reciente): quien usa el plan B entra a `/me` con conexión al menos una vez al día. El pase dice quién es; la
  vigencia la juzga Attendance con la hora declarada de cada marca.
- «Reemitir», «No fui yo» y la baja de la persona (`left_company`) revocan estas llaves; «Salir» no, y revocar una llave de
  acceso tampoco. La bitácora de la reemisión y de la baja trae `device_keys_revoked` cuando hubo.
- Ni la llave pública, ni el reto, ni la firma, ni el pase llegan a logs, bitácora o props
  (`tests/Feature/WorkerAccess/PrivacyTest.php`); `RedactSensitiveData` cubre `challenge`, `signature`, `pass` y `device_key_id`.
- Inicio (`worker.home`) trae `slug` y `deviceKey {optionsUrl, storeUrl, proof}` (null si la empresa no tiene Asistencia).

## App instalable

Cada empresa tiene su app bajo `/me/{slug}` (`InstallableAppController`, rutas `worker.app.*` en `routes/worker-access.php`):
el manifest, el service worker (`/me/{slug}/sw.js`, alcance `/me/{slug}`, `Service-Worker-Allowed`) y el cascarón sin conexión
(`/me/{slug}/offline`). Las tres son GET **sin sesión ni cookie** (cada petición sin cookie abriría una sesión nueva en
Redis, y un teléfono instalado las pide seguido) y no llevan nada de nadie. El worker guarda solo
archivos del build y el cascarón, nunca HTML de Inertia ni datos de personas. `PWA_SW_KILL=true` (`worker_access.pwa_sw_kill`)
lo apaga en todos los teléfonos con un worker que borra sus cachés y se desregistra; nunca apaga la entrega de marcas.
El worker se compila aparte (`npm run build:sw`, `PWA_WORKER=sw`) a `public/build/pwa/sw.js`, un archivo sin `import`.

## Panel: «Accesos»

`/admin/{tenant}/access` (`tenant.worker-access.*`, `routes/worker-access-panel.php`), para toda empresa con o sin
herramientas; un sindicato recibe 404. `view-worker-access` (owner, hr, viewer) lo ve; `manage-worker-access` (owner, hr)
actúa. Por persona: con llave, invitada (un enlace `issued` que aún abre) o sin invitar; sus llaves en uso, respaldo y último uso;
las revocadas, plegadas con su motivo (las últimas cinco y cuántas más).
Acciones: invitar (`IssueAccessLink`), invitar a un centro (`InviteCenter`, un job `SendWorkerInvitation` por persona sin
llave ni invitación vigente, con 3 intentos; si el envío falla, el enlace se revoca y la persona vuelve a «sin invitar»; quien no
tiene correo pero sí celular recibe la invitación por WhatsApp si la empresa puede mandarla, y las que nada alcanza se cuentan),
reemitir (`ReissueAccess`, CUJ 7: en una transacción revoca todas
las llaves con `reissued`, mueve `valid_after`, anula sus enlaces y emite uno nuevo) y revocar una llave (`RevokeCredential`,
`revoked_by_hr`: deja de verificar, mueve `valid_after` para cerrar toda sesión abierta de la persona y revoca sus llaves de
dispositivo con la misma razón). Para una persona a quien no alcanza ningún canal (sin correo
y sin WhatsApp) el enlace se muestra una vez en el flash `accessLink`; la bitácora (`worker_access.link_issued`, `delivered_by_rh`) guarda quién lo mostró.

## Contratos

- `WorkerSession::current(): ?WorkerIdentity`: la persona de la sesión de esta petición.
- `WorkerSignIn`: `open(SignedBy)`, `close()`, `remembered()` y `withKey()` (ver «Sesión»).
- `WorkerLinks`: `home()` y `to($route, $parameters)`, direcciones de la persona sin credencial.
- `WorkerInvitations::send($employeeId, $issuedBy): InvitationOutcome`: RH emite el enlace (`sent`, `without_email` con
  el enlace para mostrarlo una vez, `unavailable`).
  La invitación (`IssueAccessLink`) sale por correo y por WhatsApp a la vez, cada uno completo y por su lado (decisión de
  Victor, 2026-12-11: si uno falla o no se ve, queda el otro): por correo siempre que la persona tenga dirección (sale aunque
  ningún canal de la empresa llegue a ella), y además por WhatsApp (`worker_invite_v2`, con un mensaje apartado del cupo)
  cuando `WHATSAPP_WORKER_INVITE=true` y el canal de la empresa alcanza su celular (`ChannelPicker::route` sin correo), sin
  importar qué canal puso primero; sin cupo, solo correo. El correo sale primero, al momento. El token del enlace se deriva de su id y de
  `APP_KEY` (`WorkerAccessLink::tokenFor`), para que el job de WhatsApp lo reconstruya (`Support/WorkerInvitationLinks`); solo
  se guarda su hash; si `APP_KEY` rotó desde que salió, el token ya no coincide y no sale ni por WhatsApp ni por correo
  (`worker_access.link_token_unrecoverable`): RH lo emite de nuevo. Si WhatsApp falla, `Listeners/FallBackToMail` no manda
  nada más: quien tiene correo ya lo recibió por ahí y el enlace sigue abriendo; a quien no tiene, el enlace se le revoca para
  que aparezca sin invitar. La demo queda igual. El botón abre `access/{token}` (`worker.link.short`, `ShortLinkController`): busca el enlace
  en cualquier empresa y redirige a `worker.link.show` sin gastarlo; uno que no abre da la pantalla de enlace que no sirve.
- `PortalNotices::send(PortalNotice): void`: el WhatsApp de un aviso del portal (una respuesta, un recordatorio), aparte de su
  correo: el módulo manda **siempre** su correo a quien tiene dirección, antes de llamar aquí (decisión 1; un reintento por
  falla del correo no encola un segundo WhatsApp). Sale por WhatsApp si la persona está activa, la plantilla está habilitada,
  `ChannelPicker` alcanza su celular con el tema encendido por la empresa (el orden de canales ya no importa), no apagó el
  tema (si no es obligatorio y la empresa le deja apagarlo) y cabe en el 80 % del cupo del mes; si no, queda
  `worker_access.notice_whatsapp_skipped` con `template` y `reason` (`inactive`, `template_disabled`, `closed`, `muted`,
  `quota`). Al salir guarda `worker_sent_notices` y su botón abre `m/{code}` (`worker.notice.short`, `NoticeLinkController`),
  que solo redirige a la página exacta, que pide la llave o la sesión de siempre. `reachesByWhatsApp(employeeId, mobile,
  template)` aplica las mismas reglas sin el cupo (la persona activa incluida); los repartos de acuses lo usan antes de
  despachar. Si el WhatsApp falla por cualquier causa, `AnnounceUndeliveredNotice` solo deja `worker_access.notice_undelivered`:
  el correo ya salió; no hay segundo correo ni otro canal (quien no tiene correo ni WhatsApp no recibe el aviso). `access_link_v1` y `key_registered_v1` siguen solo por correo: un
  código de página no puede llevar el enlace de un solo uso ni el «No fui yo» firmado sin volverse credencial.
- `NoticeMutes`: `mutedTopics(employeeId)` (los temas que apagó la persona) y `counts()` (cuántas personas apagaron cada tema,
  nunca quién), para Humi y la pantalla de la empresa (Canales → Avisos).
- `WorkerSection::for(WorkerIdentity): ?WorkerSectionLink`: lo que cada herramienta ofrece en el inicio (`/me/{slug}`). Cada
  módulo etiqueta la suya `worker.sections`; `Support/WorkerSections` las junta en un orden fijo y una que falla se reporta
  y se omite sin tumbar el inicio.
- `WorkerSignatures` y `WorkerCredentials`: firmar y leer llaves (los usa Attendance). `WorkerKeys`: crear una llave.
  `WorkerSignatures::verifyChallenge($expected, $response, $ticketIssuedAt)` verifica un reto que armó quien llama (la marca
  sin conexión; `$expected` son los 32 bytes crudos del SHA-256 de su cadena canónica): sin caché, sin contador y sin escribir
  nada, así que verificar dos veces la misma firma da lo mismo. Una llave revocada después de `$ticketIssuedAt` todavía
  verifica y `SignedBy::$revokedAt` lo dice; una revocada en ese instante o antes da null. No pregunta si la persona sigue
  activa: eso es de quien llama.
- `DeviceKeySignatures`: `passId($pass)` lee el id de un pase de la empresa actual sin mirar vigencia ni revocación (Attendance lo
  necesita para armar el reto) y `verify($expected, $signature, $pass, $ticketIssuedAt)` dice qué llave del dispositivo firmó
  (`DeviceSigned`, con `revokedAt` con la misma regla contra el boleto); solo lee.
- `WorkerBadges`: el gafete de la tableta del centro. `issue` (repone el que había en uso), `revoke`, `clearPin` (los llama
  Attendance con su revisión de 5.4 y su bitácora), `verify(code, pin)` y `choosePin(code, pin)` (solo mientras no tiene PIN),
  `stillValid(badgeId)` (cada paso de la tableta después del PIN), `summaries` (lo que ve RH: desde cuándo, PIN elegido, bloqueo;
  nunca el código) y `count`. Toda falla de `verify` y `choosePin` (gafete desconocido, PIN equivocado, bloqueado, revocado, sin
  PIN, persona dada de baja) da el mismo null, con el mismo costo de bcrypt; el intento se cuenta antes de comparar, bajo un
  `lockForUpdate`. Evento `BadgeLocked(employeeId, badgeId)` tras el commit (Attendance lo lleva a la bitácora).
- Evento `WorkerAccessRevoked(employeeId, reason, ?credentialId)`: se le quitó el acceso a la persona sin tener su teléfono en la mano.
  Lo dispara, después del commit y solo si algo cambió, `RevokeCredential` (`revoked_by_hr`, con el id de la llave), `ReissueAccess`
  (`reissued`), `DisownKey` (`not_me`, con el id) y `RevokeOnDeactivation` (`left_company`, aunque no tuviera llaves: sus sesiones
  terminan). «Salir» no dispara nada. Lo escucha `Notifications` para borrar las suscripciones push de la persona.
