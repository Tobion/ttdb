#!/bin/sh
# Nightly backup: database dump + uploads (club logos, scoresheet photos) as one restic snapshot,
# old snapshots thinned out, a sample of the stored data verified on Sundays.
# Run: docker compose -f compose.prod.yaml run --rm backup
set -eu

export PGHOST=database PGUSER="$POSTGRES_USER" PGPASSWORD="$POSTGRES_PASSWORD" PGDATABASE="$POSTGRES_DB"

# Optional dead man's switch (e.g. healthchecks.io): alerts when a run fails or does not happen.
ping() {
    if [ -n "${BACKUP_PING_URL:-}" ]; then
        curl -fsS -m 10 --retry 3 "${BACKUP_PING_URL}$1" > /dev/null || true
    fi
}
trap 'ping /fail' EXIT
ping /start

# Fixed path: restic stores absolute paths, restore.sh expects the dump there.
mkdir -p /backup
pg_dump --format=custom --file=/backup/database.dump

# The (encrypted) repository is created once during setup (`restic init`, docs/operations.md); errors
# (keys, bucket, connection) are shown and end the run.
restic cat config > /dev/null

restic backup --host ttdb --tag nightly /backup/database.dump /data/uploads /data/storage
rm -f /backup/database.dump

restic forget --host ttdb --keep-daily 14 --keep-weekly 8 --keep-monthly 24 --prune

if [ "$(date +%u)" = 7 ]; then
    restic check --read-data-subset=10%
fi

trap - EXIT
ping ''
echo "Backup done."
