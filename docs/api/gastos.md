# API de la persona trabajadora — Gastos

Sigue las reglas comunes de `registro-e-inicio.md` §1 (base, versión, errores, sesión, privacidad). Reusa la lógica de «Mis
gastos» del portal web (`Expenses\Support\PortalPages`, `DraftPages`) y las mismas acciones (`CaptureExpense`,
`SendReimbursement`, `MoveDraftToAdvance`, `CancelRequest`, `SubmitRequest`, `AddProofLine`, `SubmitProof`…): las mismas
reglas y los mismos textos de rechazo que el portal. Reembolsos y anticipos salen juntos (§4b).

- Para una empresa con Gastos; sin el módulo, **404** en todas las rutas.
- La persona sale siempre de la sesión de la app (`Authorization: Bearer`), nunca del cuerpo: un `employee_id` enviado se
  ignora. Solo ve y toca lo suyo: un gasto o una solicitud de otra persona, de cualquier empresa, es **404** `not_found`.
- Toda respuesta lleva `Cache-Control: no-store, private`. Montos en pesos como texto con dos decimales (`"1500.50"`), sin
  signo ni separador de miles; los montos que se **envían** también van como texto (`"1500.50"` o `"1500"`). Fechas
  `YYYY-MM-DD` en la zona de México.
- Privacidad: ni el motivo, ni las descripciones, ni por qué se pasó de la política, ni el archivo llegan a los logs (con
  prueba, `tests/Feature/Expenses/LogPrivacyTest.php`). Ninguna respuesta dice dónde vive un archivo: solo qué lo prueba
  (`"xml"`, `"pdf"`, `"photo"`).

### Prueba reciente y Face ID

| Qué | En el servidor | En el teléfono |
|---|---|---|
| Ver (`GET /`, una solicitud, el archivo de un gasto) | solo la sesión | nada |
| Guardar un gasto, ponerle su comprobante (§3.1, §3.4) | solo la sesión | Face ID antes de mandarlo, cada vez |
| Leer una factura, borrar un gasto (§3.2, §3.6) | solo la sesión | nada |
| Corregir un gasto (§3.3) | solo la sesión | Face ID (confirmación local) antes de guardar la corrección |
| Pedir el reembolso, pasar un gasto al anticipo (§3.7, §3.8) | **prueba reciente** | Face ID siempre (`withFreshProof`) |
| Cancelar, cambiar el comprobante de una partida o quitarla (§4) | **prueba reciente** | Face ID siempre (`withFreshProof`) |
| Agregar un gasto al anticipo (§4b) | solo la sesión | Face ID antes de mandarlo, cada vez |
| Pedir anticipo, enviar la comprobación, «No gasté nada» (§4b) | **prueba reciente** | Face ID siempre (`withFreshProof`) |

«Prueba reciente»: la sesión se abrió hace menos de 5 minutos; si no, **403** `{ "code": "proof_required" }` (firmar de nuevo
y repetir, `registro-e-inicio.md` §3). Guardar y poner el comprobante van solo con la sesión a propósito: un gasto que esperó
en el teléfono sin señal («Por subir») puede llegar horas después del Face ID.

### Gastos apagado en el centro

Con Gastos apagado en el centro de trabajo de la persona, todo lo suyo queda **congelado**: lo ve (`frozen: true`), pero
guardar, corregir, poner comprobante, borrar, pasar al anticipo, pedir el reembolso o pedir anticipo responden **422**

```json
{ "code": "center_disabled", "fields": { "request": "Gastos está apagado en su centro. Sus gastos se guardan sin cambios hasta que lo vuelvan a prender." } }
```

La app conserva lo que espera en el teléfono y lo reintenta cuando `GET /` ya no diga `frozen`. Lo que ya pidió lo sigue
pudiendo cancelar (§4), y un anticipo ya entregado se sigue comprobando: agregar gastos y enviar la comprobación (§4b, C-19).

## 1. Lo que la pantalla necesita

`GET /companies/{slug}/expenses?page=1` → 200

