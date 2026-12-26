# AGENTS.md

## This project

Results service for SFFS Tischtennis Region Zürich (Firmensport). Read before working:

- `SPEC.md` – agreed specification (domain rules, data model, roles, URLs). Rules come from
  `docs/wettspielreglement-2019.pdf`; the league match report layout from (local, git-ignored)
  `reference/Match report example STT.pdf`.
- `PLAN.md` – implementation milestones (M0–M12) and code layout.

Project conventions (in addition to the Symfony ones below):

- Stack: PHP 8.6, Symfony 8.2, PostgreSQL 19, Doctrine ORM (writes) + DBAL read models (`src/Query`).
- All logic lives in `src/Domain/<Subdomain>/`. **No generic `Service` namespace** – put a class in
  the domain it serves or create a new purpose-named domain.
- **URL paths are English**, UI text is German (`translations/messages.de.yaml`, locale `de_CH`).
  Never start a route with a wildcard segment: use a static prefix (`/season/{season}/…`).
- Primary keys are UUIDv7; seasons and clubs additionally have slugs (teams don't: their pages go by id).
- Dev/test data must be fake – never copy personal data from the legacy site.
- Entities: `final`, UUIDv7 id set in the constructor, properties `public private(set)`, changes only
  through intention-revealing methods (`rename()`, `confirm…()`); invariants are checked there and,
  where possible, by DB constraints (CHECKs/unique indexes added by hand to the generated migration).
  Mark entities `#[Auditable]` to record changes in `audit_log`.
- Authorization: voters in `src/Security/Voter` (`ClubVoter::MANAGE` for club data,
  `ContactDataVoter::VIEW` for phones/emails/addresses – use `is_granted()` in Twig/controllers).
- Admin (`/admin`, EasyAdmin 5): read `vendor/easycorp/easyadmin-bundle/skills/easyadmin/SKILL.md`
  before changing it (the 5.x API differs from 4.x). CRUD controllers that create/edit entities extend
  `DtoCrudController`: the form binds a DTO from `src/Form/Admin`, the controller applies it via entity
  methods or domain services. Labels are keys of the `admin` translation domain.
- Schema changes: `bin/console doctrine:migrations:diff`, then review/extend the generated migration.
- Tests touching the database carry Foundry's `#[ResetDatabase]` attribute (the Foundry PHPUnit extension
  in `phpunit.dist.xml` replaces the deprecated traits; DAMA wraps each test in a rolled-back transaction). Dev data: `make fixtures` (`src/Story/AppStory.php`).

## Symfony basics

This is a Symfony project. Check `composer.json` for the exact Symfony/PHP version
in use, and read `symfony.lock` to see which recipes ran. Don't assume Doctrine,
Twig, API Platform, Messenger, or Lock are installed unless one of those says so.

## Ask before generating

If the task doesn't specify, ask rather than guess:

- Persistence: Doctrine ORM, Doctrine ODM, or none?
- Interface: server-rendered (Twig), API (Serializer, maybe API Platform), or both?
- Auth: SecurityBundle, and which authenticator?

If you can't ask (no interactive channel), state the assumption you're making and
pick the smallest option (e.g. no persistence layer) rather than scaffolding a
full stack nobody asked for.

## Adding features: Flex, not hand-wiring

Install new capabilities with `composer require <package>` (e.g. `symfony/lock`,
`symfony/messenger`, `orm-pack`) and let the Flex recipe register the bundle and
generate its config. Don't hand-edit `config/bundles.php` or hand-write a bundle's
base config; that's what the recipe is for. Don't skip a good-fit component just
because it isn't installed yet; installing it is one command.

## Conventions

Follow https://symfony.com/doc/current/best_practices.html to write idiomatic
Symfony:

- Use PHP attributes for framework metadata, and not only on controllers:
  `#[Route]`, `#[MapRequestPayload]`, `#[IsGranted]` on actions, `#[Assert\...]`
  on properties, `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, and
  `#[AsAlias]` / `#[AsTaggedItem]` / `#[Autoconfigure]` on services. No YAML or
  XML routing.
