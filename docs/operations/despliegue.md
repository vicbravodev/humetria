# Despliegue con clientes dentro

Hoy cada merge a `main` con el CI en verde publica las imágenes y, si existe el secreto `DOKPLOY_WEBHOOK_URL`, Dokploy despliega
solo, a cualquier hora (`.github/workflows/deploy.yml`). Al arrancar, `web` corre `migrate --force` (`AUTORUN_ENABLED` en
`compose.production.yaml`) y `horizon` y `scheduler` esperan a que `web` esté sano. Hay una sola réplica de `web`: durante el
reemplazo nadie responde (del orden de 1–2 minutos; mídelo en el primer despliegue y anótalo: `________`).

Volver a la imagen anterior (`docs/operations/ssr.md`, sección 5) **no deshace el esquema**: una migración que borra o cambia una
columna solo se deshace restaurando la base.

## 1. Ventana (propuesta; Victor confirma)

- Despliega fuera de horario: lunes a viernes después de las 20:00 o fines de semana (hora de Ciudad de México), nunca mientras
  una empresa tenga un cierre de campaña ese día.
- Mientras el despliegue automático siga encendido, **fusionar a `main` es desplegar**: fusiona solo dentro de la ventana.
- Para que fusionar no despliegue, fija `HUMETRIA_TAG=sha-<commit actual>` en Dokploy: los merges siguientes publican imágenes
  pero no entran (el paso de comprobación de `deploy.yml` falla por la revisión, es lo esperado). Para desplegar, cambia la
  etiqueta al commit nuevo y pulsa *Deploy*. Es la forma recomendada con clientes dentro.

## 2. Antes de desplegar

1. Revisa qué migraciones trae: `git diff --stat <commit desplegado>..<commit nuevo> -- database/migrations`.
   Si alguna borra o renombra columnas o tablas, o reescribe datos, trátala como riesgosa.
2. **Respaldo previo**, siempre que haya migraciones: Dokploy → servicio Postgres → *Backups* → *Run now*, y espera a ver el
   archivo en el bucket. Anota su nombre. Cómo restaurarlo: `docs/operations/respaldo-y-restauracion.md`.
3. Si hay migración riesgosa, avisa al cliente del corte y despliega en la ventana más tranquila.

## 3. Desplegar

1. Dokploy → *Environment*: `HUMETRIA_TAG=sha-<commit nuevo>` → *Deploy* (o, con el despliegue automático, fusiona el PR).
2. Mira los logs de `web` en Dokploy: las migraciones salen al arrancar. Si una falla, `web` no queda sana y `horizon` y
   `scheduler` no arrancan.
3. Comprueba: `https://humetria.com.mx/health` en `200`, la landing (el paso «Comprobar la landing desde fuera» de `deploy.yml`
   o `synthetic.yml`), y entra al panel.

## 4. Si sale mal

- **Falla la aplicación pero el esquema está bien** (o no hubo migraciones): `HUMETRIA_TAG=sha-<commit anterior>` → *Deploy*.
- **Una migración falló a la mitad o dejó datos mal:** detén `scheduler`, `horizon` y `web`; restaura el respaldo previo del
  paso 2.2 sobre producción; fija `HUMETRIA_TAG` al commit anterior y arranca (`respaldo-y-restauracion.md`, sección 2).

## 5. Pendiente (otro PR, por ser del harness)

Cambiar `deploy.yml` para que el despliegue espere una aprobación manual (un *environment* de GitHub `production` con revisor
obligatorio) y quitar `latest` + `pull_policy: always` como valor por omisión, para que un reinicio en Dokploy nunca traiga una
versión que nadie decidió.
