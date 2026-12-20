# API de la persona trabajadora — rebanada 3: Mi semana, correcciones, vacaciones, marcas sin conexión, ingreso y próximos días

Sigue las reglas comunes de `registro-e-inicio.md` §1 (base, versión, errores, firmas, privacidad) y las de `marcar.md`. Reusa la
lógica del portal web (Mi semana, `WeekController`; correcciones, `CorrectionRequestController`; Mis vacaciones,
`PortalVacationsController`; marcas sin conexión, `OfflineController`): las mismas reglas, los mismos motivos de rechazo, las
mismas actas. Lo único que cambia es quién firma: **la llave del teléfono de la sesión** en lugar de la llave de acceso del
navegador. Nada de esto cambia reglas de jornada ni de vacaciones. Diseño: lienzo de la app, tableros «Mi semana»,
«Correcciones», «Vacaciones» y «Por enviar».

Prefijos de firma (los bytes ASCII seguidos de los 32 bytes crudos del reto, como en `marcar.md`): `sign:` para toda acta
(confirmar u objetar la semana, como el acuerdo) y `correction:` para pedir una corrección. Una firma pedida para una cosa no
sirve para otra.

## 1. Mi semana (criterios 5.2 y 8.1)

### 1.1 Leer una semana

`GET /companies/{slug}/week?start=2026-11-02` (con sesión) → 200. `start` es cualquier fecha de la semana (`Y-m-d`); sin él,
la última semana que ya terminó. La sesión basta para leerla: se abrió firmando con la llave tras la huella o el rostro.

```json
{ "name": "Ana López",
  "week": { "start": "2026-11-02", "end": "2026-11-08" },
  "status": "pending", "answeredAt": null, "answeredWithBadge": false,
  "disputeReason": null, "resolution": null,
  "digest": "64 hex", "blocked": null, "uncoveredDays": [],
  "days": [ { "date": "2026-11-02", "marks": [ … ], "workedMinutes": 480, "scheduledMinutes": 480, "restDay": false,
              "lateMinutes": 0, "missingEnd": false, "absence": null, "holiday": false, "required": true, "uncovered": false,
              "overtimeMinutes": 0, "overtimeApproval": null } ],
  "requests": [ … ],
  "summary": { "ordinaryMinutes": 2400, "overtimeMinutes": 0, "doubleMinutes": 0, "tripleMinutes": 0, "restDayMinutes": 0, "flags": [] },
  "mayConfirm": true, "mayDispute": true,
  "previous": "2026-10-26", "next": null }
```

- Los campos de la semana son los de Mi semana del portal (`PersonWeek`), sin direcciones: `status` es `open` (no ha
  terminado), `pending`, `confirmed` o `disputed`; `blocked` dice por qué aún no se puede confirmar (`no_marks`, `day_open`,
  `uncovered_days`). `requests` son sus correcciones de esa semana con su estado (§2).
- **(cambio, 2026-12-09)** `workedMinutes` incluye la parte de las pausas que cuenta como trabajada según la regla de comida del
  horario vigente ese día (registro-e-inicio §4, `lunchRule`); sin regla, como antes: el tiempo entre marcas sin pausas.
- **(nuevo, 2026-12-11)** `holiday`: el día es festivo. Los de la ley (art. 74 LFT) siempre; con Vacaciones y permisos,
  también los que la empresa configuró ahí. Un festivo no pide marca. Un servidor anterior no lo manda: la app lo toma como
  `false`.
- `mayConfirm`: la semana terminó, está pendiente y nada la bloquea. `mayDispute`: está pendiente o confirmada.
- `previous` y `next`: el lunes de la semana anterior y de la siguiente; `next` es `null` mientras la semana no termina.
- Nunca dónde se tomó cada marca ni con qué aparato.

### 1.2 Confirmar u objetar

1. `POST /companies/{slug}/week/{start}/answer/challenge` → 200 `{ "pending", "challenge", "challengeExpiresAt" }`

