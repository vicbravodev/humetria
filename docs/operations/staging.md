# Manual de operación: staging

Staging es una copia de Humetria con datos de prueba en `https://staging.humetria.com.mx/`. Cada merge a `main` con el CI en
verde llega aquí en minutos (`.github/workflows/deploy.yml`), y cada noche a las 22:00 de CDMX lo que corre aquí pasa a
producción (`.github/workflows/promote.yml`). El flujo completo y cómo regresar una versión están en `despliegue.md`. El
diseño, en `docs/superpowers/specs/2026-12-01-staging-design.md`.

Staging se comporta como producción (HTTPS, HSTS, contraseñas fuertes, sin comandos destructivos, las mismas colas de
Horizon), salvo dos cosas: nunca se indexa (`noindex`) y cada página lleva la marca «Staging» abajo a la izquierda.

## 1. Reglas

- **Nunca datos de producción en staging**, ni para depurar: el anonimato de las respuestas es un invariante. Los datos salen
  de la empresa demo (`/admin/demo` → *Reiniciar demo*, ver `demo.md`).
- **Nada de staging habla con el mundo real**: no manda WhatsApp, no manda correo (se queda en Mailpit), no llama al SAT y
  usa sus propios archivos, llaves y proyecto de medición.
- Staging vive en el mismo VPS que producción, con menos procesos: no se le hacen pruebas de carga.

## 2. Montarlo (una vez)

1. **Revisa la RAM libre del VPS** (Dokploy → *Monitoring*). Staging suma un Postgres, Valkey, `web`, `horizon`,
   `scheduler`, `ssr` y Mailpit. Si queda menos de ~2 GB libres, para antes de seguir.
2. **Base de datos:** Dokploy → *Create service* → *Database* → Postgres, nombre `humetria-staging-db`. Anota su host interno.
3. **Mailpit:** Dokploy → *Create service* → *Application* → imagen Docker `axllent/mailpit`, nombre `mailpit`, en la red
   `dokploy-network`. Dominio `mail.staging.humetria.com.mx` → puerto `8025`, con *Basic Auth* (Dokploy → *Security*). El
   SMTP (puerto `1025`) no se publica.
4. **Staging:** Dokploy → *Create service* → *Compose* → el mismo repositorio, rama `main`, archivo `compose.production.yaml`,
   nombre `humetria-staging`. *Domains*: `staging.humetria.com.mx` → servicio `web`, puerto `8080`. *Environment*: copia
   `.env.production.example` y cambia lo de la sección 3.
   *Autodeploy* apagado, como en producción: solo despliega el webhook que llama `deploy.yml`, después del CI.
5. **Cloudflare:** registros DNS de `staging` y `mail.staging` hacia el VPS, como el de producción.
6. **GitHub** (*Settings* → *Secrets and variables* → *Actions*):
   - secreto `DOKPLOY_STAGING_WEBHOOK_URL`: el webhook *Deploy* de `humetria-staging` (pestaña *Deployments*);
   - variable `PROMOTE_PAUSED` = `false`.
7. Fusiona el PR de staging (`despliegue.md`, sección 5): ese merge es el primero que despliega aquí. Hasta entonces la
   etiqueta `staging` no existe y el servicio no arranca: es lo esperado.
8. Entra como superadmin (`humetria:create-superadmin`, ver `alta-de-empresa.md`) y prepara la demo.

## 3. Variables que cambian respecto a producción

| Variable | En staging | Por qué |
|---|---|---|
| `APP_ENV=staging` | | Se comporta como producción, pero sin indexarse y con la marca |
| `APP_URL` | `https://staging.humetria.com.mx` | |
| `APP_KEY`, `REDIS_PASSWORD`, `DB_PASSWORD` | Nuevas | Nada se comparte con producción |
| `DB_HOST` | El de `humetria-staging-db` | Su propia base |
| `HUMETRIA_TAG=staging` | | La etiqueta que mueve `deploy.yml` en cada merge |
| `MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025` | `MAIL_HOST` es el nombre interno que Dokploy muestra para el servicio de Mailpit | Los correos se ven en Mailpit y no salen. Mandarlos por Resend a los correos inventados de la demo rebota y daña la reputación del remitente de producción |
| `RESEND_API_KEY`, `RESEND_WEBHOOK_SECRET` | Vacías | |
| `WHATSAPP_ENABLED=false` | | El número de Meta es el de producción: serían mensajes a teléfonos reales |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | Nuevas (`notifications:vapid-keys`) | Las de producción firmarían avisos de staging |
| `R2_BUCKET`, `R2_PUBLIC_BUCKET`, `R2_PUBLIC_URL`, llaves de R2 | Buckets propios (`humetria-staging-files`, `humetria-staging-public`) con su propia llave | Que staging no pueda leer ni borrar archivos de producción (`storage.md`) |
| `POSTHOG_PROJECT_TOKEN` | Vacía, o la de un proyecto aparte | Que no ensucie las métricas ni las alertas de producción |
| `LOG_STACK=stderr` | | Sin el canal `posthog` |
| `ANTHROPIC_API_KEY` | Una llave propia con tope de gasto | Separar el costo; aquí corren `EvaluateAssistant` y `QualityAssistant` |
| `EXPENSES_SAT_ENABLED=false` | | No consultar al SAT con facturas de prueba |
| `MESSAGING_RECIPIENT_KEYS` | Nueva | |

Los webhooks de Meta y de Resend no se configuran para staging: apuntan solo a producción.

## 4. Día a día

- **Ver qué corre:** el código fuente de `https://staging.humetria.com.mx/` trae `<meta name="app-revision">` con el commit.
- **Ver los correos:** `https://mail.staging.humetria.com.mx/`.
- **Encontraste un error en staging y no alcanzas a arreglarlo antes de la noche:** pon `PROMOTE_PAUSED` en `true`. Esa
  noche no se promueve nada. Cuando esté arreglado y en staging, vuelve a `false` (o promueve a mano, `despliegue.md`).
- **Staging no responde:** la promoción de la noche no corre (falla y llega correo) y producción se queda como está.
