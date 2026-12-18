#!/usr/bin/env bash
# Makes a cloud Claude Code session (CLAUDE_CODE_REMOTE=true, Linux, no Sail) able to run the tests the way the Mac does:
# Postgres on 5433 with the sail/password superuser that phpunit.xml and tests/bootstrap.php expect (the same as CI), a
# .env with no Sail hosts, and the dependencies. tests/bootstrap.php creates the test database itself.
#
#   scripts/bootstrap-cloud.sh          SessionStart hook: starts the cluster if it exists and says, in a few lines,
#                                       what is still missing. Fast, and never fails the session.
#   scripts/bootstrap-cloud.sh --setup  Once per environment (its setup script, or by hand): cluster, .env, composer
#                                       install, app key, npm ci, Chromium for the browser tests. Only in the cloud: on a Mac, npm ci would replace the
#                                       node_modules Sail uses. --setup --force runs it anywhere.
#
# `npm run build` runs `php artisan wayfinder:generate` (so it needs vendor/) and fetches fonts from fonts.bunny.net (so
# the environment's network must allow that host); without its manifest the tests that render the app layout fail. No migrations: the tests build their own database. The CI runs PHP 8.5 and Postgres 18; this uses the PHP and Postgres the machine has.
set -uo pipefail

cd "$(dirname "$0")/.." || exit 0
mode=${1:-}
force=${2:-}

cluster=humetria
port=5433

if [ "${CLAUDE_CODE_REMOTE:-}" != "true" ] && [ "$force" != "--force" ]; then
    [ "$mode" = "--setup" ] && echo "bootstrap-cloud: esto es para la nube (CLAUDE_CODE_REMOTE=true); en la Mac usa Sail. --setup --force lo corre de todos modos."
    exit 0
fi