- Rely on autowiring and autoconfiguration. Type-hint constructor arguments and
  let the container resolve them. Where a type-hint can't express it, stay in the
  class with `#[Autowire]` (parameters, env vars, expressions) or `#[Target]` (one
  of several implementations of an interface). A YAML service definition is the
  last resort, not the first.
- Controllers extend `AbstractController`, stay thin, and delegate to services.
- Use the framework for what it already does: Form for server-rendered forms,
  Validator for validation, Serializer for JSON, Messenger for async work,
  Security (voters, authenticators) for access control, Twig `path()`/`url()`
  instead of hardcoded URLs.
- Before hand-writing infrastructure (locks, queues, caches, HTTP clients,
  mailers, schedulers) or reaching for a third-party library, check whether a
  Symfony component covers it. It usually does.

Three specifics worth spelling out, because they are easy to get wrong:

- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]` on action
  arguments, which wires up Serializer and Validator for you, instead of calling
  `json_decode()` or `SerializerInterface` by hand. If neither package is
  installed yet, `composer require` them rather than falling back to manual
  parsing.
- Use constructor property promotion, and `readonly` for DTOs and value objects.
- Use `symfony/lock` (`LockFactory`) for mutual exclusion. A hand-built flag or
  lock file looks fine in review and is usually wrong under concurrency.

## Everyday workflow

- Everything runs in Docker (no PHP on the host): `docker compose up -d --build`, then
  `docker compose exec php bin/console ...`. App: http://localhost:8080, Mailpit: http://localhost:8025, Adminer (DB): http://localhost:8081/?pgsql=database&username=app&db=app (password `app`).
  The `Makefile` wraps the common commands (`make up`, `make qa`, `make test`, `make fix`).
- When something fails, read `var/log/dev.log` and the web profiler
  (`/_profiler`) before changing code.
- If `maker-bundle` is installed, prefer `bin/console make:*` with every argument
  passed up front and `--no-interaction` where supported: makers prompt on a
  terminal by default, which hangs a non-interactive shell. If a maker still
  needs interactive input, hand-write the code instead.
- If Doctrine ORM is installed, schema changes go through migrations
  (`bin/console make:migration`, then `doctrine:migrations:migrate`), never
  `doctrine:schema:update` or hand-written SQL.
- `.env` is committed and holds defaults only. Real secrets belong in `.env.local`
  (git-ignored) or the secrets vault (`bin/console secrets:set`), read via
  `%env(...)%`.

## Testing

Functional/HTTP tests extend `WebTestCase` (`tests/Functional`); service-level tests extend
`KernelTestCase` (`tests/Integration`); framework-free domain logic gets plain unit tests
(`tests/Unit`). Tests run against a real PostgreSQL test database (`app_test`). Run
`docker compose exec php vendor/bin/phpunit` (or `make test`); for the whole suite prefer `make test-parallel`
(same tests, faster; each part has its own database, cache and upload folder). A feature isn't done
until it has a test that exercises it the way a caller would, an HTTP request for
a controller or a service call for a service, not just "it didn't throw."

## Code style

**Mago** (`mago.toml`) formats, lints and analyzes PHP and Twig; CI fails on any issue,
including notes and help (no baseline). Size/complexity thresholds (number of properties,
parameters, methods, …) may be raised in `mago.toml` when a violation occurs and the code is
otherwise reasonable; correctness and type findings must be fixed, not silenced. Run `make qa` before pushing and `make fix` to
auto-format. Every PHP file starts with `declare(strict_types=1);`; classes are `final`
unless designed for extension.

## Discover, don't guess

Framework APIs change between versions and your training data may be stale. Look
things up in the project instead of relying on memory:

- `bin/console about`: versions, environment, paths.
- `bin/console debug:router`, `debug:container`, `debug:autowiring <name>`,
  `debug:config <bundle>`, `config:dump-reference <bundle>`: what exists and how
  it is configured.
- `bin/console lint:container`, plus `lint:twig templates/` and
  `lint:yaml config/` where those packages are installed: validate before running.
- Read the installed source and docblocks under `vendor/`.
- Docs: https://symfony.com/doc/current/ (switch to the version matching
  `composer.json` if it differs).
