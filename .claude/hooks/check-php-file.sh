#!/usr/bin/env bash
# shellcheck source-path=SCRIPTDIR
# PostToolUse (Write|Edit): format the edited PHP file with Pint, then run PHPStan on it.
# Exit 2 sends PHPStan errors back to Claude so it fixes them right away. When this checkout cannot run them (see
# tooling.sh), the edit goes through and Claude is told once why the file was not checked.

hooks=$(cd "$(dirname "$0")" && pwd)
input=$(cat)
file=$(echo "$input" | jq -r '.tool_response.filePath // .tool_input.file_path // empty')
session=$(echo "$input" | jq -r '.session_id // empty')

case "$file" in
    *.php) ;;
    *) exit 0 ;;
esac

[ -f "$file" ] || exit 0

# The checkout that owns the file: a worktree is not $CLAUDE_PROJECT_DIR, and its code must be checked with its own config.
root=$(git -C "$(dirname "$file")" rev-parse --show-toplevel 2>/dev/null || echo "$CLAUDE_PROJECT_DIR")
cd "$root" || exit 0
# A file of another repository (a sibling checkout opened in the same session) is not this project's to check.
[ -f artisan ] || exit 0

. "$hooks/tooling.sh"

if missing=$(php_tools_missing) && [ -n "$missing" ]; then
    notice_once PostToolUse "$session" "Pint y PHPStan no revisaron los PHP que editas en $root: $missing. No es un error del código."
    exit 0
fi

vendor/bin/pint --quiet "$file" 2>/dev/null

relative=${file#"$root"/}
case "$relative" in
    app/*|config/*|database/*|routes/*|bootstrap/app.php) ;;
    *) exit 0 ;;
esac

if ! output=$(vendor/bin/phpstan analyse --no-progress --error-format=raw --memory-limit=1G "$file" 2>&1); then
    echo "PHPStan found errors in $relative. Fix the cause; do not suppress them:" >&2
    echo "$output" >&2
    exit 2
fi