pg_version=$(find /usr/lib/postgresql -mindepth 1 -maxdepth 1 -printf '%f\n' 2>/dev/null | sort -V | tail -1)
pg_running() { pg_lsclusters --no-header 2>/dev/null | awk -v c="$cluster" '$2 == c && $4 == "online"' | grep -q .; }
pg_exists() { pg_lsclusters --no-header 2>/dev/null | awk -v c="$cluster" '$2 == c' | grep -q .; }
php_ok() { php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' 2>/dev/null; }
# The app's regular expressions use lookbehinds of variable length (CandidateTextCleaner), which PCRE2 accepts from 10.43;
# Ubuntu 24.04 ships 10.42, while the Mac (Homebrew) and the CI have newer ones. Tried, not read off the version number.
pcre_ok() { php -r 'exit(@preg_match("/(?<=\.[a-z]{2,24})x/", "") === false ? 1 : 0);' 2>/dev/null; }
# template1's encoding: the parallel tests create their databases in UTF8 from it, which a SQL_ASCII cluster refuses.
pg_encoding() { runuser -u postgres -- psql -p "$port" -qtAc "SELECT pg_encoding_to_char(encoding) FROM pg_database WHERE datname = 'template1'" 2>/dev/null; }

# Puts Postgres's own tools on the session's PATH (psql, pg_dump), as the Mac has them through Docker.
if [ -n "$pg_version" ] && [ -n "${CLAUDE_ENV_FILE:-}" ]; then
    echo "export PATH=\"/usr/lib/postgresql/$pg_version/bin:\$PATH\"" >> "$CLAUDE_ENV_FILE"
fi

# The cloud container runs as root; without this Composer disables its plugins (Pest among them) and warns on every run.
if [ "$(id -u)" = 0 ]; then
    export COMPOSER_ALLOW_SUPERUSER=1
    [ -n "${CLAUDE_ENV_FILE:-}" ] && echo "export COMPOSER_ALLOW_SUPERUSER=1" >> "$CLAUDE_ENV_FILE"
fi

# set_env KEY VALUE: writes the key in .env, replacing its line or adding it.
set_env() {
    local tmp
    tmp=$(mktemp)
    awk -v k="$1" -v v="$2" 'BEGIN { done = 0 } $0 ~ "^" k "=" { print k "=" v; done = 1; next } { print } END { if (!done) print k "=" v }' .env > "$tmp" && mv "$tmp" .env
}

# restore_vendor: vendor/ from refs/cloud-cache/vendor (.github/workflows/cloud-vendor.yml builds it from main's
# composer.lock). The session's network lets git fetch this repository but not GitHub's downloads of the packages, so
# composer install alone fails here. A temporary bare repository keeps the ~200 MB out of the checkout's .git, and its
# info/attributes turns off every conversion a package's .gitattributes would ask for.
restore_vendor() {
    local tmp cached local_sha
    tmp=$(mktemp -d)
    git init -q --bare "$tmp"
    echo '* -text !eol -filter -ident -working-tree-encoding' > "$tmp/info/attributes"
    if ! git --git-dir="$tmp" fetch -q --depth=1 --no-tags "$(git remote get-url origin)" refs/cloud-cache/vendor; then
        echo "bootstrap-cloud: no se pudo bajar refs/cloud-cache/vendor (¿ya corrió el workflow cloud-vendor en main?)."
        rm -rf "$tmp"
        return 1
    fi
    rm -rf vendor
    GIT_DIR="$tmp" GIT_INDEX_FILE="$tmp/index" GIT_WORK_TREE=. git read-tree FETCH_HEAD \
        && GIT_DIR="$tmp" GIT_INDEX_FILE="$tmp/index" GIT_WORK_TREE=. git checkout-index -a -f
    rm -rf "$tmp"
    cached=$(cat vendor/.cloud-cache-lock.sha256 2>/dev/null)
    local_sha=$(sha256sum composer.lock | cut -d' ' -f1)
    if [ "$cached" != "$local_sha" ]; then
        echo "bootstrap-cloud: el vendor/ de la caché es del composer.lock de main y esta rama lo cambió; composer install baja solo la diferencia, y lo que venga de GitHub puede fallar."
    fi
}

setup() {
    if [ -z "$pg_version" ]; then
        echo "bootstrap-cloud: no hay Postgres instalado (/usr/lib/postgresql); instálalo en el setup del entorno."
    else
        # A cluster made before it was created in UTF8 holds nothing worth keeping: the tests build their own databases.
        if pg_exists; then
            pg_running || pg_ctlcluster "$pg_version" "$cluster" start
            # Only a cluster that answered with another encoding is dropped; one that did not answer is left alone.
            local enc
            enc=$(pg_encoding)
            if [ -n "$enc" ] && [ "$enc" != UTF8 ]; then
                echo "bootstrap-cloud: el cluster $cluster está en $enc; lo recreo en UTF8."
                pg_dropcluster --stop "$pg_version" "$cluster"
            fi
        fi
        if ! pg_exists; then
            # Explicit: the container has no UTF-8 locale, and without one initdb picks SQL_ASCII.
            pg_createcluster "$pg_version" "$cluster" --port "$port" --locale C.UTF-8 --encoding UTF8 >/dev/null || { echo "bootstrap-cloud: pg_createcluster falló (¿corre como root?)."; return 1; }
            # The same tuning as CI (.github/actions/setup/action.yml, mutation.yml): a throwaway database, no crash safety.
            for setting in "fsync = off" "synchronous_commit = off" "full_page_writes = off" "autovacuum = off" "max_locks_per_transaction = 256"; do
                pg_conftool "$pg_version" "$cluster" set "${setting%% =*}" "${setting##*= }"
            done
        fi
        pg_running || pg_ctlcluster "$pg_version" "$cluster" start
        runuser -u postgres -- psql -p "$port" -qtAc "SELECT 1 FROM pg_roles WHERE rolname = 'sail'" | grep -q 1 \
            || runuser -u postgres -- psql -p "$port" -qc "CREATE ROLE sail LOGIN SUPERUSER PASSWORD 'password'"
    fi

    if [ ! -f .env ]; then
        cp .env.example .env
        # No Sail here: the database on the host's 5433, and file/sync drivers instead of Valkey.
        set_env DB_HOST 127.0.0.1
        set_env DB_PORT "$port"
        set_env DB_USERNAME sail
        set_env DB_PASSWORD password
        set_env CACHE_STORE file
        set_env SESSION_DRIVER file
        set_env QUEUE_CONNECTION sync
    fi

    if php_ok; then
        [ -x vendor/bin/pest ] || restore_vendor
        composer install --no-interaction --no-progress \
            || { [ -d vendor ] && composer dump-autoload --no-interaction && echo "bootstrap-cloud: composer install falló; vendor/ es el de la caché, con el autoload regenerado."; }
        grep -q '^APP_KEY=.\+' .env || php artisan key:generate --no-interaction
        # The agent skills (.claude/skills) and boost.json are ignored by git: this writes them. Skills only, no questions, so it
        # never touches CLAUDE.md or AGENTS.md. A failure only warns: the tests do not need them.
        [ -f vendor/autoload.php ] && { php artisan boost:install --skills --no-interaction >/dev/null 2>&1 \
            || echo "bootstrap-cloud: boost:install --skills falló; la sesión queda sin las skills de Boost (.claude/skills)."; }
    else
        echo "bootstrap-cloud: PHP $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo 'no encontrado') es menor que 8.4; composer.lock pide 8.4+ y el CI usa 8.5. Sin composer install."
    fi

    npm ci --no-audit --no-fund
    # The browser tests need Chromium, as the CI installs it (.github/actions/setup/action.yml), in the version of the
    # playwright package that package.json pins. The environment's network must allow Playwright's download hosts.
    npx playwright install --with-deps chromium >/dev/null 2>&1 \
        || echo "bootstrap-cloud: no se instaló Chromium (¿la red permite cdn.playwright.dev y playwright.download.prss.microsoft.com?); no corren las pruebas de navegador."
    if [ -x vendor/bin/pest ]; then
        npm run build >/dev/null 2>&1 \
            || echo "bootstrap-cloud: npm run build falló (¿la red del entorno permite fonts.bunny.net?); sin el manifiesto de Vite fallan las pruebas que pintan páginas."
    else
        echo "bootstrap-cloud: sin vendor/ no hay npm run build (genera las rutas con php artisan wayfinder:generate)."
    fi
}

status() {
    local missing=()
    if [ -n "$pg_version" ] && pg_exists; then
        pg_running || pg_ctlcluster "$pg_version" "$cluster" start >/dev/null 2>&1 || missing+=("Postgres no arrancó (pg_ctlcluster $pg_version $cluster start)")
    else
        missing+=("Postgres en $port")
    fi
    local enc
    enc=$(pg_running && pg_encoding)
    if [ -n "$enc" ] && [ "$enc" != UTF8 ]; then
        missing+=("Postgres en UTF8 (está en $enc; --setup lo recrea)")
    fi
    php_ok || missing+=("PHP 8.4+ (hay $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo 'ninguno'))")
    [ -x vendor/bin/pest ] || missing+=("vendor/")
    [ -x node_modules/.bin/vp ] || missing+=("node_modules/")
    [ -f .env ] || missing+=(".env")
    [ -f public/build/manifest.json ] || missing+=("public/build (npm run build: necesita vendor/ y red a fonts.bunny.net)")

    # A warning, not a gap: --setup cannot fix the system's PCRE2, and everything but those tests runs.
    if php_ok && ! pcre_ok; then
        echo "Aviso: el PHP de este entorno usa PCRE2 $(php -r 'echo strtok(PCRE_VERSION, " ");' 2>/dev/null) (hace falta 10.43+); fallan las pruebas de CandidateTextCleaner."
    fi

    # A warning too: without Chromium only the browser tests fail, and a blocked download host is not --setup's to fix.
    if [ -d node_modules/playwright ] && ! node -e "process.exit(require('fs').existsSync(require('playwright').chromium.executablePath()) ? 0 : 1)" 2>/dev/null; then
        echo "Aviso: falta Chromium de Playwright; no corren las pruebas de navegador (--setup lo instala)."
    fi

    if [ ${#missing[@]} -eq 0 ]; then
        echo "Entorno de nube listo: Postgres en $port, dependencias instaladas. Los tests corren con php artisan test o vendor/bin/pest, sin Sail."
    else
        local joined
        joined=$(printf '%s, ' "${missing[@]}")
        echo "Entorno de nube incompleto, falta: ${joined%, }."
        echo "Corre scripts/bootstrap-cloud.sh --setup (o arréglalo en el setup del entorno) antes de correr tests."
        return 1
    fi
}

# --setup fails when something is still missing, so a setup script or a person sees it; the SessionStart check never blocks.
if [ "$mode" = "--setup" ]; then
    setup
    status
else
    status || true
    exit 0
fi
