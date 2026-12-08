#!/bin/sh
# Restores a backup snapshot: database (replaces all data) and uploads.
# Stop the app first: docker compose -f compose.prod.yaml stop php
# Run: docker compose -f compose.prod.yaml run --rm backup restore.sh [snapshot-id|latest] --yes
# List snapshots: docker compose -f compose.prod.yaml run --rm backup restic snapshots
set -eu

snapshot=${1:-latest}

if [ "${2:-}" != "--yes" ]; then
    echo "This replaces the database and the uploads with snapshot '$snapshot'."
    echo "Repeat with --yes as the second argument to proceed."
    exit 1
fi

export PGHOST=database PGUSER="$POSTGRES_USER" PGPASSWORD="$POSTGRES_PASSWORD" PGDATABASE="$POSTGRES_DB"

work=$(mktemp -d)
restic restore "$snapshot" --host ttdb --target "$work"

pg_restore --clean --if-exists --no-owner --exit-on-error --dbname="$PGDATABASE" "$work/backup/database.dump"

for dir in uploads storage; do
    find "/data/$dir" -mindepth 1 -delete
    if [ -d "$work/data/$dir" ]; then
        cp -a "$work/data/$dir/." "/data/$dir/"
    fi
done

rm -rf "$work"
echo "Restored snapshot '$snapshot'. Start the app again: docker compose -f compose.prod.yaml start php"
