# Manual de operación: staging

Staging es una copia de Humetria con datos de prueba en `https://staging.humetria.com.mx/`. Cada merge a `main` con el CI en
verde llega aquí en minutos (`.github/workflows/deploy.yml`), y cada noche a las 22:00 de CDMX lo que corre aquí pasa a
producción (`.github/workflows/promote.yml`). El flujo completo y cómo regresar una versión están en `despliegue.md`. El
diseño, en `docs/superpowers/specs/2026-12-01-staging-design.md`.

Staging se comporta como producción (HTTPS, HSTS, contraseñas fuertes, sin comandos destructivos, las mismas colas de
Horizon), salvo dos cosas: nunca se indexa (`noindex`) y cada página lleva la marca «Staging» arriba al centro.

## 1. Reglas

- **Nunca datos de producción en staging**, ni para depurar: el anonimato de las respuestas es un invariante. Los datos salen
  de la empresa demo (`/admin/demo` → *Reiniciar demo*, ver `demo.md`). Nunca restaures en `humetria-staging-db` un respaldo
  de producción.
- **Nunca clones el *Environment* de producción.** Se parte de `.env.production.example` y se llena con lo de la sección 3:
  así ninguna llave ni secreto de producción vive en un segundo lugar.
- **Nada de staging habla con el mundo real**: no manda WhatsApp, no manda correo (se queda en Mailpit), no llama al SAT ni a
  Google, y usa sus propios archivos, llaves y proyecto de medición.
- Staging vive en el mismo VPS que producción, con menos procesos: no se le hacen pruebas de carga.

## 2. Montarlo (una vez, antes de fusionar el PR de staging)

1. **Revisa la RAM y el disco libres del VPS** (Dokploy → *Monitoring*; en el servidor, `docker system df`). Staging suma
   Postgres, Valkey (hasta 512 MB), `web`, `horizon`, `scheduler`, `ssr` y Mailpit. Si quedan menos de ~2 GB de RAM libres,
   para antes de seguir. Enciende la limpieza de imágenes de Docker de Dokploy (*Settings* → *Server*): ahora se acumulan las
   de dos ambientes.
2. **Cloudflare, primero el DNS** (para que los certificados salgan a la primera): registros de `staging` y `staging-mail`
   hacia el VPS, como el de producción. `staging-mail` y no `mail.staging`: el certificado gratuito de Cloudflare solo cubre
   un nivel de subdominio.
3. **Base de datos:** Dokploy → *Create service* → *Database* → Postgres, nombre `humetria-staging-db`. Anota host interno,
   base, usuario y contraseña. Sin respaldos programados, o hacia un destino o prefijo propio (`postgres-staging/`), nunca el
   de producción: staging se puede rehacer (sección 5) y no guarda nada que no se pueda volver a sembrar.
4. **Mailpit:** Dokploy → *Create service* → *Application* → imagen Docker `axllent/mailpit`, en la red `dokploy-network`.
   Anota el nombre interno que Dokploy le da: es el `MAIL_HOST`. Dominio `staging-mail.humetria.com.mx` → puerto `8025`, con
   HTTPS y *Basic Auth* (Dokploy → *Security*). El SMTP (puerto `1025`) no se publica.
5. **Llaves y servicios propios** (sección 3): buckets de R2 `humetria-staging-files` y `humetria-staging-public` con un token
   solo para ellos y el dominio público del segundo (`storage.md`, sección 2); llaves VAPID nuevas (en tu máquina,
   `sail artisan notifications:vapid-keys`, que solo las imprime); una llave de Anthropic con tope de gasto; un proyecto de
   PostHog propio.
6. **Staging:** Dokploy → *Create service* → *Compose* → el mismo repositorio, rama `main`, archivo `compose.production.yaml`,
   nombre `humetria-staging`. *Domains*: `staging.humetria.com.mx` → servicio `web`, puerto `8080`, con HTTPS. *Environment*:
   `.env.production.example` con lo de la sección 3. *Autodeploy* encendido (el webhook lo necesita) y *Watch Paths* =
   `.deploy/staging`: ningún commit toca esa ruta, así que los push de la app de GitHub de Dokploy no despliegan nada solos;
   solo despliega `deploy.yml`, después del CI, cuando su llamada dice que esa ruta cambió (`scripts/deploy/redeploy.sh`).
7. **GitHub** (*Settings* → *Secrets and variables* → *Actions*):
   - secreto `DOKPLOY_STAGING_WEBHOOK_URL`: el webhook *Deploy* de `humetria-staging` (pestaña *Deployments*);
   - variable `PROMOTE_PAUSED` = `false`.
   - Pruébalo desde tu máquina con el commit de `main` que corre producción hoy:

     ```bash
     GITHUB_REPOSITORY=vicbravodev/humetria scripts/deploy/redeploy.sh "<webhook de staging>" <commit> staging
     ```

     Lo que se prueba es que Dokploy acepta el webhook: si responde «Automatic deployments are disabled», enciende
     *Autodeploy*. La etiqueta `staging` todavía no existe, así que el servicio no arranca: es lo esperado.
8. Sigue con `despliegue.md`, sección 5: la etiqueta `production` y el merge. Ese merge es el primero que despliega aquí.
9. Ya con staging arriba, en la terminal del contenedor `web` de `humetria-staging` (Dokploy → *Docker* → *Terminal*):
   `php artisan humetria:create-superadmin` (ver `alta-de-empresa.md`) y `php artisan geoip:update` (si no, espera a la
   corrida del día 5). Luego entra y prepara la demo (`/admin/demo`).

