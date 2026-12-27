# Operations: production server

Production runs on an **Infomaniak VPS Lite** (SPEC §6) with Docker Compose: `compose.prod.yaml`
starts FrankenPHP (web server + PHP, HTTPS via Let's Encrypt) and PostgreSQL; a `backup` service runs
nightly. Optionally a public test instance runs next to it ("Test instance" below). Everything below is
done once when setting up the server, except "Deploying an update".

## 1. Server

1. Order a VPS Lite (2 vCPU, 4 GB RAM, 60 GB) with **Debian** (current stable), add your SSH public key.
2. In the Infomaniak manager, firewall of the VPS: allow **22/tcp** (SSH; if possible only from your
   IP), **80/tcp**, **443/tcp** and **443/udp** (HTTP/3). Everything else closed.
3. Log in with SSH. Infomaniak's Debian image logs you in as a regular user with sudo rights (e.g.
   `debian`), not as root: use this user as the admin user and prefix the commands below with `sudo`
   (the image grants it sudo without password – `sudo -v` may still ask for one, `sudo -i` opens a root
   shell; then leave out `sudo` and name the user explicitly, e.g. `usermod -aG docker debian`).
   Check that root and password logins are off (cloud images usually have both already):

   ```sh
   whoami && sudo true && echo "sudo works"
   sudo grep -iE '^(PermitRootLogin|PasswordAuthentication)' /etc/ssh/sshd_config /etc/ssh/sshd_config.d/*.conf
   # wanted: PermitRootLogin no, PasswordAuthentication no – if not, set them, then: sudo systemctl restart ssh
   # (keep the current session open and test the login in a second terminal)
   ```

   Locally, an SSH alias saves typing host and user (`<server>` in the commands below), in `~/.ssh/config`:

   ```
   Host <server>
       HostName <domain>
       User debian
   ```

4. **Automatic security updates** (incl. a reboot at night when the kernel requires it):

   ```sh
   sudo apt install unattended-upgrades
   sudo dpkg-reconfigure -plow unattended-upgrades
   ```

   Own settings in a separate file (package updates leave it alone): reboot at night when needed, and
   updates for Docker from its own repository too. The containers restart by themselves after a reboot
   (`restart: unless-stopped`).

   ```sh
   sudo tee /etc/apt/apt.conf.d/52unattended-upgrades-local > /dev/null <<'EOF'
   Unattended-Upgrade::Automatic-Reboot "true";
   Unattended-Upgrade::Automatic-Reboot-Time "04:30";
   Unattended-Upgrade::Origins-Pattern { "origin=Docker"; };
   EOF
   ```

5. **Docker**: install Docker Engine with the Compose plugin from Docker's apt repository
   (https://docs.docker.com/engine/install/debian/) and add the admin user to the `docker` group
   (`sudo usermod -aG docker $USER`, then log out and in again).
   Check: `docker run --rm hello-world`, and
   `sudo unattended-upgrade --dry-run --debug 2>&1 | grep -iE "allowed origins|docker"` lists `origin=Docker`.

## 2. Domain and mail

- DNS of the domain: **A** (and **AAAA**) record to the VPS's IP. Caddy requests the certificate on the
  first start – the record must already point to the server.
- Create a mailbox for the sender, e.g. `noreply@<domain>` (Infomaniak Mail); the app sends through it
  on **port 587** (outbound port 25 is blocked on the VPS). Set up SPF, DKIM and DMARC for the domain as
  described by the mail provider, otherwise login links end up as spam.

## 3. Backups storage and monitoring

- Order S3-compatible Swiss storage for the backups (e.g. Infomaniak Swiss Backup, S3 access), create a
  bucket and access keys.
- Optional but recommended: a check at a dead man's switch service (e.g. healthchecks.io, period 1 day,
  grace 2 hours): it emails when a nightly backup fails or does not run. Plus an uptime monitor for the
  site (e.g. the same service or UptimeRobot) that emails when the site is down.

## 4. Application

The repository is public: the server clones and pulls over HTTPS without credentials.

```sh
sudo mkdir -p /opt/ttdb && sudo chown "$USER": /opt/ttdb
git clone https://github.com/Tobion/ttdb.git /opt/ttdb && cd /opt/ttdb
cp docker/prod.env.dist prod.env && chmod 600 prod.env
# Fill in prod.env: domain, APP_SECRET (openssl rand -hex 32), database password (twice), mail,
# Claude key (optional), restic repository/password/keys, ping URL.
./docker/deploy.sh
docker compose -f compose.prod.yaml exec php bin/console app:user:create <email> <first-name> <last-name> --tk
```

