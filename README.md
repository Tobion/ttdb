# TTDB Zürich

Results service for the table tennis company sports league (SFFS Tischtennis Region Zürich):
fixtures, match reports, standings, team cup, players and classifications.

- Help (German): [docs/hilfe.md](docs/hilfe.md) – what the app offers and the user guides
- Specification: [SPEC.md](SPEC.md)
- Implementation plan: [PLAN.md](PLAN.md)

## Development

Requirements: Docker with Compose (PHP runs only inside the container).

```sh
make up        # build and start FrankenPHP (web server + PHP), PostgreSQL 19, Mailpit, Adminer
make install   # composer install (first run)
make db        # create/migrate the dev database
make fixtures  # reset the dev database and load fake development data
```

- App: http://localhost:8080
- Mailpit (outgoing mail, e.g. login links): http://localhost:8025
- Adminer (database UI): http://localhost:8081/?pgsql=database&username=app&db=app – password `app`
  (the link preselects PostgreSQL; on the plain login page choose system "PostgreSQL", server `database`)

Login is passwordless: enter an address on `/login` and open the link from Mailpit. The dev fixtures
contain `tk@example.com` (TK) and `club-admin-1@example.com` … `club-admin-10@example.com` (club admins).
Create further accounts with `bin/console app:user:create <email> <first-name> <last-name> [--tk] [--club=<slug>]`.

Without `make`, use the commands from the `Makefile`, e.g.
`docker compose exec php vendor/bin/phpunit`.

```sh
make test      # PHPUnit (unit, integration, functional) against PostgreSQL
make test-parallel  # the same tests in parallel parts, faster
make qa        # Mago format/lint/analyze (PHP + Twig), Symfony linters, Doctrine mapping
make fix       # auto-format and apply safe lint fixes
```

CI (GitHub Actions) runs the same checks on every pull request.

## Production

Infomaniak VPS with Docker Compose (`compose.prod.yaml`): FrankenPHP with automatic HTTPS, PostgreSQL,
nightly encrypted backups. Server setup, deployment (`docker/deploy.sh`), backups and restore:
[docs/operations.md](docs/operations.md).

## Guides

German user guides, shown in the app from the same files – all of them publicly under «Hilfe» (`/help`,
linked in the footer):

- [docs/hilfe.md](docs/hilfe.md) – the overview: features, source code on GitHub, differences to click-tt, links to
  the guides (`/help`).
- [docs/tk-anleitung.md](docs/tk-anleitung.md) – for the TK: a season from setup to corrections
  (administration, menu «Anleitung»).
- [docs/club-admin-anleitung.md](docs/club-admin-anleitung.md) – for club admins: login, players, teams,
  tournaments, venues, club profile (club administration, tab «Anleitung»).
- [docs/resultate-anleitung.md](docs/resultate-anleitung.md) – for captains and players: entering results,
  live and offline, from a photo, several people at once in tournament groups.
- [docs/kalender.md](docs/kalender.md) – subscribing to the team and club calendars.

Links are written so they work on GitHub too: screenshots as `../assets/guide/….png`, other guides as
`resultate-anleitung.md`, app pages as `https://matchblatt.online/…` – the app turns them into its asset,
`/help/…` and own URLs (`GuideReader`).

Screenshots (`assets/guide/`, one per feature) are regenerated with `make screenshots` (a single one: `make screenshots only=match-dates`) against the running
dev stack with the dev fixtures (Playwright in Docker, logs in via the Mailpit login link; on demand only,
not in CI). After UI changes, rerun it and check the images before committing.
