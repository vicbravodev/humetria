# Manual de operación: archivos en Cloudflare R2

Los archivos de las empresas (INE, CURP y comprobantes de Ingreso, CVs de Reclutamiento, evidencias de NOM-035, NOM-037
y Ley Silla, comprobantes de Gastos, logos e imágenes de la página de empleos) viven en **Cloudflare R2**, no en el
volumen del servidor. Este manual dice cómo se arma, cómo se pasa lo que ya había en el volumen y cómo se respalda.

## 1. Cómo está armado

Dos buckets, los dos en la misma cuenta de Cloudflare:

| Bucket (`R2_BUCKET`, `R2_PUBLIC_BUCKET`) | Disco | Qué guarda | Quién lo lee |
| --- | --- | --- | --- |
| `humetria-files` (privado) | `r2` | Todo lo privado: Ingreso, Reclutamiento, Gastos, evidencias de NOM-035, NOM-037 y Ley Silla | Solo la app |
| `humetria-public` (público) | `r2_public` y `r2_careers` | Logos e íconos de la app de cada empresa (en la raíz) e imágenes de la página de empleos (bajo `careers/`) | Cualquiera, desde `R2_PUBLIC_URL` |

- **Los privados nunca tienen dirección pública.** La app los sirve en *streaming* por el mismo controlador de siempre,
  después de revisar quién puede verlos: R2 no se expone, no hay URLs firmadas que se puedan reenviar y la CSP no abre
  ningún origen para ellos. El bucket privado no lleva dominio ni `r2.dev`.
- **Los públicos salen de su propio dominio** (`R2_PUBLIC_URL`, p. ej. `https://files.<dominio>`), porque los correos
  cargan el logo y la página de empleos se lee sin sesión. La CSP (`App\Http\Middleware\SecurityHeaders`) deja pintar
  imágenes de ese origen y de nada más. Sus nombres llevan un UUID v4: no se adivinan.
- **Las películas de la landing** también viven en `humetria-public`, bajo `films/<n>/` (una carpeta por render), y no en el
  repositorio. La app las pide a `FILMS_URL` (por omisión `https://files.humetria.com.mx/films/2`, en `config/app.php`); la
  CSP abre ese origen solo para imágenes (`img-src`, el póster) y medios (`media-src`). Se suben con
  `Cache-Control: public, max-age=31536000, immutable`: un render nuevo va a otra carpeta, nunca se purga. Cómo se suben:
  `video/README.md`.
- R2 no tiene permisos por archivo: lo público o privado lo decide el bucket. Por eso son dos.
- Cada módulo elige su disco con una variable. En producción:

  | Variable | Valor |
  | --- | --- |
  | `FILESYSTEM_DISK` | `r2` |
  | `TELEWORK_FILES_DISK`, `SEATING_FILES_DISK`, `INTERVENTION_FILES_DISK`, `DISCLOSURE_FILES_DISK`, `EXPENSE_FILES_DISK`, `RECRUITMENT_FILES_DISK`, `ONBOARDING_FILES_DISK`, `CONVERSATION_FILES_DISK`, `ATTENDANCE_REPORT_FILES_DISK` | `r2` |
  | `TENANT_LOGOS_DISK` | `r2_public` |
  | `CAREERS_IMAGES_DISK` | `r2_careers` |

  En local y en los tests siguen los discos locales (`local`, `public`, `careers`) y `Storage::fake()`: nada pega a R2.

## 2. Crear los buckets y el token (una vez, en Cloudflare)

1. **R2 → Create bucket** → `humetria-files`. Ubicación: *Automatic* (o *North America* si se quiere fijar). Sin dominio
   y sin «Public Development URL».
2. **R2 → Create bucket** → `humetria-public`. En **Settings → Custom Domains → Connect Domain** conéctale
   `files.<dominio>` (el dominio debe estar en Cloudflare; el DNS y el TLS se crean solos). No actives `r2.dev`: tiene
   límite de peticiones y no es para producción.
3. **R2 → Manage API tokens → Create API token**: permiso **Object Read & Write**, solo a esos dos buckets, sin
   vencimiento (o con uno que se anote para rotarlo). Copia el *Access Key ID*, el *Secret Access Key* y el endpoint
   (`https://<account-id>.r2.cloudflarestorage.com`); el secreto se ve una sola vez.

No hace falta CORS: las imágenes se cargan con `<img>`, no con `fetch`.

## 3. Variables en Dokploy

En la pestaña **Environment** del servicio (plantilla: `.env.production.example`):

```
R2_ACCESS_KEY_ID=<access key id>
R2_SECRET_ACCESS_KEY=<secret access key>
R2_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
R2_BUCKET=humetria-files
R2_PUBLIC_BUCKET=humetria-public
R2_PUBLIC_URL=https://files.<dominio>
```

y los discos de la tabla del §1. Las mismas variables sirven a `web`, `horizon` y `scheduler` (comparten el `.env`).

## 4. Pasar lo que ya hay en el volumen `humetria-storage`

