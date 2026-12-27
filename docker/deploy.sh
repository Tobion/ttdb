#!/bin/sh
# Deploys the checked-out branch on the server (docs/operations.md): backup, new image, migrations,
# restart. Run from the checkout, e.g. /opt/ttdb: ./docker/deploy.sh
# In the test instance's checkout (it has test.env instead of prod.env, docs/operations.md "Test
# instance") it deploys that: no backup, and no database of its own (it uses production's).
set -eu

cd "$(dirname "$0")/.."

if [ -f test.env ] && [ ! -f prod.env ]; then
    compose="docker compose -f compose.test.yaml"

    git pull --ff-only
    $compose build php
    $compose run --rm php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    $compose up -d --remove-orphans php
else
    compose="docker compose -f compose.prod.yaml"

    git pull --ff-only

    # Safety net before migrations change the schema (only once the app runs, not on the first deploy).
    if [ -n "$($compose ps --quiet database)" ]; then
        $compose build backup
        $compose run --rm backup
    fi

    $compose --profile tools build php backup
    $compose up -d --wait database
    $compose run --rm --no-deps php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    $compose up -d --remove-orphans php
fi

# Old images would fill the disk over time.
docker image prune -f > /dev/null

echo "Deployed $(git rev-parse --short HEAD)."
