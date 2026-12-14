#!/usr/bin/env bash
# Makes a fresh git worktree ready to test: .env from the main checkout (PostHog neutral, see worktree-env.sh), PHP and JS dependencies, built assets.
# The test database needs no step: tests/bootstrap.php creates this worktree's own on first run.
#
# Usage: composer worktree:setup
set -euo pipefail

# Not `git worktree list | awk … exit`: awk quits early and, under pipefail, git's SIGPIPE (141) aborted the script.
main=$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")

[ -f .env ] || scripts/worktree-env.sh "$main/.env" .env
composer install --no-interaction
npm ci
# The build fetches its fonts from fonts.bunny.net. In a cloud session whose network does not allow that host the setup
# keeps going without built assets, and says so: the tests that render the app layout need them.
if [ "${CLAUDE_CODE_REMOTE:-}" = "true" ]; then
    npm run build || echo "npm run build failed (does this environment's network allow fonts.bunny.net?): tests that render pages need the built assets."
else
    npm run build
fi
echo "Ready. Tests run against their own database; 'composer worktree:prune' lists the ones left by removed worktrees."
