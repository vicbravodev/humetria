# Despliegue con clientes dentro

Cada merge a `main` con el CI en verde llega a **staging** en minutos (`.github/workflows/deploy.yml`, ver `staging.md`).
**Producción** recibe cada noche a las **22:00 de Ciudad de México** (04:00 UTC) exactamente las imágenes que corren en
staging (`.github/workflows/promote.yml`): no se reconstruye nada, solo se le pone la etiqueta `production` a la imagen
`sha-<commit>` de staging y Dokploy la descarga (`HUMETRIA_TAG`, `production` por omisión en `compose.production.yaml`).

Al arrancar, `web` corre `migrate --force` (`AUTORUN_ENABLED` en `compose.production.yaml`) y `horizon` y `scheduler` esperan a
que `web` esté sano. Hay una sola réplica de `web`: durante el reemplazo nadie responde (del orden de 1–2 minutos; mídelo en el
primer despliegue y anótalo: `________`). A las 22:00 checan los turnos nocturnos: las marcas del teléfono se guardan sin
conexión y se entregan después, pero el kiosco con QR se queda sin servicio ese rato.

## 1. Qué hace promote.yml cada noche

1. Espera a que termine cualquier deploy a staging en curso (hasta 30 minutos).
2. Lee qué commit corre en staging y cuál en producción (`<meta name="app-revision">` de cada landing). Si son el mismo, o si
   ese commit ya se regresó una noche anterior (etiqueta `rejected`), termina sin hacer nada. Solo promueve commits que ya
   están en `main`: un deploy a mano de otra rama a staging nunca llega a producción.
3. Revisa staging desde fuera. Si staging está mal, no promueve y termina en rojo.
4. Mueve `production` al commit de staging (las dos imágenes, `humetria` y `humetria-ssr`) y llama al webhook de Dokploy
   de producción.
5. Revisa producción desde fuera, hasta 10 minutos.
6. **Si la promoción o la revisión fallan**, mueve `production` al commit que corría antes, marca el rechazado con `rejected`,
   vuelve a desplegar y revisa otra vez. El job termina en rojo aunque el regreso salga bien: GitHub manda el correo y
   alguien tiene que ver qué pasó. Si producción ni siquiera cambió de versión, el log lo dice: casi siempre es un
   `HUMETRIA_TAG` fijo en Dokploy.

Si no pudo leer qué corre en producción, no promueve: sin eso no habría a dónde regresar.

Cada versión se revisa desde fuera con los archivos de su propio commit (el script y la lista de lo que la landing debe
traer): staging y producción con los de la versión promovida, el regreso con los de la anterior, y `synthetic.yml` con
los del commit que producción sirve en ese momento.

## 2. Lo que decides tú

- **Pausar una noche:** variable del repositorio `PROMOTE_PAUSED` = `true` (GitHub → *Settings* → *Secrets and variables* →
  *Actions* → *Variables*). Úsala cuando encuentres en staging un error que no alcanzas a arreglar antes de las 22:00. Al
  arreglarlo, vuelve a `false`.
- **Promover ya (urgencia):** GitHub → *Actions* → *promote* → *Run workflow* con `sha` vacío. Promueve lo que corre en staging,
  aunque `PROMOTE_PAUSED` esté en `true` o la versión esté marcada como `rejected`. Antes, espera a que staging ya muestre el arreglo (su `app-revision`).
- **Regresar a mano a una versión:** el mismo botón con `sha` = el commit completo (40 caracteres) que quieres en producción. Tiene
  que ser uno que ya publicó `deploy.yml`. No pasa por la revisión de staging. Mientras ese commit no sea el de staging, la
  corrida de la noche volverá a promover lo de staging: pon `PROMOTE_PAUSED` en `true` hasta arreglarlo.
- **Nunca** quites el *Watch Paths* `.deploy/production` del servicio de producción en Dokploy: sin él, cada merge a `main`
  vuelve a reiniciar producción (con la misma versión, pero con su corte).
- **Nunca** fijes `HUMETRIA_TAG` en el *Environment* de producción: con una etiqueta fija las promociones no entran, la revisión
  falla y cada noche termina en un regreso.

- **Obligar a actualizar la app de la persona:** `WORKER_APP_MIN_VERSION` (por omisión `1.0.0`) en el *Environment*. Por debajo
  de esa versión toda la API (`/api/worker/v1`) responde 426 `upgrade_required`. Súbela solo cuando la versión nueva ya esté
  en las dos tiendas: quien no pueda actualizar se queda sin entrar en la app.
- **Enlaces que abren la app:** `WORKER_APP_IOS_APP_IDS=2U3D87N9YL.mx.humetria.app` y `WORKER_APP_ANDROID_CERT_SHA256` con las
  dos huellas SHA-256 de Play Console → Integridad de la app → Firma de apps (la de Google y la de subida de EAS), separadas por
  coma. Vacías, `/.well-known/*` responde 404 y los enlaces abren la web.
- **Revisores de las tiendas:** `WORKER_APP_REVIEW_CODE`, `WORKER_APP_REVIEW_COMPANY` y `WORKER_APP_REVIEW_EMPLOYEE` encienden
  el código de revisión (`docs/api/registro-e-inicio.md` §2.3). Se ponen antes de mandar una versión a revisión y se cambia el
  código cuando termina.