**Keep a copy of `prod.env` (above all `RESTIC_PASSWORD`) in a password manager** – without the restic
password the backups cannot be read.

Then open `https://<domain>`, log in with the TK account and set up the season.

## 5. Nightly backup

```sh
sudo cp docker/systemd/ttdb-backup.service docker/systemd/ttdb-backup.timer /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now ttdb-backup.timer
docker compose -f compose.prod.yaml run --rm backup restic init   # once: creates bucket and repository
sudo systemctl start ttdb-backup.service    # first run now
journalctl -u ttdb-backup.service           # output of the runs
```

Each run stores the database dump and the uploads (club logos, scoresheet photos) as an encrypted
restic snapshot, reads the database dump back and compares it, and checks the repository's structure (on
Sundays also a sample of all stored data). About once a month the old snapshots are thinned out (14 daily,
8 weekly and 23 monthly ones stay) – before the backup and only if the last one is at least 12 hours old:
the storage's file listing can lag behind, and a prune that doesn't see a new snapshot deletes its data.
**Never run `restic prune` or `forget --prune` by hand shortly after a backup.**

### If the check reports errors

"tree … not found in repository" means that one or more snapshots are damaged; the others can still be
restored. Don't prune. Find the damaged ones, remove them and make a new backup:

```sh
R='docker compose -f compose.prod.yaml run --rm backup restic'
$R cat snapshot <id>      # shows its "tree"; compare it with the one in the error, the newest first
$R forget <id>            # removes only this snapshot (no --prune)
docker compose -f compose.prod.yaml run --rm backup   # new backup, read back and checked
```

## Importing the old seasons (PLAN M16)