```json
{
  "today": "2026-11-02",
  "canAsk": true,
  "frozen": false,
  "canAskAdvance": true,
  "teamPending": 2,
  "attention": [],
  "openAdvances": [
    { "id": "5e1a2b3c-4d5e-4f60-8a7b-9c0d1e2f3a4b", "reason": "Visita a la planta de Monterrey", "released": "5000.00",
      "left": "3500.00", "proofDueOn": "2026-12-01" }
  ],
  "pending": {
    "data": [
      { "id": "0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f", "category": "Hospedaje", "categoryId": "2c8f1d4b-3a5e-4f60-9bac-1d2e3f4a5b6c",
        "amount": "3000.00", "spentOn": "2026-10-30", "description": null, "exceedsPolicy": false, "overrunReason": null,
        "receipt": "xml", "invoice": { "issuer": "HOTEL DE PRUEBA", "total": "3000.00" } },
      { "id": "1c7a0d3f-8e2b-4d4c-af90-2b3c4d5e6f70", "category": "Alimentos", "categoryId": "1b7e0c3a-2f4d-4e5f-8a9b-0c1d2e3f4a5b",
        "amount": "350.00", "spentOn": "2026-10-29", "description": "Al aeropuerto", "exceedsPolicy": true,
        "overrunReason": "Era de noche", "receipt": null, "invoice": null }
    ],
    "total": "3350.00",
    "missingReceipts": 1
  },
  "requests": { "data": [], "page": 1, "lastPage": 1, "total": 0 },
  "categories": [ { "id": "1b7e0c3a-2f4d-4e5f-8a9b-0c1d2e3f4a5b", "name": "Alimentos" } ],
  "projects": [ { "id": "3d902e5c-4b6f-4071-acbd-2e3f4a5b6c7d", "name": "Planta norte" } ],
  "proofBusinessDays": 10,
  "caps": { "2c8f1d4b-3a5e-4f60-9bac-1d2e3f4a5b6c": "2500.00" },
  "noInvoice": { "perExpense": "500.00", "perRequest": null, "left": null },
  "limits": { "maxLines": 20, "maxPending": 50, "photoKb": 8192, "documentKb": 20480, "xmlKb": 1024 }
}
```

- `canAsk`: su centro tiene Gastos encendido. `frozen` es lo contrario (`!canAsk`): todo lo suyo se ve y nada cambia.
- `canAskAdvance`: «Pedir anticipo» se puede: `canAsk`, y la empresa no bloquea un anticipo nuevo mientras tenga otro abierto
  (en aprobación, sin comprobar o por devolver). Si no, la línea «Pedir anticipo» no sale.
- `openAdvances`: sus anticipos **entregados** que está comprobando, el de plazo más cercano primero (`proofDueOn`): lo
  entregado y lo que le queda por comprobar (`left`: lo entregado menos lo que gastó con su dinero o el del anticipo y no se
  rechazó, con o sin comprobante; nunca menos de cero). Con uno o más, «Agregar gasto» pregunta «¿Es del anticipo o para
  reembolso?» con el primero marcado; sin ninguno, no pregunta.
- `pending`: sus **gastos por enviar** («Por enviar»), todos (hasta `limits.maxPending`, sin paginar), del día de gasto más
  nuevo al más viejo (`spentOn`, luego cuándo se guardó, luego `id`). `total` suma todos; `missingReceipts` cuenta los que
  esperan comprobante. Cada uno es un **Draft**:
  - `receipt`: qué lo prueba (`"xml"` con factura, `"pdf"`, `"photo"`), o `null` = «Falta comprobante».
  - `invoice`: con factura, quién la emitió (su nombre, o su RFC si la factura no trae nombre) y su total; si no, `null`.
  - `category` es el nombre aunque la categoría ya se haya archivado; `exceedsPolicy` y `overrunReason` dicen si pasa de su
    política y por qué, con las palabras de la persona.
  - El servidor no los guarda para siempre (C-28): uno sin cambios en 90 días se borra, con aviso a la persona 7 días antes
    (correo y WhatsApp), y los de quien se da de baja se borran 30 días después de la baja. Con `frozen`, nada se borra. Uno
    borrado ya no sale en `GET /`; sus rutas responden 404 `not_found`, y al pedirlo, «ya no está» en `pending_ids`.
