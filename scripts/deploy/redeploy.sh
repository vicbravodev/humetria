#!/usr/bin/env bash
# Tells one Dokploy service (staging or production) to pull its images again and restart, and fails when Dokploy did not
# deploy. Used by deploy.yml (staging) and promote.yml (production, and again for the rollback).
#
# Usage: scripts/deploy/redeploy.sh <webhook url> <commit>
#
# Dokploy ignores an empty POST («Branch Not Match», 301, which curl -f lets pass): it wants a GitHub push to its branch.
set -euo pipefail

webhook=$1
commit=$2

response=$(curl -sS -X POST "$webhook" -H 'Content-Type: application/json' -H 'X-GitHub-Event: push' \
    -d "{\"ref\":\"refs/heads/main\",\"head_commit\":{\"id\":\"$commit\",\"message\":\"deploy\"},\"repository\":{\"full_name\":\"$GITHUB_REPOSITORY\"}}")
echo "$response"
echo "$response" | grep -q 'Compose deployed successfully'
