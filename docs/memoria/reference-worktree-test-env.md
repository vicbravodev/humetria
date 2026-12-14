---
name: reference-worktree-test-env
description: Trampas del entorno local de pruebas en worktrees (base propia, .env, procesos, memoria)
metadata:
  type: reference
---

- Varias sesiones comparten el Postgres de Docker. `phpunit.xml` fija `DB_DATABASE=testing`: dos worktrees con migraciones distintas se bloquean o ven tablas faltantes. Usar `composer worktree:setup` (base propia) o `DB_DATABASE=testing_<nombre>`. El hook Stop corre en el checkout PRINCIPAL: un fallo del hook no es evidencia sobre el worktree.
- Un worktree nuevo no trae `vendor`, `.env` ni `public/build`; hacer `npm run build` propio (copiar el build del principal deja un manifiesto viejo y ~190 pruebas Inertia fallan).
- El `.env` copiado del principal trae valores que rompen ~33 pruebas (Kernel, Attendance, Analytics, QR): correr con `APP_URL=http://localhost ATTENDANCE_QR_BRANDED=false TRUSTED_PROXIES= APP_REVISION= POSTHOG_PROJECT_TOKEN=` o reemplazar por `.env.example` + APP_KEY. No son regresiones.
- Suite local completa: PHP en 4 shards con `--processes=4`; 12 procesos agotan los locks/memoria compartida de Postgres; una corrida de cobertura fusionada agota 2 GB (el CI por shards sí). Nunca dos suites sobre la misma base.
- `npm run check`: leer la salida completa (advertencias de lint), no filtrar por archivo; tras un cambio asíncrono revisar `no-floating-promises`.
- La app Sail en localhost sirve el checkout principal, no el worktree: para ver código de un worktree, servirlo con otra base y puerto y detenerlo después.
- Un entorno aislado de revisión visual (copia de la base demo + entrada en `.claude/launch.json`) evita tocar los datos locales.