## 3. Migraciones

El regreso cambia las imágenes, **no deshace el esquema**. Por eso:

- **Compatibles hacia atrás, siempre.** Borrar o renombrar una columna o una tabla va en dos noches: primero un cambio que deja de
  usarla, y en una noche posterior la migración que la quita. Así, si la noche se regresa, el código anterior sigue
  funcionando sobre el esquema nuevo.
- **Una noche junta el día.** Si se regresa, se regresan todos los merges del día, no solo el que falló.
- **Respaldo antes de la promoción:** el respaldo diario de Postgres de producción corre a las **21:30** de CDMX
  (`30 3 * * *` en Dokploy, que usa UTC) en lugar de las 03:00: así cada promoción tiene uno de media hora antes. Cómo
  configurarlo y restaurarlo: `respaldo-y-restauracion.md`.
- **Si una migración es riesgosa** (reescribe datos, o falla a la mitad y deja datos mal): pausa la noche
  (`PROMOTE_PAUSED`), avisa al cliente del corte y promuévela a mano en la ventana más tranquila, después de un respaldo con
  *Run now*.

## 4. Si sale mal

- **El regreso automático funcionó** (job en rojo, producción en el commit anterior): revisa en staging qué falló, arréglalo y
  fusiona el arreglo. Las noches siguientes no reintentan el commit rechazado; el siguiente merge sí se promueve.
- **Falla la aplicación pero el esquema está bien**, y el regreso automático no bastó: *promote* a mano con el `sha` del commit
  bueno.
- **Una migración falló a la mitad o dejó datos mal:** detén `scheduler`, `horizon` y `web`; restaura el respaldo de las 21:30
  (o el de *Run now*) sobre producción; pon `production` en el commit anterior con *promote* a mano (con `sha`; funciona
  aunque producción no responda, pero sin regreso automático) y arranca (`respaldo-y-restauracion.md`, sección 2).
- **Si GitHub Actions no sirve** (caído, sin permisos): mueve la etiqueta a mano desde tu máquina con los comandos de la
  sección 5, paso 2, usando el commit bueno, y pulsa *Deploy* en el servicio de producción de Dokploy.
- Comprueba siempre: `https://humetria.com.mx/health` en `200`, la landing (`synthetic.yml`) y entra al panel.

## 4.1 Alertas que se esperan a las 22:00

El reinicio de la promoción tumba el sitio un par de minutos. La revisión de `synthetic.yml` de las 22:00 o 22:15 y el monitor
externo de `salud.md` pueden avisar en ese rato: si a las 22:30 ya no avisan, era la promoción. Para no recibir esa alarma,
configura el monitor para avisar solo tras 5 minutos de falla.

## 4.2 Quién recibe el correo

Los fallos de una corrida programada los manda GitHub a quien editó por última vez la línea `cron` de `promote.yml`, si tiene
encendidas las notificaciones de Actions (GitHub → *Settings* → *Notifications* → *Actions*). Compruébalo con el primer fallo.

## 5. Primer cambio (una sola vez, al fusionar el PR de staging)

Hasta que staging exista, `deploy.yml` solo publica imágenes y **producción deja de recibir merges**. Por eso, en este orden:

1. Haz los pasos 1 a 7 de `staging.md` (sección 2) **antes** de fusionar el PR: DNS, base, Mailpit, llaves, servicio y secretos.
2. **Antes de fusionar**, crea la etiqueta `production` sobre **el commit que producción corre hoy** (su `app-revision`; no
   `latest`, que puede ser más nuevo si tenías `HUMETRIA_TAG` fijo). Después del merge, el compose de producción ya pide
   `production`; si aún no existiera, cualquier *Deploy* en Dokploy dejaría a producción sin imagen. Desde tu máquina:
   - permiso para escribir paquetes y entrar a GHCR:

     ```bash
     gh auth refresh -s write:packages
     ```

     ```bash
     gh auth token | docker login ghcr.io -u vicbravodev --password-stdin
     ```

   - las dos etiquetas, con `<commit>` = el `app-revision` de `https://humetria.com.mx/`:

     ```bash
     docker buildx imagetools create -t ghcr.io/vicbravodev/humetria:production ghcr.io/vicbravodev/humetria:sha-<commit>
     ```

     ```bash
     docker buildx imagetools create -t ghcr.io/vicbravodev/humetria-ssr:production ghcr.io/vicbravodev/humetria-ssr:sha-<commit>
     ```

3. **Justo antes de fusionar**, en el servicio de producción de Dokploy (*General* → *Provider*): *Watch Paths* =
   `.deploy/production` → *Save*. Hoy cada merge despliega producción dos veces (la app de GitHub de Dokploy y el webhook de
   `deploy.yml`); con esa ruta, que ningún commit toca, solo despliega la llamada de `promote.yml`. Ponla justo antes y no
   antes: el `deploy.yml` viejo no manda esa ruta, así que un merge de otro PR en medio ya no llegaría a producción.
4. Fusiona el PR. `deploy.yml` despliega a staging. Producción sigue con lo de antes.
5. Borra `HUMETRIA_TAG` del *Environment* de producción si lo tenías fijado, y corre *promote* a mano. Desde ahí producción usa
   `production`. La etiqueta `latest` deja de publicarse.
