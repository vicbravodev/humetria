# API de la persona trabajadora — rebanada 4: el acta, Mis firmas y Mis avisos

Sigue las reglas comunes de `registro-e-inicio.md` §1 (base, versión, errores, firmas, privacidad) y las de `marcar.md`. Reusa
lo que la web ya hace: el acta imprimible del portal (`signatures.portal.print`, `Signatures\Support\ActaPrint`), su folio y su
código de verificación; y «Mis avisos» del portal (`NoticePreferencesController`): los mismos temas, las mismas reglas de quién
puede apagar qué. Diseño: lienzo de la app, tableros «Firmar el acuerdo» (Acta) y «Mis avisos, Mis firmas y el acta».

## 1. El folio al firmar

- El acuerdo (`marcar.md` §3): `POST /companies/{slug}/agreement` → 201 `{ "accepted": true, "acta": { "id", "folio" } }`.
  `acta` es `null` cuando no quedó acta nueva porque ya lo había aceptado (otra pantalla firmó antes).
- Un documento (`jornada.md` §5.3): `POST /companies/{slug}/sign` → 201 `{ "acta", "folio" }`; ya firmado, `GET
  /companies/{slug}/sign` trae `signed: { "acta", "signedAt", "folio" }`.

El folio es el del acta impresa (`ACT-{año}-{8 caracteres}`), el mismo que ve RH.

## 2. Mis firmas

`GET /companies/{slug}/signatures?page=1` (con sesión; solo títulos, nunca el texto) → 200

```json
{
  "actas": [
    { "id": "…", "kind": "attendance.agreement", "kindLabel": "Acuerdo de registro de jornada",
      "title": "Acuerdo de registro de jornada", "folio": "ACT-2026-7F3K92QD", "signedAt": "2026-12-07T15:01:00Z",
      "method": "app_key", "traced": true, "verificationCode": "…" }
  ],
  "nextPage": 2
}
```

- Las actas de la persona de la sesión, de cualquier módulo y por cualquier medio (`method`: `app_key`, `worker_key`, `badge`),
  de la más reciente a la más vieja, de 20 en 20; `nextPage` es `null` en la última página. Nunca el texto ni el trazo.
- `kindLabel` es el nombre del tipo (`DocumentKinds`); `title`, el del documento que firmó.

`GET /companies/{slug}/signatures/{id}/print` (con prueba reciente) → 200 `text/html`: la misma hoja que imprime el portal
(membrete, texto congelado, trazo, quién, cuándo, cómo, huella, folio y el QR de su página pública). La app la convierte en PDF
en el teléfono para guardarla o compartirla. Cada impresión va a la bitácora (`signatures.printed`). Un acta ajena o que no
existe: 404.

## 3. Mis avisos

`GET /companies/{slug}/notices` → 200

```json
{
  "mobileEnding": "4321",
  "topics": [ { "topic": "attendance", "label": "Asistencia", "muted": false, "canMute": true } ]
}
```

- Los temas que su empresa manda por WhatsApp, como en el portal. Sin celular: `mobileEnding` y `topics` vacíos (`null` y
  `[]`): sus avisos le llegan por correo.
- `canMute: false` son los que le llegan siempre.

`PUT /companies/{slug}/notices` `{ "muted": ["leave"] }` (con prueba reciente) → 200 con la misma forma que el `GET`. Guarda los
temas que apagó de los que se le ofrecen; uno que no puede apagar se ignora; los de un tema que su empresa hoy manda solo por
correo se conservan. Un tema que no existe o repetido: 422 `invalid_request`.

## 4. Marcas y correcciones firmadas

Lo de asistencia que firmó, para «Mis firmas» (pestañas Documentos y Marcas). Con sesión, de 30 en 30, del más reciente al más
viejo; `nextPage` como en §2. Una página que no es número, menor que 1 o mayor que 1000: 422 `invalid_request`.

`GET /companies/{slug}/marks/signed?page=1` → 200

```json
{ "marks": [ { "id": "…", "type": "break_end", "day": "2026-12-05", "time": "15:02", "at": "2026-12-05T21:02:00Z",
               "method": "offline_qr", "review": "verified" } ],
  "nextPage": null }
```

- Las marcas que firmó con una llave (la del teléfono o una llave de acceso) o sin conexión. Nunca las del gafete en la tableta
  ni las que corrigió RH.
- `day` y `time`: el reloj del lugar donde se tomó, como Mi semana. `method`: el de la marca (`qr_and_geofence`, `qr`,
  `geofence`, `remote`, `field`, `field_unlocated`, `offline_qr`, `offline_declared`, `trusted_browser`). `review`: lo que RH
  decidió de una marca sin conexión (`verified`, `incorrect`) o `null`. Nunca dónde se tomó.

`GET /companies/{slug}/corrections?page=1` → 200

```json
{ "corrections": [ { "id": "…", "type": "end", "day": "2026-11-30", "status": "pending", "requestedAt": "2026-12-07T20:00:00Z" } ],
  "nextPage": null }
```

- Cada cambio que pidió (`jornada.md` §2), por la hora en que lo pidió. `day`: el día de la jornada; `status`: `pending`,
  `approved` o `rejected`. La nota de RH sigue en Mi semana.

## 5. Límites

Mis firmas (§2) y Mis avisos (§3): los de la sesión de la app (`worker-api-session`, `registro-e-inicio.md`). Marcas y
correcciones (§4): los de asistencia (`marcar.md` §4).
