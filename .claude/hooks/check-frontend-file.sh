#!/usr/bin/env bash
# shellcheck source-path=SCRIPTDIR
# PostToolUse (Write|Edit): format the edited TS/TSX file, then lint it with the project's rules
# (frontend architecture, size limits, oxlint). Exit 2 sends the errors back to Claude so it fixes them right away.
# When this checkout cannot run vp (see tooling.sh), the edit goes through and Claude is told once why.

hooks=$(cd "$(dirname "$0")" && pwd)
input=$(cat)
file=$(echo "$input" | jq -r '.tool_response.filePath // .tool_input.file_path // empty')
session=$(echo "$input" | jq -r '.session_id // empty')

case "$file" in
    *.ts|*.tsx) ;;
    *) exit 0 ;;
esac

[ -f "$file" ] || exit 0

# The checkout that owns the file: a worktree is not $CLAUDE_PROJECT_DIR, and its code must be checked with its own config.
root=$(git -C "$(dirname "$file")" rev-parse --show-toplevel 2>/dev/null || echo "$CLAUDE_PROJECT_DIR")
cd "$root" || exit 0
# A file of another repository (humetria-app, opened in the same session) follows that repository's own tools.
[ -f frontend-architecture.ts ] || exit 0

. "$hooks/tooling.sh"

if missing=$(frontend_tools_missing) && [ -n "$missing" ]; then
    notice_once PostToolUse "$session" "vp fmt y vp lint no revisaron los TS/TSX que editas en $root: $missing. No es un error del código."
    exit 0
fi

node_modules/.bin/vp fmt "$file" >/dev/null 2>&1

relative=${file#"$root"/}
if ! output=$(node_modules/.bin/vp lint "$file" 2>&1); then
    echo "vp lint found problems in $relative. Fix the cause (split the component, move logic to hooks/lib); do not loosen the rules:" >&2
    echo "$output" >&2
    exit 2
fi
