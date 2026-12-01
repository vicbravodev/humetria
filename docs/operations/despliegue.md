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

## 2. Lo que decides tú

- **Pausar una noche:** variable del repositorio `PROMOTE_PAUSED` = `true` (GitHub → *Settings* → *Secrets and variables* →
  *Actions* → *Variables*). Úsala cuando encuentres en staging un error que no alcanzas a arreglar antes de las 22:00. Al
  arreglarlo, vuelve a `false`.
- **Promover ya (urgencia):** GitHub → *Actions* → *promote* → *Run workflow* con `sha` vacío. Promueve lo que corre en staging,
  aunque `PROMOTE_PAUSED` esté en `true` o la versión esté marcada como `rejected`. Antes, espera a que staging ya muestre el arreglo (su `app-revision`).
- **Regresar a mano a una versión:** el mismo botón con `sha` = el commit completo (40 caracteres) que quieres en producción. Tiene
  que ser uno que ya publicó `deploy.yml`. No pasa por la revisión de staging. Mientras ese commit no sea el de staging, la
  corrida de la noche volverá a promover lo de staging: pon `PROMOTE_PAUSED` en `true` hasta arreglarlo.
- **Nunca** fijes `HUMETRIA_TAG` en el *Environment* de producción: con una etiqueta fija las promociones no entran, la revisión
  falla y cada noche termina en un regreso.

## 3. Migraciones

El regreso cambia las imágenes, **no deshace el esquema**. Por eso:

- **Compatibles hacia atrás, siempre.** Borrar o renombrar una columna o una tabla va en dos noches: primero un cambio que deja de
  usarla, y en una noche posterior la migración que la quita. Así, si la noche se regresa, el código anterior sigue
  funcionando sobre el esquema nuevo.
- **Una noche junta el día.** Si se regresa, se regresan todos los merges del día, no solo el que falló.
- **Respaldo antes de la promoción:** programa el respaldo diario de Postgres de producción en Dokploy (servicio Postgres →
  *Backups*) a las **21:30** de CDMX. Así cada promoción tiene un respaldo de media hora antes. Cómo restaurarlo:
  `respaldo-y-restauracion.md`.
- **Si una migración es riesgosa** (reescribe datos, o falla a la mitad y deja datos mal): pausa la noche
  (`PROMOTE_PAUSED`), avisa al cliente del corte y promuévela a mano en la ventana más tranquila, después de un respaldo con
  *Run now*.

## 4. Si sale mal

- **El regreso automático funcionó** (job en rojo, producción en el commit anterior): revisa en staging qué falló, arréglalo y
  fusiona el arreglo. Las noches siguientes no reintentan el commit rechazado; el siguiente merge sí se promueve.
- **Falla la aplicación pero el esquema está bien**, y el regreso automático no bastó: *promote* a mano con el `sha` del commit
  bueno.
- **Una migración falló a la mitad o dejó datos mal:** detén `scheduler`, `horizon` y `web`; restaura el respaldo de las 21:30
  (o el de *Run now*) sobre producción; pon `production` en el commit anterior con *promote* a mano y arranca
  (`respaldo-y-restauracion.md`, sección 2).
- Comprueba siempre: `https://humetria.com.mx/health` en `200`, la landing (`synthetic.yml`) y entra al panel.

## 5. Primer cambio (una sola vez, al fusionar el PR de staging)

Hasta que staging exista, `deploy.yml` solo publica imágenes y **producción deja de recibir merges**. Por eso, en este orden:

1. Haz los pasos 1 a 6 de `staging.md` (sección 2) **antes** de fusionar el PR: base, Mailpit, servicio, DNS y secretos.
2. **Antes de fusionar**, crea la etiqueta `production` sobre lo que producción corre hoy. Después del merge, el compose de
   producción ya pide `production`; si aún no existiera, cualquier *Deploy* en Dokploy dejaría a producción sin imagen. Desde
   tu máquina, con un token de GitHub con permiso `write:packages`:

   ```bash
   gh auth token | docker login ghcr.io -u vicbravodev --password-stdin
   ```

   ```bash
   docker buildx imagetools create -t ghcr.io/vicbravodev/humetria:production ghcr.io/vicbravodev/humetria:latest
   ```

   ```bash
   docker buildx imagetools create -t ghcr.io/vicbravodev/humetria-ssr:production ghcr.io/vicbravodev/humetria-ssr:latest
   ```

3. Fusiona el PR. `deploy.yml` despliega a staging. Producción sigue con lo de antes.
4. Borra `HUMETRIA_TAG` del *Environment* de producción si lo tenías fijado, y corre *promote* a mano. Desde ahí producción usa
   `production`. La etiqueta `latest` deja de publicarse.
