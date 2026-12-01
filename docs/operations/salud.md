# Salud de producción: monitor externo y alertas

Dos capas que se complementan: un **monitor externo** que pregunta cada minuto si la plataforma trabaja (sirve aunque PostHog no
reciba nada) y las **alertas de PostHog** sobre los logs (dicen *qué* falló). Hoy la única alarma automática es `synthetic.yml`,
que revisa solo la landing: si Horizon o el scheduler mueren, la landing sigue en verde y nadie se entera.

## 1. `/health`

`GET https://humetria.com.mx/health`, sin cuenta (`Operations\Http\Controllers\HealthCheckController`).

| Respuesta | Cuándo |
|---|---|
| `200` `{"status":"ok","queues":"running","scheduler":"on_time"}` | Horizon procesa, el scheduler latió en los últimos 15 minutos y Postgres responde |
| `503` `{"status":"failing",…}` | Cualquiera de los tres falla (nunca 500) |

- `queues`: `running`, `paused` (alguien corrió `horizon:pause`), `inactive` (no hay supervisor: el contenedor `horizon` cayó) o
  `unreachable` (Valkey no responde).
- `scheduler`: `on_time` o `late`. El comando `schedule:heartbeat` corre cada 5 minutos y escribe el log `schedule.heartbeat` y
  su marca en la caché; pasados 15 minutos enteros sin marca, `late`. Es el mismo criterio de la consola («Salud del sistema»).
  `unreachable` si la caché que guarda la marca no responde (en producción vive en Postgres).
- `database`: solo aparece, como `unreachable`, cuando Postgres no responde.
- No abre sesión ni manda cookies: preguntar cada minuto no deja filas en `sessions`.
- Nunca dice nombres de colas, conteos, trabajos, empresas ni personas. `Cache-Control: no-store` (Cloudflare no la guarda) y
  `throttle:60,1` por dirección.
- `/up` sigue siendo el healthcheck de los contenedores (Laravel, solo dice que PHP arranca). **No** apuntes el healthcheck de
  Docker a `/health`: `horizon` y `scheduler` esperan a que `web` esté sano, así que nunca arrancarían.

## 2. Configurar el monitor externo (pasos para Victor)

Cualquier monitor HTTP sirve; lo único que debe mirar es el **código de estado**.

**Opción A, Cloudflare Health Checks** (requiere plan Pro o superior en la zona):

1. Cloudflare → la zona `humetria.com.mx` → *Traffic* → *Health Checks* → *Create*.
2. Tipo HTTPS, host `humetria.com.mx`, ruta `/health`, método `GET`, código esperado `200`, intervalo 60 s, reintentos 3 (en cada
   despliegue `/health` da `503` unos minutos mientras `horizon` espera a `web`).
3. *Notifications* → *Add* → «Health Checks status notification» → tu correo (y el teléfono de guardia si hay).

**Opción B, gratis (Better Stack Uptime o UptimeRobot)**, si la zona está en plan Free:

1. Monitor HTTP(S) a `https://humetria.com.mx/health`, cada 1 minuto, «alertar si el código no es 2xx».
2. Confirmar 3 fallos seguidos antes de avisar: en cada despliegue `horizon` espera a que `web` esté sana y `/health` da `503`
   (`inactive`) unos minutos.
3. Aviso por correo y por push de su app.

**Prueba que funciona** (en una ventana sin clientes contestando): en Dokploy detén el contenedor `horizon`; en menos de 3 minutos
el monitor debe avisar con `503` y `"queues":"inactive"`. Vuelve a arrancarlo y confirma que se recupera. Anota aquí la fecha:
`Probado el: ________`.

## 3. Las 7 alertas de PostHog (pasos para Victor)

Requisito: `POSTHOG_PROJECT_TOKEN` puesto en Dokploy y `LOG_STACK=stderr,posthog`. Sin token no sale ningún log ni excepción y
ninguna de estas alertas puede disparar (`docs/operations/observability.md`, secciones 1 y 2).

Antes de crearlas confirma que llegan los logs: PostHog → *Logs* → servicio `humetria` → debe haber una línea
`schedule.heartbeat` cada 5 minutos. Si no hay ninguna en 15 minutos, no sigas: revisa el token.

Para cada alerta, el destino es tu correo (*Notifications* de la alerta). Las condiciones exactas están en
`observability.md`, sección 4; aquí el orden y cómo se prueba cada una:

| # | Alerta | Dónde se crea | Cómo probarla |
|---|---|---|---|
| 1 | Pico de errores | *Error tracking* → *Alerts* | Provoca un error en local con el token de prueba, o espera al primero real |
| 2 | Job fallido (`queue.job_failed`) | *Logs* → filtro por mensaje → *Create alert* | En una ventana: corre en `web` un job que falle (p. ej. con Valkey detenido un instante); o espera al primero |
| 3 | Comando programado fallido (`schedule.command_failed`) | *Logs* | Se prueba sola al primer fallo; revisa que el filtro coincida con una línea vieja |
| 4 | Scheduler caído (0 `schedule.heartbeat` en 15 min) | *Logs* → alerta por ausencia | Detén `scheduler` 20 minutos en una ventana; debe avisar (y `/health` dará `503`) |
| 5 | Cola atascada (`queue.long_wait`) | *Logs* | Pausa Horizon (`php artisan horizon:pause` en `horizon`) con trabajos en cola; reanuda con `horizon:continue` |
| 6 | Humi falla (`$ai_generation` con `$ai_is_error`) | *Insights* o *LLM analytics* → alerta | Se prueba al primer error; revisa que la consulta cuente los eventos de hoy |
| 7 | Reporte de errores roto (`posthog.dispatch_failed`, `posthog.send_failed`) | *Logs* | Se prueba sola; revisa que el filtro tenga los dos mensajes |

Al terminar marca aquí: `Alertas creadas el: ________ · probadas 2 y 4 el: ________`.
