#!/bin/sh
# Deploys the current main branch on the server (docs/operations.md): backup, new image, migrations,
# restart. Run from the checkout, e.g. /opt/ttdb: ./docker/deploy.sh
set -eu

cd "$(dirname "$0")/.."
compose="docker compose -f compose.prod.yaml"

git pull --ff-only

# Safety net before migrations change the schema (only once the app runs, not on the first deploy).
if [ -n "$($compose ps --quiet database)" ]; then
    $compose run --rm backup
fi

$compose --profile tools build php backup
$compose up -d --wait database
$compose run --rm --no-deps php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
$compose up -d --remove-orphans php

# Old images would fill the disk over time.
docker image prune -f > /dev/null

echo "Deployed $(git rev-parse --short HEAD)."
