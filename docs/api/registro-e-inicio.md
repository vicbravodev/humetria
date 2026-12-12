# API de la persona trabajadora — rebanada 1: registro, entrada e inicio

**Este es el contrato que manda** (diseño `docs/superpowers/specs/2026-12-03-worker-native-app-design.md`, §7). Parte de la
propuesta de la app (`humetria-app`, rama `feat/worker-app-simulated`) revisada contra el código el 2026-12-04. Los puntos
marcados **(cambio)** difieren de aquella propuesta y se aprueban junto con el plan
`docs/superpowers/plans/2026-12-04-worker-app-api-access.md`.

Decisiones del dueño (2026-12-04): «Crear llave» no nombra a la persona; se aprueba Sanctum; un teléfono activo por persona;
la API entrega logo y colores. **Pendiente:** dónde guarda la app el token de sesión (asunto de la app; no cambia este contrato).

## 1. Reglas comunes

- Base `/api/worker/v1`. JSON, solo `https` (en desarrollo, ver §7). Sin cookies, sin CSRF y sin CORS.
- Toda petición lleva `Accept: application/json` y `X-App-Version: 1.0.0`. Sin esa cabecera, mal escrita o menor que la mínima
  del servidor: 426. Dentro de `v1` solo se agrega: la app ignora campos que no conoce.
- Instantes en ISO 8601 UTC; la zona para mostrarlos la dice el campo `timezone`.
- El token de invitación viaja **en el cuerpo**, nunca en la dirección.
- Tras entrar: `Authorization: Bearer <token de sesión>`, y la empresa en la ruta (`/companies/{slug}/…`). `slug` desconocido
  o bloqueado, o un token vigente de otra empresa: **404**. Token desconocido, vencido o anulado: 401.
- Firmas: llave pública SPKI DER en base64url (P-256); firma r‖s de 64 bytes en base64url, ECDSA con SHA-256. **(cambio)** El
  mensaje firmado dice para qué es: los bytes ASCII `register:` (registro) o `session:` (entrada) seguidos de los **32 bytes
  crudos** del reto (que viaja en base64url). Así una firma pedida para entrar no sirve para otra cosa (la marca sin conexión
  también firma 32 bytes).
- Toda respuesta lleva `Cache-Control: no-store, private`.
- Privacidad: ninguna respuesta lleva respuestas anónimas (con prueba). Nunca en logs ni bitácora: token de invitación, llave
  pública, reto, firma, token de sesión ni `externalUrl` (los ids de registros sí, como hoy).

### Errores

`{"code": "invitation_unusable"}`. La app decide por `code`; el texto lo pone ella.

| HTTP | `code` | La app muestra |
|---|---|---|
| 401 | `session_expired` | «Su sesión terminó» |
| 401 | `key_unusable` | volver a «Abra su invitación» |
| 403 | `proof_required` | pide un reto, firma, abre sesión de nuevo (§3) y repite |
| 404 | `not_found` | — |
| 410 | `invitation_unusable` | «Esta invitación ya no sirve» |
| 422 | `signature_invalid` · `public_key_invalid` · `challenge_expired` | «Intente de nuevo» |
| 422 | `invalid_request` **(cambio)**: un campo falta o no tiene la forma pedida | «Intente de nuevo» |
| 426 | `upgrade_required` | «Actualice la app» |
| 429 | `too_many_requests`, con `Retry-After` | «Espere un momento» |
| 500, 503 | sin garantía de cuerpo **(cambio)** | «Intente de nuevo» |

Una sola respuesta por causa donde distinguir revelaría algo (enlace usado, vencido, anulado, desconocido, pedido por la
persona, de empresa bloqueada o de persona dada de baja).

**(cambio)** Al entrar, `key_unusable` sale **solo si la firma verifica** contra la llave guardada y esa llave está revocada o
su persona dada de baja: solo quien tiene la llave privada se entera. Todo lo demás (id desconocido o de otra empresa, firma
mala) es `signature_invalid`.

### Objetos comunes

