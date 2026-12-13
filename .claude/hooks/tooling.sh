#!/usr/bin/env bash
# Shared by the hooks: tells a checkout that cannot run a tool (no vendor/, no node_modules/, PHP older than the lock
# asks for) from code that fails it. A missing tool is not a code error: the hooks skip the check and say why, once per
# session and checkout, instead of answering with exit 2 and sending Claude after a problem that is not in the code.

# php_tools_missing: prints why Pint/PHPStan cannot run in the current directory, or nothing when they can.
php_tools_missing() {
    if [ ! -x vendor/bin/pint ] || [ ! -x vendor/bin/phpstan ]; then
        echo "falta vendor/ (composer install; en un worktree, composer worktree:setup; en la nube, scripts/bootstrap-cloud.sh --setup)"
        return
    fi
    # Composer's own platform check: the PHP version and extensions that composer.lock needs.
    if [ -f vendor/composer/platform_check.php ] && ! php -r 'require "vendor/composer/platform_check.php";' >/dev/null 2>&1; then
        echo "este PHP ($(php -r 'echo PHP_VERSION;' 2>/dev/null || echo 'no encontrado')) no cumple lo que pide composer.lock; el CI usa PHP 8.5"
    fi
}

# frontend_tools_missing: prints why vp cannot run in the current directory, or nothing when it can.
frontend_tools_missing() {
    [ -x node_modules/.bin/vp ] || echo "falta node_modules/ (npm ci; en un worktree, composer worktree:setup)"
}

# notice_once <event> <session id> <message>: hands the message to Claude as context, once per session and message.
notice_once() {
    local key marker
    key=$(printf '%s %s' "$1" "$3" | cksum | cut -d' ' -f1)
    marker="${TMPDIR:-/tmp}/humetria-hook-notice-${2:-none}-$key"
    [ -e "$marker" ] && return 0
    : > "$marker"
    jq -n --arg event "$1" --arg text "$3" '{hookSpecificOutput: {hookEventName: $event, additionalContext: $text}}'
}
