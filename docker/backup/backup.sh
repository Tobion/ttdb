#!/bin/sh
# Nightly backup: database dump + uploads (club logos, scoresheet photos) as one restic snapshot,
# read back and compared; old snapshots thinned out about once a month; the repository checked on every run.
#
# Order matters: the storage's file listing can lag behind (OpenStack Swift). A prune that doesn't see the snapshot
# written just before deletes its data (happened on 2026-12-27). So pruning comes before the backup and only when the
# last one is at least 12 hours old, going by the server's own clock files in /state, not by the listing.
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

if [ -n "$(find /state/last-prune -mmin +43200 2> /dev/null)" ] && [ -n "$(find /state/last-backup -mmin +720 2> /dev/null)" ]; then
    # 23 monthly snapshots and up to a month until the next prune: 24 months, as the privacy statement says.
    restic forget --host ttdb --keep-daily 14 --keep-weekly 8 --keep-monthly 23 --prune
    touch /state/last-prune
fi

# Before the upload: a run that fails afterwards also counts as a recent write.
touch /state/last-backup
[ -e /state/last-prune ] || touch /state/last-prune

restic backup --host ttdb --tag nightly /backup/database.dump /data/uploads /data/storage > /tmp/backup.log || {
    cat /tmp/backup.log
    exit 1
}
cat /tmp/backup.log
snapshot=$(sed -n 's/^snapshot \([0-9a-f]*\) saved$/\1/p' /tmp/backup.log)

# Read the dump back from the storage and compare it; again later if the snapshot is not listed yet.
attempt=1
until restic dump "$snapshot" /backup/database.dump | cmp - /backup/database.dump; do
    if [ "$attempt" -ge 5 ]; then
        echo "The database dump of snapshot $snapshot could not be read back." >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    sleep 15
done
echo "Snapshot $snapshot: database dump read back, identical."
rm -f /backup/database.dump

# The structure on every run, on Sundays also a sample of the data.
if [ "$(date +%u)" = 7 ]; then
    restic check --read-data-subset=10%
else
    restic check
fi

trap - EXIT
ping ''
echo "Backup done."
