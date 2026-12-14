#!/usr/bin/env bash
# shellcheck source-path=SCRIPTDIR
# Stop: when the working tree has changes, run only the STATIC checks on what changed: Pint (--test) and PHPStan on the
# changed PHP files, and npm run check + types:check when frontend files changed. Tests are NOT run here: the first
# run of Tia replays the whole suite (35+ minutes), which made every turn crawl. Tests are run by whoever builds the
# task (the file or filter of the task), the full suite is composer ci:check before the pull request, and CI repeats it.
# A failure blocks the stop once so Claude keeps fixing; a second consecutive failure
# lets it stop and warns the user, to avoid an endless loop. A check this checkout cannot run (see tooling.sh) is
# skipped and named in the warning, never reported as a failure of the code.

hooks=$(cd "$(dirname "$0")" && pwd)
input=$(cat)
cd "$(echo "$input" | jq -r '.cwd // empty')" 2>/dev/null || cd "$CLAUDE_PROJECT_DIR" || exit 0
cd "$(git rev-parse --show-toplevel 2>/dev/null || pwd)" || exit 0
# Another repository (a sibling checkout the session worked in) follows its own checks.
[ -f artisan ] || exit 0

. "$hooks/tooling.sh"

# Every changed path, one per entry: -uall lists the files inside new folders (plain --porcelain shows only `?? dir/`),
# -z keeps paths with spaces whole. A rename or copy entry is followed by its source path, which is skipped.
changed=()
renamed_source=false
while IFS= read -r -d '' entry; do
    if $renamed_source; then
        renamed_source=false
        continue
    fi
    status=${entry:0:2}
    changed+=("${entry:3}")
    case "$status" in *R*|*C*) renamed_source=true ;; esac
done < <(git status --porcelain -uall -z 2>/dev/null)
[ ${#changed[@]} -gt 0 ] || exit 0

failed=""
skipped=""
report=""

php_changed=false
frontend_changed=false
analysed=()
for path in "${changed[@]}"; do
    case "$path" in
        *.php)
            php_changed=true
            if [[ $path =~ ^(app|config|database|routes)/.*\.php$ || $path == bootstrap/app.php ]] && [ -f "$path" ]; then
                analysed+=("$path")
            fi
            ;;
    esac
    if [[ $path =~ \.(ts|tsx|css)$ || $path =~ ^(package(-lock)?\.json|vite\.config\.ts|frontend-architecture\.ts|tsconfig\.json)$ ]]; then
        frontend_changed=true
    fi
done

if $php_changed; then
    if missing=$(php_tools_missing) && [ -n "$missing" ]; then
        skipped="Pint y PHPStan, $missing"
    else
        if ! output=$(vendor/bin/pint --dirty --test 2>&1); then
            failed="pint"
            report=$(echo "$output" | tail -40)
        fi
        if [ ${#analysed[@]} -gt 0 ]; then
            if ! output=$(vendor/bin/phpstan analyse --no-progress --error-format=raw --memory-limit=2G "${analysed[@]}" 2>&1); then
                failed="${failed:+$failed, }phpstan"
                report="$report"$'\n'$(echo "$output" | tail -40)
            fi
        fi
    fi
fi

if $frontend_changed; then
    if missing=$(frontend_tools_missing) && [ -n "$missing" ]; then
        skipped="${skipped:+$skipped; }npm run check y types:check, $missing"
    else
        for check in "npm run check" "npm run types:check"; do
            if ! output=$($check 2>&1); then
                failed="${failed:+$failed, }$check"
                report="$report"$'\n'$(echo "$output" | tail -40)
            fi
        done
    fi
fi

if [ -z "$failed" ]; then
    [ -z "$skipped" ] || jq -n --arg text "No se revisó: $skipped." '{systemMessage: $text}'
    exit 0
fi

if [ "$(echo "$input" | jq -r '.stop_hook_active // false')" = "true" ]; then
    jq -n --arg text "$failed sigue fallando; revisa antes de dar el trabajo por terminado.${skipped:+ No se revisó: $skipped.}" '{systemMessage: $text}'
    exit 0
fi

echo "$failed failed. The tests and rules define the behavior: fix the code, not the tests or the rules." >&2
echo "$report" >&2
exit 2