- `teamPending`: solicitudes de su equipo que esperan su respuesta como jefe (se responden en el portal web).
- `attention`: hasta 5 cosas que esperan a la persona (`overdue`, `prove`, `fix`, `return`), como en el portal.
- `requests`: sus solicitudes, la más nueva primero, 10 por página (`?page=N`), con `status` y `statusLabel` como en el portal.
- `categories` y `projects`: los que están en uso; los mismos para pedir anticipo. `proofBusinessDays`: los días hábiles
  después del último día del anticipo para comprobarlo, según la regla de la empresa («Tendrá 10 días hábiles…»). `caps`: lo más que su política acepta por gasto de cada categoría, por id;
  siempre un objeto (`{}` sin topes). `noInvoice`: los topes sin factura, o `null`.
- `limits`: `maxLines` gastos por solicitud (20), `maxPending` gastos por enviar por persona (50), y el peso máximo en KB de
  una foto, un PDF y el XML de una factura. La app valida antes de enviar con estos números.

### 1.1 En «Pendientes» del inicio

La sección `expenses` de `GET /home` (`registro-e-inicio.md` §4) trae `detail`, para que «Pendientes» diga lo que espera a la
persona sin leer `GET /`:

```json
{ "key": "expenses", "label": "Mis gastos", "description": "Sus anticipos y lo que ha pedido", "pending": 3, "externalUrl": null,
  "detail": {
    "missingReceipts": 1, "missingTotal": "250.00", "missingFirst": { "category": "Casetas", "amount": "250.00" },
    "advances": [ { "id": "…", "reason": "Visita a la planta de Monterrey", "left": "1650.00" } ],
    "teamWaiting": 1, "teamUrl": "https://…/me/acme/expenses/team"
  } }
```

- `missingReceipts`, `missingTotal`, `missingFirst`: sus gastos por enviar sin comprobante, su total y el primero como los
  ordena `pending` (o `null`). La tarjeta abre «Mis gastos».
- `advances`: sus anticipos entregados por comprobar, como `openAdvances` (§4b) sin el plazo. La tarjeta abre el anticipo.
- `teamWaiting`: lo de su equipo que espera su respuesta; se responde en el portal web: la tarjeta abre `teamUrl` en el
  navegador del teléfono.
- `pending` = `missingReceipts` + anticipos + `teamWaiting` (o `0`). Con su centro apagado (`frozen`), lo suyo no cuenta:
  ceros, `null` y `[]`, y solo queda lo del equipo.

## 2. Una solicitud

`GET /companies/{slug}/expenses/requests/{id}` → 200 con `request`, `lines`, `balance`, `canAddProof`, `canSubmitProof`,
`missingReceipts`, `canDeclareNothing`, `canCancel`, `today`, `categories`, `noInvoice` y `caps`, como el detalle del portal.
`request.status` y `statusLabel` son los del servidor («Entregado» para `released`). Cada partida (`lines[]`) lleva `id`,
`phase` (`estimate` o `actual`), `status` (`pending`, `accepted`, `rejected` con `rejectionReason`), `category`, `amount`,
`accepted`, `exceedsPolicy`, `spentOn`, `description`, `overrunReason`, `receipts` (en orden `xml`, `pdf`, `photo`),
`deductible`, `paidWith` (`own`, `company_card`, `company_wallet`), `sat`, `invoiceTotal` e `invoice`. De otra persona o
inexistente: 404 `{ "code": "not_found" }`.

De un anticipo (§4b):

- `balance`: con su dinero entregado, `{ released, proven, left, outcome, outcomeAmount, shortfallId }`; si no (un reembolso,
  o un anticipo sin entregar), `null`. `proven` cuenta lo que gastó con su dinero o el del anticipo (lo que pagó la empresa
  con su tarjeta o su monedero no, C-27): mientras se comprueba o se revisa, todo lo no rechazado (lo aceptado por lo que
  se le reconoció); ya cerrado, solo lo aceptado. `left` = `released − proven`, nunca menos de cero. `outcome`, ya cerrado:
  `"return"` («Devolver $X», `outcomeAmount` lo que sobró, por devolver o ya devuelto), `"pay"` («Le pagamos $X», el reembolso
  de lo que faltó: `outcomeAmount` y su id en `shortfallId`) o `"exact"` («Comprobado completo», `outcomeAmount` `null`);
  mientras no se cierra, `null`.
- `canAddProof`: entregado, se le pueden agregar gastos. `canSubmitProof`: además tiene al menos un gasto y **todos** con su
  comprobante; `missingReceipts` cuenta los gastos sin comprobante (el botón «Enviar comprobación» dice cuántos faltan).