```json
{ "answer": "confirm", "digest": "64 hex" }
{ "answer": "dispute", "digest": "64 hex", "reason": "El martes salí a las 19:00, no a las 17:00." }
```

   `digest` es el de la semana que leyó; `reason` (objetar), de 10 a 1000 caracteres. `challenge` es la huella del acta,
   como en el acuerdo.
2. La app pide la huella o el rostro y firma `sign:` + los 32 bytes de `challenge`.
3. `POST /companies/{slug}/week/{start}/answer` `{ "pending", "signature" }` → 201 `{ "week": { … } }`, la semana ya
   respondida. Deja su acta con método `app_key`, como el acuerdo.

Rechazos (en los dos pasos): 422 `{ "code": "week_rejected", "reason": "…" }` con `reason` de Mi semana: `week_not_over`,
`week_disputed`, `already_disputed`, `no_marks`, `day_open`, `uncovered_days`, `week_changed`. Con `week_changed` y
`uncovered_days` trae además `week`, como está ahora, para leerla de nuevo. Confirmar una semana ya confirmada no es error:
200 (paso 1) o 201 (paso 3) con `{ "week" }`. Firma mala, otro teléfono o un `pending` ajeno o vencido: 422
`signature_invalid`.

## 2. Correcciones (criterio 5.4)

La persona pide a RH corregir una marca equivocada o agregar una que le faltó, desde Mi semana o desde una marca rechazada.

1. `POST /companies/{slug}/corrections/challenge` → 200 `{ "challenge", "challengeExpiresAt" }` (60 s, un uso).
2. La app pide la huella o el rostro y firma `correction:` + los 32 bytes del reto.
3. `POST /companies/{slug}/corrections`

```json
{ "challenge": "…", "signature": "…",
  "changes": [ { "markId": "uuid o null", "type": "end", "proposedAt": "2026-11-03 19:00" } ],
  "reason": "Olvidé marcar mi salida.",
  "start": "2026-11-02" }
```

- `changes`: de 1 a 10. `markId` es la marca equivocada; `null` para una que faltó. `proposedAt` es la hora que propone tal
  como la leía su reloj (`Y-m-d H:i`): la zona donde se tomó la marca, o la de su centro para una que agrega.
- `reason`, de 10 a 500 caracteres. `start`: la semana que devuelve (si falta, la de la primera hora propuesta).

201 `{ "week": { … } }`: la semana con su solicitud en `requests`. Rechazo: 422 `{ "code": "correction_rejected",
"reason": "…" }` con los motivos de la web: `reason_invalid`, `future_time`, `too_old` (más de 35 días), `too_many_pending` (10 sin
respuesta), `sequence_invalid`, `type_mismatch`, `already_requested`.
Una marca que no es suya: 404. Firma o reto malos: `signature_invalid` / `challenge_expired`.

Las respuestas de RH llegan en `requests` de cada semana: con su estado (`pending`, `approved` o `rejected`, y por cambio
cuando RH aprobó solo una parte) y la nota de RH cuando la hay, como en Mi semana del portal.

## 3. Vacaciones (LFT arts. 76 a 81; `docs/normas/vacaciones`)

Para una empresa con Vacaciones y permisos; sin el módulo, 404. Pedir y cancelar piden **prueba reciente** (403
`proof_required`, `registro-e-inicio.md` §3), como en el portal.

### 3.1 Lo que la pantalla necesita

`GET /companies/{slug}/vacations?page=1` → 200

```json
{ "today": "2026-12-07",
  "periods": [ { "year": 2026, "granted": 14, "available": 9, "enjoyBy": "2027-06-15", "mayPrescribe": false } ],
  "advanced": 0, "waiting": 3,
  "requests": { "data": [ { "id": "uuid", "type": null, "startsOn": "2026-12-22", "endsOn": "2026-12-24",
                            "workingDays": 3, "status": "pending", "statusLabel": "Pendiente", "hadBalance": true,
                            "rejectionReason": null, "canCancel": true } ],
                "page": 1, "lastPage": 1, "total": 1 },
  "types": [ { "id": "uuid", "name": "Permiso con goce" } ],
  "holidays": [ "2026-12-25" ] }
```