**`company`** **(cambio: iniciales, logo con medidas y variante oscura, `colors` puede ser `null`)**
```json
{ "slug": "aceros-del-norte", "name": "Aceros del Norte", "initials": "AN",
  "logo": { "url": "https://…/logo.png", "width": 120, "height": 32 },
  "logoDark": null,
  "colors": { "light": { "primary": "#0b7a6f", "onPrimary": "#ffffff", "soft": "#e7f2f1" },
              "dark":  { "primary": "#3ccfbd", "onPrimary": "#0f1716", "soft": "#17312e" },
              "band":  { "color": "#0b7a6f", "onColor": "#ffffff" } } }
```
`logo`, `logoDark` y `colors` son `null` cuando la empresa no los puso: la app se ve Humetría. Los colores ya vienen ajustados a
4.5:1 por el servidor. `band` es el color tal como lo eligió la empresa, para una franja de color con texto encima (la banda
de Hoy), y `onColor` el texto que mejor se lee sobre él (oscuro sobre un lima o un amarillo, blanco sobre un azul): un color
claro no se oscurece ahí. `initials` las calcula el servidor (las dos primeras palabras que nombran a la empresa, sin «de»,
«del», «la», «y»…: «Limonar del Pacífico» es LP); la app no las recalcula.

**`person`**: `{ "firstName": "Mariana", "fullName": "Mariana Ríos" }`. El expediente solo tiene el nombre completo:
`firstName` es su primera palabra que no sea un título (Ing., Lic., Dr., Dra., Mtro., Mtra., C.P.), como hoy en el portal
(«Ing. Carlos Ruiz» → «Carlos»).

**`session`**: `{ "token": "…", "idleMinutes": 30, "expiresAt": "2026-12-04T23:00:00Z" }`.

## 2. Registro

### 2.1 `POST /invitations/preview` — no gasta el enlace

```json
{ "token": "…" }
```
200: `{ "company": { … }, "person": { "firstName": "Mariana" }, "center": "Planta Apodaca", "challenge": "base64url de 32 bytes", "challengeExpiresAt": "2026-12-04T15:05:00Z" }`

- Sirve para los dos enlaces que ya salen (`me/{slug}/link/{token}` y `access/{token}`): la app extrae el token.
- Solo enlaces `issued` (Recursos Humanos). Reto de 5 min, ligado al enlace.
- **Solo el primer nombre y el centro** (decisión del dueño, 2026-12-08), para saludar como el lienzo: «Le damos la bienvenida,
  Mariana». Nunca el nombre completo: quien adivinara un código vería solo un nombre de pila. `center` es `null` si su centro
  está archivado o no tiene.

**Con el código corto (2026-12-07, decisión del dueño):** en lugar del token, `{ "code": "K7Q4-MP2X" }` (nunca los dos: 422).
Cada enlace de Recursos Humanos trae un código de 8 caracteres (base 32 de Crockford: dígitos y letras sin I, L, O ni U),
derivado del enlace como su token y guardado solo como hash. Es **la misma invitación escrita corta**: un solo uso, vence
con el enlace, y una invitación nueva lo anula. Sale en el correo de la invitación («Si usa la app de Humetría…») y junto al
enlace que Recursos Humanos entrega en mano; el WhatsApp no lo lleva (su plantilla está aprobada por Meta) y ahí el enlace
abre la app.

- **El QR de la invitación (2026-12-09).** La app tiene «Escanear invitación» y lee lo mismo que se escribe: un enlace (toma su
  token) o un código de 8 caracteres. Hay tres QR; el WhatsApp no lleva ninguno (su plantilla está aprobada por Meta):
  - **(2026-12-11, decisión del dueño)** En el correo de la invitación, junto al enlace y al código: el QR del **enlace**, como
    imagen dentro del correo (PNG con su `cid:`; Gmail y otros esconden SVG e imágenes `data:`, y una imagen pedida a un
    servidor llevaría el enlace a otro lado). Sirve a quien abre el correo en una computadora: lo lee con la app o con la
    cámara del teléfono. La invitación sale por correo y por WhatsApp a la vez, cada uno completo; ninguno es respaldo del otro.
  - En el panel, en «Accesos», junto al enlace que Recursos Humanos entrega en mano (persona sin correo o acceso reemitido): el
    QR del **enlace**, una sola vez como el enlace. La persona lo lee ahí mismo con la app; sin la app, la cámara del
    teléfono abre el enlace.
  - En la página de la invitación (`/me/{slug}/link/{token}`), abierta en una computadora (desde `md`): el QR del **código**,
    no del enlace, porque el token se queda solo en la dirección.
- La app lo manda como lo escribió la persona: el servidor quita espacios y guiones, pasa a mayúsculas y lee O como 0, I y L
  como 1.
