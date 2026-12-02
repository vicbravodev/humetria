# Respaldo y restauración de Postgres

Postgres no vive en `compose.production.yaml`: es un servicio *Database* de Dokploy en el mismo VPS, con respaldos programados a
S3 desde su UI. Este documento dice cómo debe estar configurado, cómo se restaura y cómo se ensaya. Los archivos de las empresas
(volumen o R2) tienen su propio respaldo: no los cubre esto.

`<DB_DATABASE>` y `<usuario>` son los valores de `DB_DATABASE` y `DB_USERNAME` en Dokploy.

**Objetivos** (propuestos; Victor los confirma):

| Medida | Objetivo | Por qué |
|---|---|---|
| RPO (datos que se pueden perder) | 24 h con respaldo diario; 1 h si se activa el respaldo horario | Las respuestas de una campaña no se pueden volver a pedir: el enlace es de un solo uso |
| RTO (tiempo sin servicio) | 1 h | Medido en el ensayo; anótalo abajo |
| Retención | 14 diarios | Cubre un error que se nota una semana después |

## 1. Configuración del respaldo (verificar en Dokploy)

1. Dokploy → *Settings* → *S3 Destinations*: un destino **fuera del VPS** (Cloudflare R2, Backblaze o AWS), con una llave que solo
   escriba en ese bucket. Anota el bucket: `________`.
2. Dokploy → el servicio Postgres → *Backups* → *Create*: destino de arriba, base `<DB_DATABASE>`, programación `30 3 * * *` (21:30 en
   Ciudad de México, media hora antes de la promoción nocturna de `despliegue.md`; Dokploy usa UTC), prefijo `postgres/`, retener 14. Verifica qué opciones muestra tu versión de Dokploy
   (frecuencia, retención) y anota lo que quedó: `________`.
3. Pulsa *Test* / *Run now* y confirma que aparece un archivo nuevo en el bucket, con tamaño razonable (no 0 bytes).
4. Activa la caducidad del bucket (*lifecycle*) a 30 días como red de seguridad si Dokploy no borra los viejos.

`APP_KEY` es parte del respaldo: sin ella no se leen CURP, RFC, NSS ni las sesiones. Su custodia: `docs/operations/app-key.md`.

## 2. Restaurar

Antes de empezar decide: ¿restauras **sobre** producción (todo lo posterior al respaldo se pierde) o a una base **aparte** para
copiar solo lo que se borró? Si solo se perdió una tabla o unas filas, restaura aparte y copia: es lo menos destructivo.

1. **Detén lo que escribe.** `artisan down` no sirve aquí: el modo mantenimiento es un archivo dentro de cada contenedor y no
   detiene a los demás. Detén, en este orden, `scheduler`, `horizon` y `web` (verifica cómo lo ofrece tu versión de Dokploy para
   un servicio de un compose; si no, desde la terminal del VPS: `docker stop <contenedor>` con el nombre que da `docker ps`).
   Avísale al cliente antes si hay una campaña abierta.
2. **Toma un respaldo del estado actual** (aunque esté roto: es tu vuelta atrás). Desde el servicio Postgres de Dokploy → *Backups*
   → *Run now*, o desde su terminal:
   `pg_dump -Fc -U <usuario> <DB_DATABASE> > /tmp/antes-de-restaurar.dump`.
3. **Descarga el respaldo** que vas a restaurar desde el bucket a la terminal del servicio Postgres (o súbelo con `docker cp`).
   Revisa el formato con `file <archivo>`: los de Dokploy suelen ser formato *custom* comprimido con gzip (`gunzip` primero).
4. **Restaura:**
   - Aparte (recomendado para recuperar datos puntuales):
     `createdb -U <usuario> humetria_restaurada` y
     `pg_restore -U <usuario> -d humetria_restaurada --no-owner --no-acl <archivo>.dump`.
   - Sobre producción:
     `pg_restore -U <usuario> -d <DB_DATABASE> --clean --if-exists --no-owner --no-acl --single-transaction <archivo>.dump`.
     Si el archivo es texto SQL en vez de *custom*: `psql -U <usuario> -d <DB_DATABASE> -v ON_ERROR_STOP=1 -f <archivo>.sql`.
5. **Revisa** que el esquema corresponda a la imagen que vas a arrancar: si el respaldo es anterior a una migración, `web` la
   correrá al arrancar (`AUTORUN_ENABLED`, `migrate --force`). Si el respaldo es *posterior* a la versión que corre, pon primero
   `production` en una imagen que ya conozca ese esquema: *promote* a mano con su `sha` (`docs/operations/despliegue.md`,
   sección 4). Nunca fijes `HUMETRIA_TAG` en producción.
6. **Arranca** `web`, espera a que esté sano, luego `horizon` y `scheduler`. Comprueba `https://humetria.com.mx/health` (`200`),
   entra al panel con una cuenta de prueba y abre «Salud del sistema» en la consola.
7. **Anota** en la bitácora de operación: qué pasó, qué respaldo se usó, cuántas horas de datos se perdieron.

## 3. Ensayo (antes del primer cliente, y luego cada 3 meses)

Un respaldo que nunca se restauró no es un respaldo. El ensayo se hace sin tocar producción:

1. Crea en Dokploy un servicio Postgres **temporal** (misma versión que producción).
2. Restaura en él el respaldo más reciente (paso 4, «Aparte»). Cronometra.
3. Comprueba conteos contra producción:
   `select count(*) from tenants; select count(*) from employees; select count(*) from audit_entries;`
   (los de producción serán iguales o un poco mayores).
4. Comprueba que una columna cifrada se lee con la `APP_KEY` de producción: en un contenedor temporal de la imagen con
   `DB_HOST` apuntando a la base temporal, `php artisan tinker` y lee el `curp` de un empleado que lo tenga. Si falla, la llave
   custodiada no es la buena: arréglalo **antes** de necesitarla.
5. Borra el servicio temporal.

| Fecha del ensayo | Respaldo usado | Minutos en restaurar | ¿Leyó lo cifrado? | Quién |
|---|---|---|---|---|
| | | | | |
