# API de la persona trabajadora — rebanada 2: marcar

**Aprobada por el dueño el 2026-12-07.** §1 y §2 están construidas (`routes/attendance-app.php`, `AppMarkController`); §3, el acuerdo, sigue. Sigue las reglas comunes de `registro-e-inicio.md` §1
(base, versión, errores, firmas, privacidad). Reusa la lógica de Marcar de la web (`MarkController`, `MarkPolicyCheck`,
`RecordMark`): el mismo QR, las mismas zonas, la misma secuencia y la misma evidencia. Nada de esto cambia reglas de jornada.

## 1. Lo que la pantalla necesita

`GET /companies/{slug}/punch` (con sesión) → 200

```json
{
  "now": "2026-12-07T15:02:00Z",
  "center": "Planta Apodaca", "timezone": "America/Monterrey",
  "mode": "onsite",
  "marks": [ { "type": "start", "time": "08:02", "date": "2026-12-07", "clock": null } ],
  "next": ["break_start", "end"],
  "qrTypes": ["start", "end"],
  "agreement": null
}
```

- `mode`: `onsite` o `remote` (remoto: ni QR ni zona; la app no pide la cámara).
- `qrTypes`: las marcas que piden leer el QR de la pantalla del centro (criterio 4.1). La app abre la cámara antes de firmar
  solo para esas.
- `agreement`: `null` si ya aceptó el acuerdo vigente; si no, `{ "version": 4, "body": "…" }` para leerlo y firmarlo antes de
  la primera marca (§3).
- `marks`: las de su día, como Marcar de la web (`PunchDay`): la hora y la fecha del lugar donde se tomó cada una, y `clock`
  con la zona cuando no es la de su centro («14:00 · hora de Tijuana»); `null` en la suya.
- `next` manda, como en el inicio: la app no calcula la secuencia.

## 2. Marcar

1. `POST /companies/{slug}/punch/challenge` → 200 `{ "challenge", "challengeExpiresAt" }`. 60 s, un solo uso, ligado al
   teléfono de la sesión.
2. La app lee el QR si el tipo lo pide, toma la ubicación si tiene permiso, pide la huella o el rostro y firma
   `mark:` + los 32 bytes del reto. **Cada marca se firma** (criterio 5.1: la llave firma tras el desbloqueo); la sesión sola
   no marca.
3. `POST /companies/{slug}/punch`

```json
{ "type": "start", "challenge": "…", "signature": "…",
  "qr": "código leído o null",
  "position": { "latitude": 25.7, "longitude": -100.2, "accuracy": 18 } }
```

- `qr`: el QR de la pantalla es la dirección `…/me/{slug}/punch?q=…`; la app manda solo `q`. Si el `slug` del QR no es el
  de su sesión, la app dice «Este código es de otra empresa» sin mandarlo.
- `position`: la app la manda siempre que la tenga (el servidor la descarta cuando el modo no la usa, como en la web). Sin
  permiso: `null`. La app no la guarda ni la registra.
- La hora la pone el servidor; la app nunca manda hora.

201:

```json
{ "marks": [ … ], "next": ["break_start", "end"],
  "flag": null, "evidence": "strong" }
```

- `flag`: `null`, `away_center` (en otro centro), `visit` (centro habilitado), `field`, `center_without_zones`,
  `no_location` u `outside_zone`, como en la web. `evidence`: `strong`, `medium` o `basic` (criterio 5.3), para decirlo en
  palabras.

422 `{ "code": "mark_rejected", "reason": "…", "next": [ … ] }` con `reason` de la web: `agreement_not_accepted` (trae
`agreement`), `qr_required`, `qr_invalid`, `qr_expired`, `qr_other_center` (trae `center`), `center_not_ready`,
`no_location`, `outside_zone`, `accuracy_too_low` y los de secuencia (`day_already_open`, `day_not_open`,
`already_on_break`, `not_on_break`). La app pone el texto por `reason`. Firma o reto malos:
`signature_invalid` / `challenge_expired` (§1).

## 3. El acuerdo

- `POST /companies/{slug}/agreement/challenge` `{ "version": 4 }` → 200 reto, o 409 `{ "code": "agreement_outdated",
  "agreement": { … } }` si leyó otra versión.
- `POST /companies/{slug}/agreement` `{ "version", "challenge", "signature" }` (firma `agreement:` + 32 bytes) → 201
  `{ "accepted": true }`. Deja su acta como en la web (spec «Firma por documento» §7), firmada con la llave del teléfono y sin
  trazo.
- Al publicarse esta rebanada sale la **versión nueva del texto del acuerdo** del criterio 5.1 («Texto del acuerdo para la
  llave del teléfono»): quien aceptó la anterior vuelve a aceptar en su siguiente marca.

## 4. Límites

| Rutas | Por dirección | Además |
|---|---|---|
| pantalla, retos, marcar y acuerdo | 600/min | 30/min por sesión |

## 5. Fuera de esta rebanada

Marcas sin conexión (boletos y entrega, firmadas con la misma llave), Mi semana, correcciones y avisos.
