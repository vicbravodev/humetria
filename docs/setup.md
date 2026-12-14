# Entorno local

Lo esencial está en `CLAUDE.md` («Entorno local»); aquí va el detalle.

## Primera vez

```bash
composer install
cp .env.example .env
./vendor/bin/sail up -d
sail artisan key:generate
sail artisan migrate
sail artisan humetria:create-superadmin   # el primer superadmin
sail artisan geoip:update                 # la base de ciudades de los correos de cuenta; luego la baja el scheduler cada mes
```

## En la nube (Claude Code remoto)

Sin Sail ni Docker: todo corre en el host. `scripts/bootstrap-cloud.sh --setup` se corre una vez por entorno (en su setup
script o a mano) y deja:

- Postgres en 5433 (cluster `humetria`, rol `sail`/`password` superusuario, el mismo tuning que el CI), en UTF8 con locale
  `C.UTF-8`: el contenedor no trae locale UTF-8 y, sin pedirlo, sale en SQL_ASCII, que rechaza las bases en UTF8 que crean
  las pruebas en paralelo. Un cluster viejo en SQL_ASCII se recrea solo.
- `.env` desde `.env.example` sin hosts de Sail: base en `127.0.0.1:5433`, caché y sesión en archivo, colas `sync`.
- `composer install`, la llave de la app, `npm ci` y `npm run build`.
- `vendor/` desde `refs/cloud-cache/vendor` antes de `composer install`: la red de la sesión deja bajar este repo por git,
  pero no las descargas de GitHub de donde vienen casi todos los paquetes. `.github/workflows/cloud-vendor.yml` lo arma con
  PHP 8.5 cada vez que cambia el `composer.lock` de main. No es una rama, así que un clone o un `git fetch` no lo bajan.
  Si la rama cambió el `composer.lock`, `composer install` baja solo la diferencia y lo que venga de GitHub puede fallar.
- Las skills de Laravel Boost (`.claude/skills`, ignorada por git) con `php artisan boost:install --skills --no-interaction`, que
  no toca `CLAUDE.md` ni `AGENTS.md`. (Con un `boost.json` de agentes, `boost:update` sí escribiría las guías de Boost en
  `CLAUDE.md`; por eso `boost.json` sigue ignorado.) `.mcp.json` va versionado: la sesión recibe el servidor `laravel-boost` y
  el de WhatsApp Business, que es una URL pública sin token. WhatsApp se autoriza con OAuth desde `/mcp`, lo hace el dueño y
  nada se guarda en archivos. Sin comprobar aún en la nube: que la red deje llegar a `mcp.facebook.com` y que el OAuth funcione
  en una sesión remota.
- `COMPOSER_ALLOW_SUPERUSER=1` en la sesión: el contenedor corre como root y, sin eso, Composer apaga sus plugins (Pest entre ellos).

Requisitos del entorno: PHP 8.4 o más (el CI usa 8.5; con 8.3 `composer install` falla por el lock), PHP enlazado a
PCRE2 10.43 o más (Ubuntu 24.04 trae 10.42 y `CandidateTextCleaner` usa lookbehinds de largo variable; si falta, el
arranque solo avisa, porque fallan nada más esas pruebas) y red a
`fonts.bunny.net`. El build (y `npm run test:js`) corre `php artisan wayfinder:generate`, así que también necesita `vendor/`;
sin el manifiesto de Vite fallan las pruebas que pintan páginas. Al abrir cada sesión el hook
`SessionStart` arranca Postgres y dice en pocas líneas qué falta. `composer worktree:setup` no aborta si el build falla en la nube.

## Qué levanta Sail

- `sail up -d` levanta la app en `http://localhost` (puerto 80), Postgres, Valkey, Vite, Horizon, el scheduler y
  mailtrap-local. Docker reinicia los que se caen (`restart: unless-stopped`).
- Vite arranca solo; su `node_modules` de Linux vive en un volumen, aparte del de tu máquina.
- Las colas van en Redis (Valkey) y las procesa el contenedor `horizon`. Tras cambiar el código de un job:
  `sail artisan horizon:terminate`. El tablero vive en `/horizon`, solo para el superadmin. No se corre `queue:work` a mano.
- El correo local va a mailtrap-local (bandeja en `http://localhost:3550`): ningún correo sale del entorno de desarrollo.

## Tests

Corren en local, no en el contenedor, contra el Postgres de Docker en el puerto 5433 (`FORWARD_DB_PORT`); `phpunit.xml` fija
ese host y puerto, así que el `.env` puede apuntar a `pgsql`. Los de navegador requieren `npm run build`.

## Worktrees en paralelo

- Cada checkout prueba contra su propia base: `testing` en el principal y `testing_<directorio>_<hash>` en un worktree, que
  `tests/bootstrap.php` crea sola (un `DB_DATABASE` explícito en el shell gana). No deadlockean entre sí.
- Un worktree nuevo se prepara con `composer worktree:setup` (`.env`, dependencias y build). Su `.env` copia el del principal pero
  neutro para pruebas (`scripts/worktree-env.sh`): `POSTHOG_PROJECT_TOKEN` vacío y `POSTHOG_CONSENT_DEFAULT=denied`; con la
  llave real fallan pruebas de CSP, consentimiento y atribución que no tienen que ver con el cambio. Un `.env` que ya existe no se toca.
- `composer worktree:prune` lista las bases de worktrees borrados y `composer worktree:prune -- --drop` las elimina
  (revisa la lista antes: otra sesión podría usarlas).
- La app de Sail en `http://localhost` sirve el checkout principal, no el worktree.

## Hooks de Claude (`.claude/hooks/`)

- Al abrir la sesión (SessionStart): `scripts/bootstrap-cloud.sh`, que en la Mac no hace nada.
- Al editar: Pint + PHPStan en cada PHP; `vp fmt` + `vp lint` en cada TS/TSX (en el checkout dueño del archivo). Si el
  checkout no puede correrlos (sin `vendor/` o `node_modules/`, o un PHP que no cumple el lock), dejan pasar la edición y
  avisan una vez por qué; los archivos de otro repo no se revisan.
- Al terminar un turno (Stop): solo checks estáticos sobre lo cambiado: `pint --dirty --test` y PHPStan en los PHP cambiados de
  `app`, `config`, `database`, `routes` y `bootstrap/app.php`; `npm run check` + `npm run types:check` si cambió el frontend.
  No corre tests. Ve también los archivos dentro de carpetas nuevas; un check que no puede correr se nombra en el aviso, no
  cuenta como falla.