- `available` es lo que le queda por periodo; `waiting`, días pedidos sin respuesta (no salen del saldo hasta que se decide).
- `type`: `null` son vacaciones; si no, el nombre del permiso. `holidays`: los días festivos de hoy a un año, para el
  calendario.

### 3.2 Antes de pedir

`POST /companies/{slug}/vacations/preview` `{ "startsOn", "endsOn", "leaveTypeId": null }` → 200
`{ "workingDays": 3, "hadBalance": true, "shortBy": 0, "continuousNotice": false }`. No escribe nada.

### 3.3 Pedir y cancelar

- `POST /companies/{slug}/vacations/requests` `{ "startsOn", "endsOn", "leaveTypeId": null, "note": "" }` → 201
  `{ "request": { … } }`, la solicitud como en la lista.
- `POST /companies/{slug}/vacations/requests/{id}/cancel` → 200 `{ "request": { … } }`. Una que no es suya: 404. Ya
  decidida o pasada: 422 `{ "code": "already_decided" }`.

Rechazo al pedir o al previsualizar: 422 `{ "code": "leave_refused", "reason": "…" }` con `reason` del portal: `in_the_past`,
`before_hire`, `overlaps`, `no_working_days`, `too_long`, `type_unavailable`. La app pone el texto por `reason` (los mismos
del portal: «La fecha de inicio ya pasó…»).

## 4. Marcas sin conexión (criterio 3.3.1)

Las mismas reglas que las del portal (`RecordOfflineMark`): boleto de un solo uso, el reto canónico v1
(`OfflineChallenge`, fijado en `tests/Fixtures/attendance/offline-challenge-v1.json`), la secuencia, la ventana y la
revisión de RH. Lo único nuevo es el firmante `app_key`: la llave del teléfono de la app.

### 4.1 Boletos

`POST /companies/{slug}/punch/offline/tickets` (con sesión) → 200

```json
{ "tickets": [ { "ticket": "v1.….…", "issuedAt": 1762693200 } ],
  "context": { "tenantId", "employeeId", "centerId", "agreementVersion": 4, "rpId", "offline": true,
               "qrTypes": ["start", "end"], "remote": false } }
```

La app pide un lote al entrar y cada vez que le quedan pocos; cada entrega que verifica trae un lote nuevo (`tickets` y
`context`), como en el portal. `offline: false` apaga marcar sin conexión en el teléfono (la entrega sigue).

### 4.2 Marcar sin conexión

Sin red, la app arma el reto canónico v1 de la marca (empresa, persona, centro, tipo, QR si lo leyó, hora del teléfono en
segundos, posición en enteros ×10⁵ y su precisión, versión del acuerdo, su número `seq`, pase vacío y el boleto), pide la
huella o el rostro y firma `offline:` + los 32 bytes del SHA-256 de esa cadena. Guarda la marca firmada en su cola.

### 4.3 Entrega

`POST /companies/{slug}/punch/offline` **sin sesión** (puede ir en segundo plano, cuando la llave no puede abrir una). Lleva
`X-App-Version`; sin `Authorization`. El cuerpo es el del portal, hasta 20 marcas de una sola persona y 64 KB:

```json
{ "items": [ { "seq": 0, "type": "start", "ticket": "v1.….…", "center_id": "uuid", "qr": null,
               "declared_at": 1762696800, "lat_e5": 2570000, "lng_e5": -10020000, "accuracy_m": 18,
               "device_clock_at": 1762696800, "agreement_version": 4,
               "signer": "app_key", "device_key_id": "el deviceKeyId del registro", "signature": "r‖s base64url" } ] }
```