### Lo que ya existe (creado el 2026-12-01)

- Dokploy, proyecto Humetria, ambiente `staging`, servidor *Pluss Service*: `humetria-staging-db` (Postgres 18, base y usuario
  `humetria`; su host interno lo muestra Dokploy en el servicio), `mailpit` (host interno también en Dokploy, sin dominio
  todavía) y el Compose `humetria-staging` (GitHub `main`, `./compose.production.yaml`, *Watch Paths* `.deploy/staging`,
  dominio `staging.humetria.com.mx` → `web:8080` con Let's Encrypt, *Environment* con todo lo no secreto y `<...>` en lo
  secreto).
- Cloudflare: registros A *Proxied* `staging` y `staging-mail` → la IP del VPS (la muestra Dokploy en el servidor);
  buckets `humetria-staging-files` (privado) y `humetria-staging-public` con el dominio `staging-files.humetria.com.mx`. El
  endpoint de R2 es el de la cuenta (Cloudflare → R2 → *Account details*) y vive solo en el *Environment* de Dokploy.

## 3. Variables que cambian respecto a `.env.production.example`

| Variable | En staging | Por qué |
|---|---|---|
| `APP_ENV=staging` | | Se comporta como producción, pero sin indexarse y con la marca |
| `APP_URL` | `https://staging.humetria.com.mx` | También fija el dominio de las llaves de acceso (passkeys) |
| `APP_KEY`, `REDIS_PASSWORD`, `PASSKEYS_USER_HANDLE_SECRET`, `MESSAGING_RECIPIENT_KEYS` | Nuevas | Nada se comparte con producción |
| `APP_PREVIOUS_KEYS` | Vacía | |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Los de `humetria-staging-db` | Su propia base |
| `HUMETRIA_TAG=staging` | | La etiqueta que mueve `deploy.yml` en cada merge |
| `MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025` | `MAIL_HOST` es el nombre interno que Dokploy muestra para Mailpit | Los correos se ven en Mailpit y no salen. Mandarlos por Resend a los correos inventados de la demo rebota y daña la reputación del remitente de producción |
| `RESEND_API_KEY`, `RESEND_WEBHOOK_SECRET` | Vacías | |
| `WHATSAPP_ENABLED=false` | Y vacíos `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID` | El número de Meta es el de producción: serían mensajes a teléfonos reales |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | Nuevas (`notifications:vapid-keys`) | Las de producción firmarían avisos de staging |
| `R2_BUCKET`, `R2_PUBLIC_BUCKET`, `R2_PUBLIC_URL`, llaves de R2 | Los buckets y el token de staging | Que staging no pueda leer ni borrar archivos de producción (`storage.md`) |
| `POSTHOG_PROJECT_TOKEN` | La del proyecto de PostHog de staging (obligatoria) | Sin ella los errores de staging no llegan a nadie antes de la promoción de las 22:00; con la de producción ensuciarían sus métricas y alertas |
| `LOG_STACK=stderr,posthog` | Con el token de staging | Los logs van a su propio proyecto |
| `ANTHROPIC_API_KEY` | Una llave propia con tope de gasto | Separar el costo; aquí corren `EvaluateAssistant` y `QualityAssistant` |
| `EXPENSES_SAT_ENABLED=false` | | No consultar al SAT con facturas de prueba |
| `RECRUITMENT_GOOGLE_INDEXING_CREDENTIALS` | Vacía | Que no se avise a Google de vacantes de prueba |
| `SSO_STAFF_*` | Vacías, o un cliente propio con `https://staging.humetria.com.mx/admin/sso-staff/callback` | El cliente de producción no acepta el dominio de staging |

Los webhooks de Meta y de Resend no se configuran para staging: apuntan solo a producción.

## 4. Día a día

- **Ver qué corre:** el código fuente de `https://staging.humetria.com.mx/` trae `<meta name="app-revision">` con el commit.
- **Ver los correos:** `https://staging-mail.humetria.com.mx/`.
- **Ver los errores:** el proyecto de PostHog de staging (*Error tracking* y *Logs*).
- **Encontraste un error en staging y no alcanzas a arreglarlo antes de la noche:** pon `PROMOTE_PAUSED` en `true`. Esa
  noche no se promueve nada. Cuando esté arreglado y en staging, vuelve a `false` (o promueve a mano, `despliegue.md`).
- **Una vez por semana:** GitHub → *Actions* → *promote*. Una corrida *skipped* es la pausa (¿se quedó en `true`?), y un aviso
  «ya se regresó una vez» es un commit rechazado esperando arreglo: las dos cosas congelan producción sin mandar correo.
  Revisa también `docker system df` en el VPS.
- **Staging no responde:** la promoción de la noche no corre (falla y llega correo) y producción se queda como está.

## 5. Rehacer staging desde cero

Staging no tiene `migrate:fresh` ni `db:wipe` (prohibidos, como en producción). Para empezar de nuevo: Dokploy → borra
`humetria-staging-db` y créala otra vez con los mismos datos → *Deploy* de `humetria-staging` (las migraciones corren al
arrancar) → paso 9 de la sección 2. Si solo quieres la demo fresca, basta con *Reiniciar demo* en `/admin/demo`.