- `canDeclareNothing`: entregado y sin ningún gasto agregado: «No gasté nada».
- `GET /companies/{slug}/expenses/requests/{id}/lines/{line}/file?kind=xml|pdf|photo` → el archivo del comprobante de una
  partida de cualquier solicitud suya (anticipo o reembolso). Un tipo que la partida no tiene, una partida de otra solicitud o
  una solicitud ajena: 404.

## 3. Gastos por enviar

Un gasto se guarda primero en «Por enviar», con su comprobante o sin él, y se pide después: varios en un reembolso (§3.7) o
uno en el anticipo entregado (§3.8). Los errores van en **422**, por campo, con el texto ya escrito en «usted»:

```json
{ "code": "expense_refused", "fields": { "spent_on": "El día del gasto no puede ser después de hoy." } }
```

Las llaves de `fields` son el nombre entero del campo, puntos incluidos (`pending.{id}.receipt`, `overrun_reasons.{id}`): no
es una ruta anidada. Lo de forma llega todo junto; lo del módulo (factura repetida, categoría archivada…) llega después de la
forma. Un rechazo sin campo propio va en `request` («No fue posible guardar su gasto. Avise a Recursos Humanos.»).

### 3.1 Guardar un gasto

`POST /companies/{slug}/expenses/pending`, `multipart/form-data`:

| Campo | Qué es |
|---|---|
| `id` | **obligatorio**: el uuid que el teléfono le da al gasto al abrir la hoja; el mismo en cada reintento y al subirlo desde «Por subir» |
| `amount` | monto en pesos, mayor a cero: `1500.50` o `1500` |
| `category_id` | id de una categoría de `categories`; puede ir vacío si trae `invoice` (la categoría sale de la factura) |
| `spent_on` | día del gasto, `YYYY-MM-DD`, no después de `today` |
| `description` | opcional, hasta 500 caracteres |
| `overrun_reason` | opcional, hasta 500: por qué pasa de su política (también se puede escribir al pedirlo) |
| `invoice` | opcional: el XML (CFDI) de la factura |
| `receipt` | opcional: una foto (JPG o PNG) o un PDF; con `invoice`, el PDF de la factura |
| `from_queue` | opcional, `1` si esperó en el teléfono sin señal («Por subir»): solo el log lo dice (`expenses.draft_captured`) |

Sin `invoice` ni `receipt` se guarda **sin comprobante** (`receipt: null`). Qué es cada archivo lo dice su contenido, no su
nombre. Un gasto arriba del tope de su categoría, o un ticket arriba del tope sin factura, no se rechaza: queda marcado
(`exceedsPolicy`).

| HTTP | Cuerpo | Cuándo |
|---|---|---|
| 201 | `{ "pending": Draft }` | lo guardó |
| 200 | `{ "pending": Draft }` (el que ya estaba, sin cambios) | ese `id` ya es un gasto por enviar suyo: un reintento |
| 409 | `{ "code": "already_sent", "requestId": "…" }` | ese `id` ya es una partida suya: se envió o se pasó al anticipo. No guarda nada; la app lo toma como «ya llegó» |
| 404 | `{ "code": "not_found" }` | ese `id` es de otra persona o de otra empresa |
| 422 | `expense_refused` o `center_disabled` | lo de abajo |

El `id` se resuelve primero, antes de revisar el comprobante: un reintento nunca responde «Este comprobante ya está en otro
gasto» por su propio comprobante.

Por campo:

| Campo | Texto |
|---|---|
| `id` | «El campo id es obligatorio.» · «El campo id debe ser un UUID válido.» |
| `amount` | «Escriba un monto mayor a cero, en pesos, como 1500.50.» · «El monto de este gasto pasa del total de la factura.» |
| `category_id` | «Elija la categoría de este gasto.» · «No encontramos la categoría en la factura. Elíjala.» · «Esa categoría ya no está disponible. Elija otra.» |
| `spent_on` | «Escriba el día del gasto.» · «El día del gasto no puede ser después de hoy.» · el de formato de fecha |
| `description`, `overrun_reason` | «… no debe tener más de 500 caracteres.» |
| `invoice` | «El archivo no es un CFDI válido.» · «La factura debe ser de ingreso.» · «La factura no está timbrada.» · «La factura debe estar en pesos (MXN).» · «El archivo pasa de 1 MB.» · «La factura no está a nombre de la empresa.» · «Esta factura ya se presentó en otro gasto.» · «Esta factura ya está en sus gastos por enviar.» · «Esta factura ya está en los gastos por enviar de otra persona. Si es un error, pida a contabilidad que la busque por su folio o UUID. Solo esa persona puede quitarla.» |
| `receipt` | «El comprobante debe ser una foto JPG o PNG, o un PDF.» · «El comprobante debe pesar menos de 8 MB si es foto, o de 20 MB si es PDF.» · «Este comprobante ya está en otro gasto.» |
| `request` | «Ya tiene 50 gastos por enviar. Pida el reembolso de algunos o borre los que ya no apliquen.» |

