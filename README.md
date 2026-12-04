# TTDB Zürich

Results service for the table tennis company sports league (SFFS Tischtennis Region Zürich):
fixtures, match reports, standings, team cup, players and classifications.

- Specification: [SPEC.md](SPEC.md)
- Implementation plan: [PLAN.md](PLAN.md)

## Development

Requirements: Docker with Compose (PHP runs only inside the container).

```sh
make up        # build and start php-fpm, nginx, PostgreSQL 19, Mailpit
make install   # composer install (first run)
make db        # create/migrate the dev database
make fixtures  # reset the dev database and load fake development data
```

- App: http://localhost:8080
- Mailpit (outgoing mail, e.g. login links): http://localhost:8025

Without `make`, use the commands from the `Makefile`, e.g.
`docker compose exec php vendor/bin/phpunit`.

```sh
make test      # PHPUnit (unit, integration, functional) against PostgreSQL
make qa        # Mago format/lint/analyze (PHP + Twig), Symfony linters, Doctrine mapping
make fix       # auto-format and apply safe lint fixes
```

CI (GitHub Actions) runs the same checks on every pull request.
