# Staging y deploy nocturno a producción — diseño

Estado: **Construido** (2026-12-01) en la rama `claude/staging-nightly-deploy`. Las decisiones de la §7 se tomaron con la recomendación. La operación vive en `docs/operations/staging.md` y `docs/operations/despliegue.md`, que mandan si algo de aquí cambió.

## 1. Qué cambia, en una frase

Hoy cada merge a `main` con el CI en verde llega a producción en minutos, a cualquier hora. Con esto, **llega a staging**;
producción recibe **cada noche a las 22:00 (hora de CDMX)** exactamente la versión que estuvo en staging, y si después
del deploy el sitio no responde bien, **regresa solo a la versión anterior**.

```
merge a main → CI verde → imagen sha-X → staging (minutos)
                                            │  pruebas de día
                     22:00 CDMX ────────────┘
                        │ ¿pausa activada? → no hace nada
                        │ ¿prod ya corre sha-X? → no hace nada
                        ▼
              production = sha-X → Dokploy → revisión desde fuera
                        │ falla
                        ▼
              production = sha anterior → Dokploy → revisión → correo de GitHub
```

## 2. Lo que ya existe y se aprovecha

| Pieza | Hoy | Con staging |
|---|---|---|
| Imágenes | `deploy.yml` construye `app` y `ssr` y las publica como `latest` y `sha-<commit>` | Igual, pero la etiqueta móvil se llama `staging` en vez de `latest` |
| Versión que corre | `compose.production.yaml` lee `HUMETRIA_TAG` (`latest` por omisión) | Staging usa `HUMETRIA_TAG=staging`; producción `HUMETRIA_TAG=production` |
| Aviso a Dokploy | Webhook `DOKPLOY_WEBHOOK_URL` | Dos: `DOKPLOY_STAGING_WEBHOOK_URL` (nuevo) y el de producción |
| Revisión desde fuera | `scripts/synthetic/check-landing.mjs --expect-revision` | Igual para prod; para staging con una opción `--staging` (ver §4.3) |
| Revisión cada 15 min | `synthetic.yml` contra producción | Sin cambio |

**Promover no reconstruye nada:** se le pone la etiqueta `production` a la misma imagen `sha-X` que corrió en staging
(`docker buildx imagetools create`, segundos, sin build). Lo que probaste es, byte por byte, lo que corre en producción.

## 3. El ambiente de staging

- **Dónde:** el mismo VPS y el mismo Dokploy, como un segundo servicio Docker Compose (`humetria-staging`) con el mismo
  `compose.production.yaml`. Sin servidor nuevo. Límites de memoria bajos; antes hay que revisar cuánta RAM libre
  tiene el VPS (la prueba de carga ya mostró que las conexiones a la base son el techo).
- **Base de datos:** un servicio *Database* de Postgres aparte en Dokploy. **Nunca** una copia de producción: el
  anonimato de las respuestas es un invariante y staging no tiene por qué ver datos de personas reales. Los datos salen de
  la empresa demo (`/admin/demo` → Reiniciar demo), igual que en producción.
- **Dominio:** `staging.humetria.com.mx` en Cloudflare, con TLS de Traefik.
- **`APP_ENV=staging`.** Hoy la app trata todo lo que no es `production` como desarrollo (ver §4.1); eso se corrige.
- **Servicios externos**, todos separados de producción:

| Servicio | En staging | Por qué |
|---|---|---|
| Correo | **Mailpit** en Dokploy (`MAIL_HOST=mailpit`), con su bandeja web | Las personas de la demo tienen correos inventados: mandarlos por Resend rebota y daña la reputación del remitente de producción. Con Mailpit los correos se ven, pero no salen |
| WhatsApp | `WHATSAPP_ENABLED=false` | Mismo número de Meta = mensajes a teléfonos reales |
| Avisos push | Llaves VAPID propias | Las de prod firmarían avisos de staging |
| Archivos (R2) | Bucket propio | Que staging no pueda borrar ni leer archivos de prod |
| PostHog | Proyecto propio, o `POSTHOG_PROJECT_TOKEN` vacío | Que no ensucie las métricas ni las alertas de producción |
| Humi (Anthropic) | Llave propia con tope de gasto | Separar el costo; ahí corren `EvaluateAssistant` y `QualityAssistant` |
| Webhooks de Meta y Resend | No se configuran | Solo apuntan a producción |
| `APP_KEY` y `REDIS_PASSWORD` | Propios | Nada se comparte |

## 4. Cambios en el repositorio (un PR)

### 4.1 Staging se comporta como producción

Hoy `AppServiceProvider` y `SecurityHeaders` usan `app()->isProduction()` para todo. Con `APP_ENV=staging` eso significa:
sin HTTPS forzado, sin HSTS, sin reglas de contraseña, comandos destructivos permitidos y `Model::shouldBeStrict()`
encendido. Este último hace que un acceso perezoso que en prod solo es lento en staging tire un 500. **Staging no
estaría probando lo mismo que corre en producción.**

Regla nueva: "desplegado" = `production` o `staging`. Todo lo anterior sigue a "desplegado"; **solo la indexación**
(`X-Robots-Tag`, `IndexablePages`) sigue exclusiva de `production`. Con tests (TDD): uno por comportamiento en staging
y otro que afirme que staging sigue con `noindex`.

### 4.2 `deploy.yml` despliega a staging