Los tamaños del texto salen de `limits`.

### 3.2 Leer una factura

`POST /companies/{slug}/expenses/invoices/read`, `multipart/form-data` con `invoice` (el XML) → 200

```json
{ "issuer": "HOTEL DE PRUEBA", "issuedOn": "2026-11-20", "total": "10403.20", "categoryId": "2c8f1d4b-3a5e-4f60-9bac-1d2e3f4a5b6c", "forCompany": true }
```

No guarda nada. `issuer` es el nombre del emisor, o su RFC si la factura no trae nombre. `categoryId`: la categoría en uso
que le toca por sus claves del SAT, o `null`. `forCompany` siempre es `true`: una factura a otra empresa, o que alguien de
la empresa ya tiene, se rechaza en `fields.invoice` con los textos de §3.1 («Agregue el XML de la factura.» si no llega).
Lo que dice puede cambiar antes de guardar el gasto, donde se revisa otra vez.

### 3.3 Corregir un gasto

`POST /companies/{slug}/expenses/pending/{id}`, JSON con lo que cambia: `amount?`, `category_id?`, `spent_on?`,
`description?`, `overrun_reason?` → 200 `{ "pending": Draft }`. Lo que no se manda queda igual; `description` u
`overrun_reason` en blanco (`""` o `null`) se quitan. Los textos de §3.1. Su comprobante va por §3.4.

### 3.4 Ponerle su comprobante

`POST /companies/{slug}/expenses/pending/{id}/receipt`, `multipart/form-data` con `invoice?` y `receipt?`, al menos uno
(«Agregue la foto o el PDF del comprobante, o el XML de la factura.») → 200 `{ "pending": Draft }`. Reemplaza el que
tenía. Los textos de §3.1; una factura cuyo total no alcanza el monto del gasto, en `amount`.

### 3.5 Ver su foto o su PDF

`GET /companies/{slug}/expenses/pending/{id}/file?kind=photo|pdf` → el archivo, para guardar (`Content-Disposition:
attachment`). El XML no se entrega a propósito: la app muestra emisor y total del Draft. Un tipo que no tiene, `kind`
vacío o un gasto de otra persona: 404.

### 3.6 Borrarlo

`POST /companies/{slug}/expenses/pending/{id}/delete` → 204. Se va con su comprobante: no se puede deshacer. Su factura o
su ticket quedan libres.

### 3.7 Pedir el reembolso

`POST /companies/{slug}/expenses/requests`, JSON, **prueba reciente**:

```json
{ "pending_ids": ["0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f"], "reason": "Visita a Monterrey", "project_id": null,
  "overrun_reasons": { "0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f": "Era de noche" } }
```

→ 201 `{ "id": "…" }` (la solicitud nueva). De 1 a `limits.maxLines` gastos, cada uno una vez; `reason` de 5 a 1000
caracteres; `overrun_reasons` por id del gasto, hasta 500 cada uno (sobre el que guardó). Las partidas quedan en el orden
`spent_on, created_at, id` y conservan el id de su gasto; los gastos salen de «Por enviar».

Cada gasto se revisa otra vez al pedirlo, y lo que falta de **todos** llega a la vez, **por el id del gasto** (no por su
lugar en la lista, que el servidor ordena):

```json
{ "code": "expense_refused", "fields": {
  "pending.0b6f9c2e-7d1a-4c3b-9e8f-1a2b3c4d5e6f.receipt": "Este gasto aún no tiene comprobante. Agréguelo para pedirlo.",
  "pending.1c7a0d3f-8e2b-4d4c-af90-2b3c4d5e6f70.overrun_reason": "Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó." } }
```

