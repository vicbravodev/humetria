#!/usr/bin/env bash
# Tells one Dokploy service (staging or production) to pull its images again and restart, and fails when Dokploy did not
# deploy. Used by deploy.yml (staging) and promote.yml (production, and again for the rollback).
#
# Usage: scripts/deploy/redeploy.sh <webhook url> <commit> <staging|production>
#
# Dokploy ignores an empty POST («Branch Not Match», 301, which curl -f lets pass): it wants a GitHub push to its branch.
# Each service watches one path no commit ever touches (Watch Paths `.deploy/staging` or `.deploy/production`), so the
# pushes of Dokploy's GitHub App deploy nothing by themselves; this call says that path changed (docs/operations/staging.md).
set -euo pipefail

webhook=$1
commit=$2
environment=$3

if ! [[ $environment =~ ^(staging|production)$ ]]; then
    echo "The environment must be staging or production, not «$environment»." >&2
    exit 1
fi

response=$(curl -sS -X POST "$webhook" -H 'Content-Type: application/json' -H 'X-GitHub-Event: push' \
    -d "{\"ref\":\"refs/heads/main\",\"head_commit\":{\"id\":\"$commit\",\"message\":\"deploy\"},\"commits\":[{\"modified\":[\".deploy/$environment\"]}],\"repository\":{\"full_name\":\"$GITHUB_REPOSITORY\"}}")
echo "$response"
echo "$response" | grep -q 'Compose deployed successfully'