The import needs the MariaDB driver of the development image: it runs locally into a separate, empty
database (`prod_import`; the dev database stays untouched), the result goes to the server as a database
dump. This replaces the server's whole database – only while the server has no data of its own yet
(the final import of 2026/27 after the season then goes through a copy of the server's database).

Locally:

```sh
make legacy-load        # the old dumps in MariaDB (once; later only start it:
                        #   docker compose --profile legacy up -d --wait legacy-database):
                        #   ttsfs<yy><yy>.sql → legacy_<yy><yy> (Zürich), bern<yy><yy>.sql → legacy_be<yy><yy>
I='docker compose exec -T -e DATABASE_URL=postgresql://app:app@database:5432/prod_import?serverVersion=19&charset=utf8 php bin/console'
$I doctrine:database:drop --force --if-exists
$I doctrine:database:create
$I doctrine:migrations:migrate --no-interaction
# Zürich (region "zh", created by the migrations): all seasons, oldest first (2007/08 is lost) – a later
# season updates clubs and persons, so importing an older one afterwards would bring back old names.
for year in 2006 $(seq 2008 2026); do $I app:legacy:import $year --no-interaction || break; done
# Bern (PLAN M16b): its region first, then its seasons, oldest first (2019/20 is missing).
$I app:region:create be 'SFFS Tischtennis Region Bern' Bern
for year in 2013 2014 2015 2016 2017 2018 2020 2021; do $I app:legacy:import $year --region=be --no-interaction || break; done
# The import recalculates the Elo ratings of all regions together (PLAN M17, M18b), so the dump contains the
# warmed-up history. Freeze the finished seasons (their classifications stay) only after all regions are
# imported – games before a freeze are never rated again: Zürich up to 2025/26 (2026/27 only after its final
# import), Bern all (its seasons end before Zürich's freeze, so this only marks them closed).
$I app:rating:close zh-2025-26 --freeze-only
$I app:rating:close be-2021-22 --freeze-only
docker compose exec -T database pg_dump -U app -Fc prod_import > var/prod-import.dump
scp var/prod-import.dump <server>:/tmp/
```

On the server (`/opt/ttdb`):

```sh
sudo systemctl start ttdb-backup.service      # safety backup first
docker compose -f compose.prod.yaml stop php
docker compose -f compose.prod.yaml exec -T database \
    pg_restore -U app -d app --clean --if-exists --no-owner --exit-on-error < /tmp/prod-import.dump
docker compose -f compose.prod.yaml start php
docker compose -f compose.prod.yaml exec php bin/console doctrine:migrations:migrate --no-interaction
docker compose -f compose.prod.yaml exec php bin/console app:user:create <email> <first-name> <last-name> --tk
rm /tmp/prod-import.dump                      # and locally: rm var/prod-import.dump
```

Then log in and check the pages. The import makes the newest imported season of a region current if it is
not over yet (Zürich 2026/27; Bern has no current season; a season created in the app stays current) and
created club admin accounts for the running season's responsible persons (no email sent).

**Before the club admins get their login links**, set the deadlines of the running season (Admin →
Saisons): the import sets none, and without them clubs could still register and change teams until the
season ends. Meldeschluss = the season's real deadline (or any past day: no new teams), Nachmeldeschluss =
until when clubs may still register players (WR Art. 27 Abs. 3: 31 January).

## Deploying an update

```sh
cd /opt/ttdb && ./docker/deploy.sh
```

Takes a backup, pulls the checked-out branch (normally `main`), builds the image, runs the database
migrations and restarts the app (a few seconds of downtime).

To try a branch before it is merged, preferably use the test instance (below). On production, check it
out once and deploy as usual; back to `main` the same way:

```sh
cd /opt/ttdb && git fetch origin && git switch <branch> && ./docker/deploy.sh
git switch main && ./docker/deploy.sh
```

Migrations of a branch that are not on `main` stay in the database – switching back to `main` needs a
restore of the backup taken before (or a server that can be wiped).

**Once, with the first deploy of the Elo rating (PLAN M17)** on a server that already has its data: the
migration creates empty rating tables; calculate the history right away (otherwise it is filled in with
the next saved result) and, optionally, freeze the finished seasons so a saved result replays only the
running one (2026/27 only after its final import):

```sh
docker compose -f compose.prod.yaml exec php bin/console app:rating:recalculate
docker compose -f compose.prod.yaml exec php bin/console app:rating:close zh-2025-26 --freeze-only
```

A frozen season no longer changes ratings, also when it is imported again.

## Restoring a backup

```sh
cd /opt/ttdb
docker compose -f compose.prod.yaml run --rm backup restic snapshots     # list
docker compose -f compose.prod.yaml stop php
docker compose -f compose.prod.yaml run --rm backup restore.sh latest --yes   # or a snapshot id
docker compose -f compose.prod.yaml start php
```

On a new server: steps 1–4 with the same `prod.env`, but instead of the first `deploy.sh` start only
the database (`docker compose -f compose.prod.yaml up -d database`), run the restore, then
`./docker/deploy.sh`. **Test a restore** on a second VPS or locally once after go-live and then about
once a year.

## Test instance

A public test site (e.g. `test.<domain>`) on the same server, for trying out a branch or rehearsing a
season setup with the TK. It has its own checkout (`/opt/ttdb-test`), settings (`test.env`), uploads and
image (`compose.test.yaml`), but **no database container of its own**: its database `app_test` lives in
production's PostgreSQL. It has no ports of its own either: production's Caddy gets the certificate for
the test domain and proxies it to the test container over the Docker network `ttdb-shared`. Every page
shows a "Testumgebung" banner and search engines are told not to index it. It is not backed up.

Consequences: production must be running for the test site to work, and a restart or upgrade of
PostgreSQL affects both. A slow query on the test site slows production down too.

**Data:** a copy of production's data, renewed on the 1st of each month ("Monthly reset" below): changes
made on the test site last until then. The persons' emails, phone numbers and addresses are removed from the
copy and its audit log is emptied (the recorded changes contain such data); accounts stay as in production, so everyone logs in with their production
account (login links come from the test site's sender "(Test)"). Club logos are copied, scoresheet photos
are not.

Set up once:

1. DNS: an **A** (and **AAAA**) record for `test.<domain>` pointing to the server.
2. Database and role in production's PostgreSQL – `app_test` is not a superuser and may not connect to
   production's database:

   ```sh
   cd /opt/ttdb
   docker compose -f compose.prod.yaml exec database psql -U app -d app
   ```
   ```sql
   CREATE ROLE app_test LOGIN PASSWORD '<password>';   -- e.g. openssl rand -hex 24
   CREATE DATABASE app_test OWNER app_test;
   REVOKE CONNECT ON DATABASE app FROM PUBLIC;
   ```

3. Production's Caddy also serves the test domain: in `/opt/ttdb/prod.env` uncomment and fill in
   `CADDY_EXTRA_SITE=test-site` and `TEST_SITE_NAME=test.<domain>`, then `./docker/deploy.sh` (or, if
   the image is current, `docker compose -f compose.prod.yaml up -d php`). Until the test instance runs,
   the test domain answers 502.
4. The test instance:

   ```sh
   sudo mkdir -p /opt/ttdb-test && sudo chown "$USER": /opt/ttdb-test
   git clone https://github.com/Tobion/ttdb.git /opt/ttdb-test && cd /opt/ttdb-test
   cp docker/test.env.dist test.env && chmod 600 test.env
   # Fill in test.env: domain, its own APP_SECRET, app_test's password, mail (same mailbox, sender "(Test)").
   ./docker/deploy.sh
   ```

5. The monthly reset (copies production's data right away with the first run):

   ```sh
   sudo cp docker/systemd/ttdb-test-reset.service docker/systemd/ttdb-test-reset.timer /etc/systemd/system/
   sudo systemctl daemon-reload && sudo systemctl enable --now ttdb-test-reset.timer
   sudo systemctl start ttdb-test-reset.service     # first copy now
   ```

`./docker/deploy.sh` notices the test checkout (`test.env` instead of `prod.env`): it builds, migrates and
restarts only the test instance, without a backup. To try a branch: `git switch <branch>` in
`/opt/ttdb-test`, then `./docker/deploy.sh` – production stays on `main`.

### Monthly reset to production's data

`docker/test-reset.sh`, run by the systemd timer `ttdb-test-reset.timer` on the 1st of each month at 05:15
(after the nightly backup; if the server was off, after the next boot): stops the test site, replaces
`app_test` with a copy of production's database, runs the test instance's migrations (its branch may be
ahead of `main`), removes the contact data and empties the audit log (`app:test-site:scrub-contact-data`, refuses to
run outside the test instance), copies the club logos and starts the test site again – a few minutes of 502. If a step fails,
the test site stays down instead of showing a copy that is not cleaned yet: check the log, then run the
reset again.

```sh
systemctl list-timers ttdb-test-reset.timer          # next and last run
sudo systemctl start ttdb-test-reset.service         # reset now (waits until done)
journalctl -u ttdb-test-reset.service -n 50          # output of the last runs
sudo systemctl disable --now ttdb-test-reset.timer   # no more monthly resets (e.g. during a rehearsal)
sudo systemctl enable --now ttdb-test-reset.timer    # monthly resets again
```

Disabling the timer keeps the test data as it is; a manual `start` still works while it is disabled. After
changing the unit files in the repository, copy them again (step 5) and run `sudo systemctl daemon-reload`.

Starting over with an empty database instead (in `/opt/ttdb`; disable the timer first, or the next reset
brings production's data back):

```sh
docker compose -f /opt/ttdb-test/compose.test.yaml stop php
docker compose -f compose.prod.yaml exec database psql -U app -d app \
    -c 'DROP DATABASE app_test' -c 'CREATE DATABASE app_test OWNER app_test'
cd /opt/ttdb-test && ./docker/deploy.sh   # migrations create the tables again; then app:user:create
```

Removing it: `sudo systemctl disable --now ttdb-test-reset.timer` and delete the two unit files from
`/etc/systemd/system/`, `docker compose -f compose.test.yaml down -v` in `/opt/ttdb-test`, comment out the
two lines in `prod.env` again and restart production's `php`, then `DROP DATABASE app_test; DROP ROLE app_test;`.

## Result reminders

Two days after a league or cup match or a tournament group with nothing entered, the home team's captain (without
a captain: the home team's players) or the group leader gets one reminder e-mail (SPEC §2.2). Daily at 09:00:

```sh
sudo cp docker/systemd/ttdb-reminders.service docker/systemd/ttdb-reminders.timer /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now ttdb-reminders.timer
docker compose -f compose.prod.yaml exec php bin/console app:reminders:send --dry-run   # what is due now
journalctl -u ttdb-reminders.service        # output of the runs (who was reminded)
```

Only matches and groups dated two to four days ago are reminded (catching up runs missed while the
server was down), never older ones. The command refuses to run on the test instance. Overdue results (more than
48 hours) are listed on the admin dashboard with their reminder status.

## Error emails

Application errors are emailed to the addresses in `ERROR_MAIL_TO` in `prod.env` (comma-separated, e.g.
`developer@example.ch,tk@example.ch`; empty = no emails). Each email contains the error and the log
messages of the request leading up to it; the same error is sent at most once per hour. Changing the
list: edit `prod.env`, then `docker compose -f compose.prod.yaml up -d php`.

## Everyday commands

```sh
docker compose -f compose.prod.yaml ps                  # state
docker compose -f compose.prod.yaml logs -f php         # app and web server log (JSON)
docker compose -f compose.prod.yaml logs php | grep '"channel":"csp"'   # CSP violation reports
docker compose -f compose.prod.yaml exec php bin/console <command>
```

The Content Security Policy is report-only for now (`config/packages/nelmio_security.yaml`): once the
`csp` log shows no reports caused by the app itself for a few weeks, move the directives from `report`
to `enforce`.