`pending.{id}.receipt` (falta comprobante, o ya está en otro gasto), `pending.{id}.overrun_reason`, `pending.{id}.invoice`
(«La factura no está a nombre de la empresa.», «Esta factura ya se presentó en otro gasto.») y `pending.{id}.category_id`.
Además:

| Campo | Texto |
|---|---|
| `pending_ids` | «Elija al menos un gasto para pedir su reembolso.» · «Una solicitud lleva a lo más 20 gastos.» · «Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.» (uno que no es suyo o ya no está) |
| `pending_ids.{n}` | «Uno de los gastos ya no está en sus gastos por enviar. Recargue la lista.» (no es un id, o va repetido) |
| `reason` | «Cuéntenos para qué fueron estos gastos.» · «El campo motivo debe tener al menos 5 caracteres.» |
| `project_id` | «Ese proyecto ya no está disponible. Elija otro.» |
| `overrun_reasons.{id}` | «Escriba por qué se pasó en a lo más 500 caracteres.» |

Si un reintento recibe «ya no está», la app vuelve a leer `GET /` y encuentra la solicitud nueva.

### 3.8 Pasarlo al anticipo

`POST /companies/{slug}/expenses/pending/{id}/move`, JSON, **prueba reciente**: `request_id` (su anticipo entregado),
`paid_with?` (`own` si no se dice, `company_card`, `company_wallet`), `overrun_reason?` → 201 `{ "line": … }`, la partida
como en §2, con el id del gasto. Un gasto que pasa de la política nunca se rechaza aquí por no decir por qué, con
comprobante o sin él: queda marcado (`exceedsPolicy`) y guarda el `overrun_reason` que venga escrito, o el que ya tenía; el
que falte se pide al enviar la comprobación (P14). Textos:

| Campo | Texto |
|---|---|
| `request_id` | «Elija el anticipo.» · «Este anticipo ya no admite gastos: ya se envió a revisión.» · «Una comprobación lleva a lo más 20 gastos.» |
| `paid_with` | «Elija con qué lo pagó: su dinero, la tarjeta o el monedero de la empresa.» |
| `overrun_reason` | «El campo por qué se pasó no debe tener más de 500 caracteres.» |

Un anticipo o un gasto de otra persona: 404.

## 4. Lo que ya pidió

Todo con **prueba reciente**. De otra persona, o una partida de otra solicitud que la de la dirección: 404.

- `POST /companies/{slug}/expenses/requests/{id}/cancel` → 200 `{ "id": "…" }`. Mientras la tiene un jefe o contabilidad, o
  con un comprobante rechazado, sea cual sea su centro. Un anticipo con dinero entregado queda «Por devolver». Ya no se
  puede: 422 `fields.request` «Esta solicitud ya no se puede cancelar.»
- `POST /companies/{slug}/expenses/requests/{id}/lines/{line}/receipt`, `multipart/form-data` con `invoice?` y `receipt?`
  (al menos uno) → 200 `{ "line": … }`. De su anticipo entregado, o de una partida rechazada en revisión, que regresa a
  contabilidad.
- `POST /companies/{slug}/expenses/requests/{id}/lines/{line}/remove` → 204. Puede cerrar la solicitud (aprobarla para pago
  o liquidar el anticipo).
- Textos en `fields.request`: «Esta solicitud ya no admite cambios.» · «Es el único gasto. Si ya no aplica, cancele la
  solicitud.»

## 4b. Anticipos

El mismo ciclo que el portal: pedir → su jefe y contabilidad (`awaiting_manager`, `awaiting_accounting`) → «Entregado, $X»
(`released`) → agregar gastos → enviar la comprobación (`in_review`) → devolver, le pagamos o exacto (`balance`, §2). Las
partidas del anticipo viven en el anticipo, no en «Por enviar»; un gasto por enviar se pasa con §3.8.

### Pedir anticipo