200 `{ "results": [ { "seq": 0, "status": "received" } ], "tickets": [ … ], "context": { … } }`, una respuesta por marca
como en el portal: `received`; `rejected` con `reason` (`ticket_invalid`, `signature_invalid`, `ticket_reused`,
`already_recorded` o los de la revisión: `ticket_expired`, `agreement_not_accepted`, `sequence_conflict`, `wrong_center`,
`no_position` (llegó sin posición donde se pide: la app no guarda una marca sin ella)…);
`duplicate` con `stored_status` para una entrega repetida; `conflict` para el mismo boleto con otra marca.
Un teléfono quitado antes del boleto no firma; quitado después, sus marcas anteriores a la baja sí cuentan. Un error del
sobre (forma, más de 20, dos personas): 422 `invalid_request`, y la app manda las marcas de una en una. La marca entra
«por verificar» para RH, que ve «Firmada con la llave de la app».

## 5. Pendientes y expediente (Ingreso)

«Pendientes» es la lista de `sections` del inicio (`registro-e-inicio.md` §4) con `pending > 0`: la app la arma sin ruta
nueva. En esta versión abre las suyas (`onboarding`, `attendance` con su semana por confirmar, `vacations`); las demás van a
la web con `externalUrl`. `attendance` es «Confirme su semana» cuando alguna semana espera la respuesta de la
persona: las pendientes que abrió el cierre de días y la última semana terminada (en la zona de su centro) que tiene marcas
y la persona no ha confirmado ni rechazado (2026-12-08), cada una una vez; `pending` las cuenta y `href` abre la más nueva.
Si ninguna espera, viene «Marcar» («Su entrada y su salida», `pending` 0), como antes de la semana por confirmar.

### 5.1 Mi ingreso

Para una empresa con Ingreso y una persona con su expediente en curso; si no, 404. **Todo aquí pide prueba reciente** (403
`proof_required`), como el portal: son sus documentos y sus datos.

`GET /companies/{slug}/onboarding` → 200

```json
{ "startsOn": "2026-12-01", "started": false, "move": false, "center": "CEDIS Escobedo",
  "progress": { "ready": 1, "total": 3 },
  "documents": [ { "id": "uuid", "name": "Comprobante de domicilio", "required": true, "status": "rejected",
                   "rejection": { "reason": "No se lee", "note": "La foto salió borrosa." } } ],
  "identity": { "curp": null, "rfc": null, "nss": null }, "curpFromPdf": "HEGG560427MVZRRL04",
  "contract": { "maritalStatus": null, "nationality": null, "address": null, "genderConfirmed": null, "beneficiaries": [] },
  "maritalStatuses": [ { "value": "single", "label": "Soltero(a)" } ],
  "contractSheet": { "printable": true, "kind": "indefinite", "acknowledged": false,
                     "sign": { "kind": "onboarding.contract", "reference": "uuid" } } }
```

- `status` de un documento: `pending`, `uploaded`, `accepted` o `rejected`. Los campos del primer día son los del portal
  (`FirstDay`).
- `curpFromPdf`: la CURP leída del PDF de su documento «CURP» (con texto, como lo da RENAPO), mientras no tenga una
  registrada y RH no lo haya rechazado; si no, `null`. La app la pone en el campo para que la persona la revise y la guarde
  con `PUT …/data`; nada se guarda solo (2026-12-17).
- `contractSheet.sign` dice qué firmar (§5.3) cuando el contrato ya tiene sus diez fracciones y no lo ha firmado; si no, `null`.

### 5.2 Entregar documentos y datos

- `POST /companies/{slug}/onboarding/documents/{id}` (multipart, campo `file`: PDF o foto JPG o PNG) → 201
  `{ "document": { "id", "status": "uploaded" } }`.
- `PUT /companies/{slug}/onboarding/data` con los campos del portal (`curp`, `rfc`, `nss`, `gender_confirmed` `yes`/`no`,
  `marital_status`, `nationality`, `address`, `beneficiaries` `[{ name, relationship, percent }]` que suman 100) → 200
  `{ "saved": true }`.

