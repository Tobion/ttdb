# Backups (SPEC §6): pg_dump of the same major version as the database, restic for encrypted,
# deduplicated snapshots in Swiss storage (S3-compatible, e.g. Infomaniak Swiss Backup).
FROM postgres:19

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl restic \
    && rm -rf /var/lib/apt/lists/*

COPY --chmod=755 backup.sh restore.sh /usr/local/bin/

ENTRYPOINT []
CMD ["backup.sh"]