- 200 igual que con el token, **más `"token"`**: el de su enlace, para que la app siga como con el enlace (registro §2.2
  con ese token). Con el token no viene.
- Código desconocido, mal escrito o de una invitación que ya no sirve: el mismo 410 `invitation_unusable`.
- Límites aparte (§5): 10 códigos por minuto por dirección y `worker_access.app.code_tries_per_minute` (300) en toda la
  plataforma, porque un código corto se adivina, no se roba. En logs solo `link_id` y `via` (`code` o `link`), nunca el
  código.

### 2.2 `POST /registrations` — gasta el enlace y registra el teléfono, todo o nada

```json
{ "token": "…", "challenge": "…", "deviceKeyId": "uuid v4", "publicKey": "…", "signature": "…",
  "device": { "platform": "ios", "label": "iPhone de Mariana" } }
```
201: `{ "company": { … }, "person": { … }, "deviceKeyId": "uuid", "session": { … } }`

- **(cambio)** `deviceKeyId` lo genera la app antes de enviar. Si la respuesta se pierde, la app prueba entrar con él (§3): si
  entra, quedó registrado; si da `signature_invalid`, no quedó y repite el registro (con un reto nuevo). Sin esto, una
  respuesta perdida deja el enlace gastado y a la persona fuera hasta que Recursos Humanos reemita.
- `deviceKeyId` se guarda y se devuelve en minúsculas (iOS escribe sus UUID en mayúsculas).
- `platform`: `ios` o `android`. `label`: 1 a 60 caracteres, letras, números, espacio y `.-_()`.
- En una transacción: verifica firma y llave, gasta el enlace, revoca el teléfono anterior de la persona (`replaced`), guarda la
  llave nueva y abre sesión. Si algo falla, **el enlace sigue sirviendo**.
- El reto se consume en cada intento, aunque falle: para reintentar se pide otro con `preview`.
- La firma cuenta como prueba reciente. Avisa por correo con «No fui yo»; bitácora con ids.
- **(cambio, aclaración)** «Un teléfono activo» se refiere a teléfonos registrados en la app. La passkey del portal web sigue
  viva hasta el corte y no cuenta. Reemitir, «No fui yo», revocar y dar de baja revocan ambos.
- A quien no tiene correo ni WhatsApp y **ya tiene cualquier llave**, Recursos Humanos no puede entregarle un enlace en mano:
  tiene que reemitir (regla de hoy, que ahora cuenta también el teléfono).

### 2.3 El código de revisión de las tiendas (2026-12-08)

Google Play y App Store revisan la app durante días y en varios teléfonos; una invitación de 48 h y un uso no les alcanza.

- Tres variables del entorno de la plataforma: `WORKER_APP_REVIEW_CODE` (8 caracteres, como el de una invitación),
  `WORKER_APP_REVIEW_COMPANY` (slug) y `WORKER_APP_REVIEW_EMPLOYEE` (id de la persona). Si falta una, o el código no puede ser
  un código, el acceso está apagado y ese código es como cualquier otro que nadie recibió (410).
- `preview` con ese código emite **cada vez** una invitación nueva de esa persona (como la de Recursos Humanos, que revoca la
  pendiente) y sigue igual que con un código normal: devuelve su `token`. Si la empresa está bloqueada o la persona ya no
  está activa, 410.
- Su invitación sale a nombre de la primera persona de la empresa de revisión con `manage-worker-access` (la base exige quién
  emite). El registro (§2.2) sigue igual: un teléfono en uso; el que entra después reemplaza al anterior, que vuelve a entrar
  con el código.
- Se compara en tiempo constante, nunca se escribe en logs (`worker_access.review_access_opened` lleva solo el `link_id`) y
  cuenta para los límites de códigos (§5). La empresa de revisión es de prueba: su centro va en modo campo (se marca desde
  cualquier lugar, sin QR). Se cambia el código después de cada revisión.

## 3. Entrada y sesión

- `POST /companies/{slug}/sessions/challenge` `{ "deviceKeyId": "uuid" }` → 200 `{ "challenge", "challengeExpiresAt" }`.
  Responde igual exista o no la llave. 60 s, un solo uso.
- `POST /companies/{slug}/sessions` `{ "deviceKeyId", "challenge", "signature" }` → 201 `{ "session": { … }, "person": { … } }`.
  Abrir una sesión cierra la anterior de ese teléfono.