Lo que el módulo rechaza va por campo, con el texto del portal en «usted»: 422 `{ "code": "onboarding_refused", "fields":
{ "curp": "Esta CURP ya está registrada en tu empresa" } }`. Un cuerpo sin la forma pedida: 422 `invalid_request`. Un
documento de otro expediente: 404.

### 5.3 Firmar el acuse del contrato

Como el acuerdo (`marcar.md` §3), para los documentos que la app firma (hoy solo `onboarding.contract`; los demás siguen en
la web):

1. `GET /companies/{slug}/sign?kind=onboarding.contract&reference={id}` (con prueba reciente) → 200
   `{ "document": { "title", "text", "fileSha256": null, "withStroke": true }, "signed": null }`; ya firmado,
   `{ "document": null, "signed": { "acta", "signedAt", "folio" } }`.
2. `POST /companies/{slug}/sign/challenge` `{ "kind", "reference", "stroke": { "w": 1000, "h": 400, "strokes": … } }`
   (sin `stroke` o `null`: «No puedo trazar») → 200 `{ "pending", "challenge", "challengeExpiresAt" }`.
3. La app pide la huella o el rostro y firma `sign:` + los 32 bytes de `challenge`.
4. `POST /companies/{slug}/sign` `{ "pending", "signature" }` → 201 `{ "acta", "folio" }` (`firmas.md` §1). Firma mala o `pending` ajeno: 422
   `signature_invalid`; el contrato cambió entre leer y firmar: 409 `document_changed` (leerlo de nuevo).

Un documento que no se le pide a la persona, de otro tipo o ajeno: 404.

## 6. Próximos días (recordatorios de marcaje)

`GET /companies/{slug}/schedule` (con sesión) → 200, sin parámetros. Hoy y los seis días que siguen de la persona de la
sesión, a la hora de su centro, para que la app programe en el teléfono los recordatorios de marcar (entrada, regreso de
comida, salida). Solo se lee; no cambia nada, y `/home` (`registro-e-inicio.md` §4) sigue igual.

```json
{
  "timezone": "America/Mexico_City",
  "days": [
    { "date": "2026-12-09", "off": null, "schedule": { "start": "09:00", "minutes": 480, "lunchMinutes": 60,
      "lunchCountedMinutes": 30, "lunchRule": "continuous", "startsAt": "2026-12-09T15:00:00Z", "endsAt": "2026-12-09T23:30:00Z" } },
    { "date": "2026-12-10", "off": "holiday", "schedule": null }
  ]
}
```

- `days`: siempre siete, el primero es hoy en la zona del centro (`timezone`), en orden.
- `schedule`: lo pactado ese día con el horario vigente ese día, con los mismos campos que `day.schedule` de `/home`, más
  `startsAt` y `endsAt`: los instantes (UTC) en que empieza y termina la jornada. `endsAt` = inicio + `minutes` + la parte de la
  comida que no se trabaja (`lunchMinutes` − `lunchCountedMinutes`). Sin hora de entrada (`start: null`), ambos son `null`.
  `null` en un día de descanso, sin horario, antes de la fecha de ingreso o con `off`.
- `off`: por qué no se trabaja ese día, o `null`. `holiday` (los de la ley, art. 74 LFT, siempre; con Vacaciones y permisos,
  también los que la empresa configuró ahí), `vacation` o `leave` (vacaciones o permiso aprobados; nunca el tipo del permiso).
  Un festivo gana.
- Sin sesión: 401. Empresa sin registro de jornada, ajena o persona que ya no está: 404. `Cache-Control: no-store, private`.

La app lo lee al abrir y cada vez que cambia el día; si falla o responde 404 (por ejemplo, antes de que esta ruta llegue a
producción), recuerda solo el día de hoy con lo que trae `/home`.

## 7. Límites

| Rutas | Por dirección | Además |
|---|---|---|
| semana, próximos días, correcciones y boletos | 600/min | 30/min por sesión (los de `marcar.md`) |
| entrega sin conexión | 600/min (las del portal) | |
| vacaciones, ingreso y firmas | los de la sesión de la app (`worker-api-session`, `registro-e-inicio.md`) | |