`POST /companies/{slug}/expenses/advances`, JSON, **prueba reciente**, con los campos del formulario del portal:
`reason` (5 a 1,000), `project_id?`, `starts_on`, `ends_on` (no antes de `starts_on`), `lines[]` (1 a 20) con `category_id`,
`amount` y `overrun_reason?` (si el concepto pasa de su política) → 201 `{ "id": "…" }`. Un `kind` enviado se ignora: siempre
es anticipo. Textos por campo, los del portal (`lines`, `lines.{i}.category_id`, `lines.{i}.overrun_reason`, `ends_on`…);
con un anticipo abierto donde la empresa lo bloquea, en `fields.request`: «Tiene un anticipo abierto: en aprobación, sin
comprobar o por devolver. Resuélvalo antes de pedir otro.»

### Agregar un gasto

`POST /companies/{slug}/expenses/requests/{id}/lines`, `multipart/form-data`, solo la sesión: `id?` (uuid que le da el
teléfono, el mismo en cada reintento, §6b), `amount`, `category_id?` (vacía con factura), `spent_on`, `description?`,
`overrun_reason?`, `paid_with?` (`own` si no se dice, `company_card`, `company_wallet`), `invoice?`, `receipt?` (ninguno:
se guarda con «Falta comprobante») → 201 `{ "line": … }`, la partida como en §2; con un `id` que ya es una partida de este
anticipo, 200 con ella como está. Un gasto que pasa de la política nunca se rechaza aquí por no decir por qué, con
comprobante o sin él: queda marcado (`exceedsPolicy`) y guarda `overrun_reason` solo si viene escrito; el porqué se pide al
enviar la comprobación (P14). Funciona aunque su centro tenga Gastos apagado (C-19). Textos:

| Campo | Texto |
|---|---|
| `request` | «Este anticipo ya no admite gastos: ya se envió a revisión.» · «Una comprobación lleva a lo más 20 gastos.» |
| `paid_with` | «Elija cómo lo pagó.» |

Los demás, los de guardar un gasto (§3.1). El comprobante que falta se pone con §4 (`…/lines/{line}/receipt`).

### Enviar la comprobación

`POST /companies/{slug}/expenses/requests/{id}/proof`, JSON, **prueba reciente**: `overrun_reasons?` `{ "<id de partida>":
"por qué" }` → 200 `{ "id": "…" }` (`in_review`). Lo que falta va por partida y todo a la vez:
`fields["lines.{id}.receipt"]` «Este gasto aún no tiene comprobante. Agréguelo para enviar la comprobación.» y
`fields["lines.{id}.overrun_reason"]` «Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.». Del
anticipo, en `fields.request`: «Agregue al menos un gasto antes de enviar la comprobación.» · «Este anticipo ya no admite
gastos: ya se envió a revisión.»

### «No gasté nada»

`POST /companies/{slug}/expenses/requests/{id}/nothing-spent`, **prueba reciente** → 200 `{ "id": "…" }`: todo se devuelve
(`approved`, «Devolver $X»). Con gastos agregados: 422 `fields.request` «Ya agregó gastos. Quítelos o envíe la comprobación.»

Un anticipo de otra persona, o una partida de otra solicitud: 404.

## 5. Límites

Los de la sesión de la app (`worker-api-session`, `registro-e-inicio.md` §5). Guardar un gasto manda a lo más dos
archivos (XML y PDF de su factura).

## 6. En el backend

`routes/expenses-app.php` (nombres `expenses.app.*`; `RouteSecurityTest` dice cuáles llevan `RequireAppProof`),
`AppExpensesController` (lista, detalle, pedir, cancelar, partidas: comprobante, quitar y archivo, de anticipos y de
reembolsos), `AppDraftsController` (guardar, leer factura, corregir, comprobante, archivo, borrar, pasar al anticipo),
`AppAdvancesController` (pedir anticipo, agregar gasto, enviar la comprobación, «No gasté nada»). `AppAdvanceRequest` usa
las reglas de `PortalExpenseRequest`; `AppProofLineRequest`, las de guardar un gasto; `SubmitProofRequest` es la del portal.
El saldo del anticipo sale de `AdvanceBalance`; la regla de anticipos abiertos, de `OpenAdvances`. Las peticiones (`DraftRequest`, `DraftUpdateRequest`, `DraftReceiptRequest`,
`MoveDraftRequest`, `SendReimbursementRequest`) son las mismas del portal (`PortalDraftsController`); los textos de rechazo,
de `DraftRefusals`. Pruebas: `tests/Feature/Expenses/AppExpensesTest.php`, `AppDraftsTest.php`, `AppReimbursementTest.php`, `AppAdvancesTest.php`.