- `DELETE /companies/{slug}/session` → 204. «Salir»: no revoca la llave.
- `DELETE /companies/{slug}/device` → 204. «Quitar este teléfono»: revoca la llave y sus sesiones (`removed`). Pide prueba
  reciente. La app no lo permite con marcas sin enviar.
- Sesión: 30 min sin uso, 8 h máximo; prueba reciente de 5 min. Reemitir, «No fui yo», revocar y dar de baja la cierran.
- **(cambio)** La prueba reciente no tiene ruta propia: una sesión solo se abre firmando, así que la prueba es haberla abierto
  hace menos de 5 min. Ante `proof_required` la app pide un reto, firma y usa el token nuevo.

## 4. Inicio

### `GET /companies/{slug}/home`

```json
{
  "now": "2026-12-04T14:02:00Z",
  "company": { },
  "person": { "firstName": "Mariana", "fullName": "Mariana Ríos" },
  "day": {
    "center": "Planta Apodaca", "timezone": "America/Monterrey",
    "schedule": { "start": "08:00", "minutes": 510, "lunchMinutes": 60, "lunchCountedMinutes": 30, "lunchRule": "continuous" },
    "marks": [ { "type": "start", "time": "08:02", "at": "2026-12-04T14:02:00Z",
                "evidence": { "qr": true, "zone": true, "key": true } } ],
    "next": ["break_start", "end"]
  },
  "sections": [
    { "key": "vacations", "label": "Mis vacaciones", "description": "Tiene 12 días disponibles", "pending": 0, "externalUrl": null }
  ]
}
```
- `day` es `null` si la empresa no lleva asistencia: sin pestaña «Marcar». `center` y `timezone` son los del centro base.
- **(cambio)** `schedule`: `start` (o `null` si Recursos Humanos no fijó hora de entrada) y `minutes` acordados para hoy. No
  hay hora de salida: el horario guarda minutos de trabajo, no cuándo termina. `schedule` es `null` en día de descanso o sin
  horario.
- **(cambio, 2026-12-09)** La comida del horario (criterio 2.6 de jornada, «Comida»), los tres `null` si Recursos Humanos no la
  fijó (y entonces nada cambia):
  - `lunchMinutes`: minutos de comida del día, aparte de `minutes`; `0` es sin comida.
  - `lunchRule`: cómo cuenta. `continuous` (jornada continua: su media hora cuenta como trabajada, salga o no del centro;
    art. 63 y 2a./J. 84/2007), `on_site` (no puede salir: cuenta toda la comida; art. 64) o `discontinuous` (más de una hora
    libre fuera del trabajo: no cuenta).
  - `lunchCountedMinutes`: cuántos de `lunchMinutes` cuentan como trabajados: `min(lunchMinutes, 30)`, `lunchMinutes` o `0`.
  - `minutes` son los minutos **trabajados** acordados y ya incluyen la parte de la comida que cuenta. Sale a las:
    `start + minutes + (lunchMinutes − lunchCountedMinutes)`. Con 08:00, 510 y una hora continua, sale a las 17:00.
  - Lo trabajado cuenta la comida **real** (las pausas marcadas), no la acordada: tiempo entre marcas sin pausas, más la parte
    de las pausas que dice `lunchRule` (`continuous`: hasta 30 min; `on_site`: todas; `discontinuous`: ninguna). Una pausa en
    curso no cuenta hasta que termina. Así cuenta el servidor en Mi semana, horas extra y el reporte (`workedMinutes`), solo en
    los días cuyo horario vigente trae regla.
- **(cambio)** `evidence` de cada marca: con qué se probó, para decirlo en la línea de tiempo. `qr`: leyó el QR de la pantalla
  del centro (también sin conexión); `zone`: se tomó dentro de una zona del centro; `key`: la firmó una llave (la del teléfono o
  la del portal), que pide el rostro o la huella. Una marca de la tableta o corregida por RH tiene las tres en `false`.
- `next` manda: la app no calcula la secuencia. Tipos: `start`, `break_start`, `break_end`, `end`. `time` es la hora local
  donde se tomó la marca.