El volumen se monta en `storage/app`: `private/` tiene los archivos privados (y `geoip/`, que no se copia), `public/` los
logos, los íconos y, bajo `careers/`, las imágenes de empleos. Las rutas son las mismas en R2, así que la copia es uno a uno.

En el servidor, con [rclone](https://rclone.org) en un contenedor (no instala nada en el host):

1. Nombre real del volumen (Dokploy le antepone el del proyecto):

   ```bash
   docker volume ls | grep humetria-storage
   ```

2. Configuración de rclone (una vez) en `~/.config/rclone/rclone.conf`:

   ```ini
   [r2]
   type = s3
   provider = Cloudflare
   access_key_id = <access key id>
   secret_access_key = <secret access key>
   endpoint = https://<account-id>.r2.cloudflarestorage.com
   no_check_bucket = true
   ```

3. Primera copia, con la app todavía en el volumen (no borra nada en ningún lado):

   ```bash
   VOL=<nombre del volumen>
   docker run --rm -v "$VOL":/data:ro -v ~/.config/rclone:/config/rclone rclone/rclone \
     copy /data/private r2:humetria-files --exclude "geoip/**" --progress
   docker run --rm -v "$VOL":/data:ro -v ~/.config/rclone:/config/rclone rclone/rclone \
     copy /data/public r2:humetria-public --progress
   ```

4. Pon las variables del §3 y redespliega.
5. Segunda copia, igual que la 3: sube lo que alguien haya subido entre la primera copia y el despliegue.

## 5. Verificar

1. Que todo llegó (debe terminar con `0 differences found`):

   ```bash
   docker run --rm -v "$VOL":/data:ro -v ~/.config/rclone:/config/rclone rclone/rclone \
     check /data/private r2:humetria-files --exclude "geoip/**" --one-way
   docker run --rm -v "$VOL":/data:ro -v ~/.config/rclone:/config/rclone rclone/rclone \
     check /data/public r2:humetria-public --one-way
   ```

2. Que la app escribe, lee y borra en los dos buckets (consola del contenedor `web` en Dokploy, `php artisan tinker`):

   ```php
   Storage::disk('r2')->put('healthcheck.txt', 'ok'); Storage::disk('r2')->get('healthcheck.txt'); Storage::disk('r2')->delete('healthcheck.txt');
   Storage::disk('r2_public')->put('healthcheck.txt', 'ok'); Storage::disk('r2_public')->url('healthcheck.txt');
   ```

   Abre la URL que imprime la última línea: debe decir `ok`. Luego `Storage::disk('r2_public')->delete('healthcheck.txt')`.
   Si `put` regresa `false`, el error está en los logs (`report` está encendido en los discos de R2): casi siempre es el
   token o el endpoint.
3. En la app: sube un logo (se ve en el panel y en un correo de prueba), un comprobante de Gastos y descárgalo, y abre la
   página de empleos de una empresa con imágenes.
4. Al día siguiente, la medición del almacenamiento por empresa (`usage.storage_measured` en los logs) debe dar lo mismo
   que antes de la migración.

## 6. Respaldo

R2 guarda cada objeto con redundancia, pero eso no protege de un borrado (de la app, de una persona o de un token
filtrado). R2 **no tiene versionado de objetos** (`PutBucketVersioning` no está implementado en su API S3, noviembre de
2026). Tampoco sirven aquí sus *bucket locks*: impiden borrar y sobrescribir durante el plazo, y la app sí borra (un logo
reemplazado, un expediente o un candidato que se pidió eliminar). El respaldo es una copia aparte:

- **Copia nocturna** de `humetria-files` a un bucket aparte, `humetria-files-backup`, con su propio token (lectura en el
  origen, escritura solo en el respaldo). Un cron del host a las 03:00:

  ```bash
  docker run --rm -v ~/.config/rclone:/config/rclone rclone/rclone copy r2:humetria-files r2-backup:humetria-files-backup
  ```

  `r2-backup` es otra sección de `rclone.conf` como la del §4, con el token del respaldo. `copy` (no `sync`): lo que la
  app borre sigue en el respaldo.
- **Regla de ciclo de vida** en `humetria-files-backup` (Settings → Object lifecycle rules): borrar objetos a los 30 días.
  Lo que sigue vivo en el origen se vuelve a copiar la noche siguiente; lo borrado desaparece del respaldo en 30 días.
  Así se puede recuperar un borrado del último mes sin guardar para siempre datos que la empresa pidió borrar (Ingreso,
  candidatos).
- `humetria-public` se puede regenerar (las empresas vuelven a subir su logo); entra al mismo esquema si se quiere.
- La base de datos se respalda aparte, desde Dokploy (ver `compose.production.yaml`).

## 7. Qué queda en el volumen

El volumen `humetria-storage` se queda montado:

- `private/geoip/`: la base de GeoIP. Se regenera sola (`geoip:update`, cada mes) y no necesita respaldo.
- La copia de lo que había antes de R2. Se puede borrar cuando el §5 pase y haya corrido una semana sin problemas; hasta
  entonces es la vuelta atrás: regresar los discos a `local`, `public` y `careers` en Dokploy, redesplegar y bajar con
  `rclone copy` (de R2 al volumen) lo que se subió mientras tanto.