- Publica `sha-<commit>` y `staging`; deja de publicar `latest`.
- Llama a `DOKPLOY_STAGING_WEBHOOK_URL`.
- Revisa `https://staging.humetria.com.mx/` con `--staging --expect-revision <commit>`.
- `workflow_dispatch` se queda: redesplegar staging a mano.

### 4.3 `check-landing.mjs --staging`

Hoy el script falla si la landing trae `X-Robots-Tag`, y staging **siempre** lo trae. Con `--staging` exige lo
contrario (`noindex` presente) y revisa todo lo demás igual. Con su prueba.

### 4.4 `promote.yml`, nuevo

- **Cuándo:** `cron: '0 4 * * *'` (04:00 UTC = 22:00 en CDMX, que no tiene horario de verano) y `workflow_dispatch`
  (el botón para urgencias, que se puede llamar a cualquier hora).
- **Pausa:** si la variable del repositorio `PROMOTE_PAUSED` es `true`, el job nocturno no hace nada. Es para cuando
  encuentras un error en staging durante el día y no alcanzas a arreglarlo antes de la noche. El botón manual ignora
  la pausa.
- **Pasos:**
  1. Lee qué versión corre en staging y cuál en producción (la meta `app-revision` de cada landing).
  2. Si son iguales, termina: no hay nada nuevo.
  3. Revisa staging (`check-landing --staging --expect-revision <sha>`). Si staging está mal, no promueve y falla (llega
     correo).
  4. Pone `production` en `sha-<staging>` (en `app` y en `ssr`) y llama al webhook de producción.
  5. Revisa producción con `--expect-revision` (hasta 10 min, como hoy).
  6. **Si falla:** pone `production` en el sha anterior (el del paso 1), vuelve a llamar al webhook y revisa otra vez. El
     job termina en rojo para que GitHub mande correo.
- `concurrency: deploy`, compartida con `deploy.yml`, para que nunca corran dos deploys a la vez.

### 4.5 Documentación

- `docs/operations/staging.md`: qué es staging, cómo pausar, cómo promover a mano, cómo regresar a mano a un sha,
  cómo entrar a Mailpit.
- `CLAUDE.md` («Definición de terminado»): «Merge a main = staging; producción, cada noche».
- `docs/operations/` ya cuenta como código en `ci-code-changed.sh`: nada que agregar ahí.

## 5. Reglas que hay que respetar desde que exista

1. **Migraciones compatibles hacia atrás.** El rollback cambia la imagen, **no deshace migraciones**. Borrar o renombrar
   una columna va en dos pasos: primero un deploy que deja de usarla y, en una noche posterior, la migración que la
   quita. Si no, el rollback deja corriendo código viejo sobre un esquema nuevo.
2. **Un deploy nocturno junta todo el día.** Si se regresa, se regresan todos los merges de ese día, no solo el que
   falló.
3. **Urgencias:** se arregla, se mergea, se espera a que staging lo muestre y se usa el botón de promover. Nunca se
   despliega a producción una versión que no pasó por staging.
4. **Staging nunca recibe datos de producción**, ni para depurar.

## 6. Lo que tendrías que hacer tú (Dokploy, Cloudflare, GitHub)

1. Revisar la RAM libre del VPS.
2. Dokploy: crear el servicio Database `humetria-staging-db` y el Compose `humetria-staging` (mismo repo y mismo archivo),
   con su `.env` (plantilla en `docs/operations/staging.md`) y `HUMETRIA_TAG=staging`.
3. Dokploy: crear el servicio Mailpit (imagen `axllent/mailpit`) en `dokploy-network`, con dominio
   `staging-mail.humetria.com.mx` protegido por usuario y contraseña.
4. Producción: crear la etiqueta `production` sobre el commit que corre hoy **antes** de fusionar, y no fijar `HUMETRIA_TAG` (el orden exacto está en `docs/operations/despliegue.md`, sección 5).
5. Cloudflare: DNS de `staging` y `staging-mail`.
6. R2: un bucket nuevo con su llave. PostHog: un proyecto nuevo, o nada. Anthropic: una llave nueva con tope.
7. GitHub: el secreto `DOKPLOY_STAGING_WEBHOOK_URL` y la variable `PROMOTE_PAUSED=false`.

## 7. Decisiones abiertas (con recomendación)

1. **Hora del deploy.** Recomiendo **22:00**: casi nadie trabaja y tú todavía puedes ver el correo si algo falla.
   Ojo: los turnos nocturnos sí checan a esa hora. Durante el reinicio, que dura alrededor de un minuto, las marcas del
   teléfono se guardan sin conexión y se mandan después, pero el kiosco con QR sí se queda sin servicio ese minuto.
   La alternativa es 03:00: menos uso, pero si falla y el rollback también falla, nadie lo ve hasta la mañana.
2. **¿Staging privado?** Recomiendo que **no** al inicio. Tiene `noindex`, solo datos demo y el panel pide login. Cloudflare
   Access lo cierra del todo, pero entonces la revisión desde GitHub necesita una llave de servicio. Se puede agregar
   después.
3. **¿Banner de «Staging» en la app?** Recomiendo que **sí**: una franja delgada cuando `APP_ENV=staging`, para no confundir
   pestañas. Son unas líneas y un test.
4. **¿Promover también los fines de semana?** Recomiendo que **sí**: si no hubo merges, el job no hace nada.

## 8. Fuera de alcance

- Un servidor aparte para staging (si el VPS no alcanza, se reevalúa).
- Ambientes por PR (preview por rama).
- Despliegue sin caída (blue-green); hoy Dokploy reinicia los contenedores.