- `sections` en el orden del servidor. La app abre su pantalla por `key` y, mientras no la tenga, no la muestra como botón ni
  cuenta su `pending`. Claves de hoy: `onboarding`, `telework`, `attendance`, `survey`, `engagement`, `custom_surveys`,
  `vacations`, `expenses`, `team`, `hiring`, `internal-jobs`, `seating`, `policy`, `climate`, `feedback`, `support`, `center`,
  `complaints`. `label` y `description` vienen en «usted»; `pending` es 0 cuando nada espera.
- **(cambio, 2026-12-12)** `expenses` ya tiene pantallas en la app (`gastos.md`). Sale con Gastos encendido en su centro,
  con algo pedido sin resolver o con gastos por enviar (aunque su centro lo apague). Su `pending` suma lo que la espera:
  sus gastos por enviar sin comprobante, sus anticipos entregados por comprobar y las solicitudes **de su equipo** que
  esperan su respuesta como jefe (`teamPending` de `gastos.md` §1). Con su centro apagado, lo suyo está congelado y solo
  cuenta lo del equipo. Trae `detail` (`gastos.md` §1.1).
- **(cambio, 2026-12-12)** `detail`: opcional; solo lo trae la herramienta que dice qué espera en ella, para que «Pendientes»
  lo diga (hoy solo `expenses`, con su forma en `gastos.md` §1). Las demás no traen la llave.
- **(cambio)** `externalUrl` no es solo de la encuesta: la llevan `survey`, `engagement`, `custom_surveys`, `complaints` y
  `center`, que siguen en la web. La app las abre en el navegador del teléfono, nunca dentro de ella, y no la guarda ni la
  registra (con prueba en la app). En las demás es `null`.
- Hora: la app cuenta las horas con `now`, no con el reloj del teléfono.

## 5. Límites de peticiones

| Rutas | Por dirección | Además |
|---|---|---|
| invitaciones y registro | 30/min | 10/min por hash del token de invitación; con código, 10/min por dirección y 300/min en toda la plataforma |
| retos y entrada | 300/min | 12/min por llave |
| con sesión | 600/min | 60/min por sesión |

## 6. En el backend

- La llave del teléfono vive en `worker_credentials` con `kind = device` **(cambio)**: las marcas, la aceptación del acuerdo, la
  conformidad y las correcciones ya apuntan ahí, y reemitir, «No fui yo», revocar, la baja, «Accesos» y los conteos ya la leen.
  La llave del plan B del portal sigue en `worker_device_keys`, aparte.
- La sesión es un token de Sanctum cuyo dueño es la llave. La persona nunca es el usuario de la petición.
- Recursos Humanos ve el teléfono en «Accesos», en la lista de llaves, sin pantalla nueva.

## 7. En la app (tras aprobarse)

- `ApiGateway` junto al falso, con `dart:io` (sin paquete). El inicio deja de calcular `next`, las iniciales y la hora de salida.
- Generar `deviceKeyId`; ante una respuesta perdida, probar la entrada antes de repetir.
- Anteponer `register:` o `session:` a los bytes del reto antes de firmar.
- Los tipos de marca de la API son `break_start` y `break_end` (en la app hoy `lunchOut` y `lunchIn`).
- Comprobar el bloqueo de pantalla **antes** de pedir la llave, sin gastar nada.
- «Crear llave» sin nombre («Cree la llave de este teléfono»).
- La app apunta a una base configurable (`--dart-define=API_BASE=…`): simulador de iPhone `http://localhost`, emulador
  `http://10.0.2.2`, iPhone real la IP de la Mac o un túnel `https`. La excepción de iOS para `http` va solo en builds de
  desarrollo. El enlace de invitación se pega o escanea en la app mientras no haya enlaces asociados.

## 8. El enlace abre la app (2026-12-07)

El sitio publica `/.well-known/apple-app-site-association` (iOS) y `/.well-known/assetlinks.json` (Android): la app instalada
abre `/access/*` y `/me/*/link/*` en lugar del navegador, y de la dirección toma el token (§2.1). Cada archivo da 404 mientras
no se configure su app (`WORKER_APP_IOS_APP_IDS`, `WORKER_APP_ANDROID_CERT_SHA256`): entonces el enlace abre la web como hoy.
Sin la app instalada también abre la web. El resto del sitio nunca abre la app.

## Fuera de esta rebanada

Marcar, acuerdo, sin conexión, semana, correcciones, «Regresé a trabajar», avisos y push, la
página que lleva a la tienda, varias empresas en un teléfono (cada una es un registro aparte) y la entrada de los revisores de
las tiendas.
