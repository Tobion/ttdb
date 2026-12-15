#!/bin/sh
# Resets the test instance to a copy of production's data (docs/operations.md, "Test instance"): monthly by
# the systemd timer ttdb-test-reset.timer, manually with `sudo systemctl start ttdb-test-reset.service`.
# The persons' emails, phone numbers and addresses are removed from the copy and its audit log is emptied;
# accounts stay as in production.
# Club logos are copied too, scoresheet photos are not.
#
# Runs in the test instance's checkout (/opt/ttdb-test); production's checkout: PROD_DIR (default /opt/ttdb).
# The test site stays down (502) until the copy is cleaned: if a step fails, it is not started again – run
# the reset once more.
set -eu

cd "$(dirname "$0")/.."

if [ ! -f test.env ]; then
    echo "Not the test instance's checkout (no test.env)." >&2
    exit 1
fi

# One reset at a time (e.g. the timer and a manual run).
exec 9< "$0"
if ! flock -n 9; then
    echo "A reset is already running." >&2
    exit 1
fi

prod="docker compose -f ${PROD_DIR:-/opt/ttdb}/compose.prod.yaml"
test="docker compose -f compose.test.yaml"

echo "Stopping the test site..."
$test stop php

echo "Copying production's database..."
$prod exec -T database psql -v ON_ERROR_STOP=1 -U app -d app \
    -c 'DROP DATABASE IF EXISTS app_test WITH (FORCE)' \
    -c 'CREATE DATABASE app_test OWNER app_test'
$prod exec -T database bash -o pipefail -c \
    'pg_dump -U app -Fc app | pg_restore -U app_test -d app_test --no-owner --no-privileges --exit-on-error'

echo "Migrating to the test instance's code, removing contact data and the audit log..."
$test run --rm php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
$test run --rm php bin/console app:test-site:scrub-contact-data

echo "Copying the club logos..."
$prod exec -T php tar -C /app/public/uploads -cf - . \
    | $test run --rm -T php sh -c 'find /app/public/uploads -mindepth 1 -delete && tar -C /app/public/uploads -xf -'

echo "Starting the test site..."
$test up -d php

echo "Test instance reset to production's data of $(date '+%Y-%m-%d %H:%M')."
