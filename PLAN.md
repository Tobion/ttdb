# TTDB Zürich – Implementation Plan (v1)

Based on [SPEC.md](SPEC.md) v1.8. References like "§2.2.1" point to spec sections.

## Goal & timeline anchor

Go-live with season **2027/28** (spec §4 item 7). Backwards from the season calendar:

| When (approx.) | What must work | Milestones |
|---|---|---|
| **May 2027** | TK sets up the season, creates accounts; club admins register players, teams, venues | M0–M4 |
| **July 2027** | TK enters (later: generates) & publishes the league schedule; public schedule/team pages | M5, M7 (pairing admin), M8 (partly), M6 when ready |
| **Mid-Aug 2027** (first matches) | Match report entry, standings, public pages, iCal | M7–M9 |
| **Oct 2027** (cup registration/draw) | Cup | M10 |
| any time before go-live | Start page text, calendars, hardening, deployment | M11, M12 |

Dates are a sketch – the TK's actual season calendar decides. Order since 2026-12-05:
M7 → M8 → M9 → M13 → M10 → M11 → M14 → M6 → M15 → M12; M13b after go-live (optional). All v1
milestones are implemented; what remains is the deployment and go-live checklist below (M12). Milestones are ordered by dependency; each ends with green CI and a demoable state.

## Working conventions

- Repository on GitHub, `main` protected; work via pull requests; CI must pass (§6).
- Every PR: `mago fmt --check`, `mago lint`, `mago analyze` (zero issues, no baseline),
  `bin/console doctrine:schema:validate`, PHPUnit (unit + functional against PostgreSQL).
- PHP: `declare(strict_types=1)`, `final`/`readonly` by default, backed enums, attributes for
  routing/ORM/validation/DI/commands, `#[\Override]`, property hooks where they simplify.
- All application logic lives in `src/Domain/<Subdomain>/` – **no generic `Service` namespace**; every
  class belongs to the domain it serves (or a new, purpose-named domain). Calculation logic (scoring,
  tie-breakers, set validation, formats, schedule generation, cup seeding) is plain PHP without
  framework dependencies → fast unit tests. Classes that need infrastructure (DB sequence, Doctrine
  events, HTTP output) sit in the same domain namespace but stay thin.
- Read models (standings, player usage, player games, bracket) = SQL via DBAL → `readonly` DTOs.
- All UI text through Symfony Translation (`de` only, `translations/messages.de.yaml`).
- Dev/test data: **fake fixtures only** (Faker / Foundry) – never copy personal data from the legacy site.

### Proposed code layout

```
src/
  Domain/            # all logic, grouped by subdomain (no generic Service namespace)
    Match/           # MatchFormat (enum + definitions), GameType, GameStatus, SetScore, SetScoreParser, SetValidator
    Standings/       # RuleSet enum (Firmensport, Stt: match points + ranking), StandingsCalculator
    Schedule/        # RoundRobinGenerator, DateProposer, BlockedPeriod, VenueCapacity
    Cup/             # BracketBuilder (seeding, byes, home right)
    Player/          # LicenceNumberAllocator (PostgreSQL sequence from 5000), registration confirmation
    Slug/            # SlugGenerator (wraps Symfony AsciiSlugger, umlaut transliteration, uniqueness)
    Audit/           # AuditLogger + Doctrine listener writing audit_log
    Calendar/        # ICalExporter (RFC 5545, Europe/Zurich, stable UIDs)
  Entity/            # Doctrine entities (attribute mapping, UUIDv7 ids)
  Repository/
  Query/             # read models: StandingsQuery, UsageTableQuery, PlayerGamesQuery, ScheduleQuery, BracketQuery (+ DTOs)
  Controller/        # Public/, ClubAdmin/, Admin/, Security/, Calendar/
  Form/
  Twig/Components/   # Live Components (match report form, schedule editor)
  Security/Voter/    # ClubAdminVoter, MatchReportVoter
templates/  assets/styles/ (plain CSS, @layer)  translations/  tests/{Unit,Functional}
```

---

## M0 – Project foundation ✅ (done 2026-12-04)

Result: PHP 8.6.0, Symfony 8.2.0, PostgreSQL 19, PHPUnit 13, Mago 1.63; `compose.yaml` (php-fpm,
nginx, postgres, mailpit), `Makefile`, `mago.toml` (fail on any issue incl. notes), GitHub Actions
`.github/workflows/ci.yaml`, base layout + plain CSS, de_CH locale, error pages, home page and
smoke tests. Foundry is added in M1 together with the first entities.

- `composer create-project symfony/skeleton` (latest Symfony 8.x) + `webapp` pieces actually needed
  (twig, orm, migrations, form, validator, security, mailer, translation, asset-mapper, ux-turbo,
  stimulus, ux-live-component, uid, intl).
- Docker Compose (§6): `php` (PHP-FPM, latest PHP, extensions pdo_pgsql, intl, mbstring, opcache),
  `nginx`, `postgres` (latest), `mailpit` (dev mail catcher for magic links). Makefile / `compose.yaml`
  shortcuts (`make up`, `make test`, `make qa`).
- Mago installed (Composer dev-dependency or binary), `mago.toml` with strict rules; PHPUnit config
  with separate test database; Zenstruck Foundry for fixtures/factories.
- GitHub Actions workflow: QA job (Mago fmt/lint/analyze) + test job (PostgreSQL service).
- Base layout: Twig base template, navigation, season switcher placeholder, plain CSS foundation
  (custom properties, `@layer reset, base, components, utilities`, responsive tables), de-CH date
  formatting (Intl), error pages.
- **Done when**: `docker compose up` serves a styled hello page; CI green on a PR.

## M1 – Core data model ✅ (done 2026-12-04)

Result: entities + one migration (sequence `licence_number_seq` from 5000, CHECK constraints for enums and
ranges, partial unique index for the current season), `Address` embeddable (person, venue), domain
services (`Slug\SlugGenerator`, `Player\LicenceNumberAllocator`, `Player\RegistrationConfirmer`,
`Season\SeasonResolver`, `Season\CurrentSeason`, `Audit\AuditListener` with `#[Auditable]`), Foundry
factories + `AppStory` dev fixtures (`make fixtures`), unit and integration tests (DAMA transactions).
Foundry's own fixture loader replaces doctrine-fixtures-bundle. The audit actor is null until M2.

- Entities + migrations (§2.8): `Season` (+ `BlockedDate`), `Club`, `Person`, `Player`,
  `PlayerRegistration`, `Classification`, `Venue`, `AppUser`, `ClubAdmin`, `AuditLog`.
- UUIDv7 ids; slugs for season/club (`Domain\Slug\SlugGenerator` with umlaut transliteration, unique); enums
  (`RegistrationStatus`, …).
- `Domain\Player\LicenceNumberAllocator`: PostgreSQL sequence **starting at 5000** (legacy numbers are all
  below 4500, so a later legacy import cannot collide), assigned on TK confirmation.
- Current season resolution (`is_current`) + `SeasonResolver` (route param / `?season=` / default).
- Audit log via Doctrine listener for selected entities (who/when/what changed, jsonb diff).
- Foundry factories + dev fixtures (fake clubs, players, venues for a season).
- **Tests**: slug generation, licence allocation (concurrency-safe via sequence), registration
  uniqueness (one club per season).

## M2 – Authentication & authorization ✅ (done 2026-12-04)

Result: `AppUser` is the Symfony user (roles from TK flag and club admin assignments); login link
authenticator (15 min, single use via `lastLoginAt` in the signature, `RecordLoginListener`),
remember-me (60 days), CSRF-protected POST logout; `/login` form with rate limits (5 per address,
20 per IP per 15 min) that never reveals whether an address has an account; German email templates;
`ClubVoter` (CLUB_MANAGE) and `ContactDataVoter` (CONTACT_DATA_VIEW); access control for `/admin`
(ROLE_TK) and `/club-admin` (ROLE_CLUB_ADMIN); audit log records the logged-in user as actor
(login timestamps are not audited); `app:user:create` command to create the first TK account.

- `AppUser` provider by email; Symfony **login link** authenticator (magic link, short lifetime,
  single use via `max_uses: 1`), remember-me; login page `/login`, `/login/check`, `/logout`.
- Mailer templates (German) for the login link; rate limiting of link requests (RateLimiter).
- Roles: `ROLE_USER`, `ROLE_TK` (from `is_tk`), club admin via `ClubAdminVoter` (user ↔ club).
- Contact data visibility helper (Twig function/filter): only for logged-in users.
- **Tests**: login flow with Mailpit/MailerAssertions, link expiry/reuse, voter decisions.

## M3 – TK admin: base data ✅ (done 2026-12-04)

Result: EasyAdmin 5 dashboard at `/admin` (ROLE_TK) with seasons (create with proposed next season,
edit, "Als aktuelle Saison setzen"), blocked dates, clubs (slug from short name, stable), persons,
accounts (new or existing person, TK flag, club admin assignments, "Anmeldelink senden"),
registration queue (confirm single / selected → licence number) and players (classification history,
change classification). Create/edit forms use DTOs (`App\Controller\Admin\DtoCrudController`,
`src/Form/Admin`) so entities keep their methods; `UniqueField` constraint for DTOs; anonymous users
are redirected to `/login` (`LoginEntryPoint`). Admin texts in `translations/admin.de.yaml`.

Decision to confirm at start of M3: **custom admin (Symfony Forms + Twig)** vs. **EasyAdmin**
for plain CRUD screens. Recommendation: EasyAdmin for simple CRUD (clubs, persons/accounts,
seasons, blocked dates, start page text), custom pages for workflows (registrations, schedule, cup).

- Seasons (create, set current, deadlines, substitute limit, blocked dates).
- Clubs, persons, **accounts** (create user for a person, TK flag, club-admin assignment) – accounts
  only created by TK (§3).
- Registration queue: pending player registrations → confirm (assigns licence number), set/confirm
  classification (provisional flag), change a single player's classification (history kept, §2.5).
  No bulk editing: returning players' classifications carry over to the new season automatically.
- **Done when**: TK can prepare a season and onboard club admins who receive a login link.

## M4 – Club admin ✅ players & venues (done 2026-12-04); teams move to M5

Result: `/club-admin/{club-slug}` in the site layout (ClubVoter::MANAGE; TK sees all clubs):
player registrations per season with "Spieler aus Vorsaison übernehmen" (multi-select, classification
carried over), "Neuen Spieler erfassen" (provisional classification, licence by TK) and "Bestehenden
Spieler anmelden" (players without registration in the season, e.g. from other clubs); withdraw
pending registrations; registration window = newest season whose late deadline has not passed
(`SeasonVoter::REGISTER_PLAYERS`, TK may always register); venues (create/edit/deactivate, slug unique
per club). Domain: `Player\PlayerRegistrar`, `Venue\VenueCreator`.

- `/club-admin/…` scoped to the user's club(s) via voter.
- Register players for a season: pick existing player (from previous seasons) or create new
  person + player with provisional classification; late registration allowed until the season's
  deadline (31 Jan), after that blocked (TK can still add).
- Venues: CRUD (weekday, hall times, default start time, max parallel matches, active).
- League teams (number, venue, captain = select any existing person – no inline person creation),
  3 regular players; → implemented in M5 together with the competition entities;
  cup teams (2 players) – the team UI depends on M5 entities, so this part lands with/after M5.
- **Done when**: a club admin can complete their club's season registration end-to-end.

## M5 – Competitions, formats & scoring (domain core) ✅ (done 2026-12-05)

Result: framework-free core in `Domain/Match` (`SetScore`, `SetScoreParser` incl. shorthand,
`GameResult`, `MatchFormat` with `GameDefinition`s, enums) and `Domain/Standings` (`RuleSet`,
`StandingsCalculator` with the Firmensport mini-table and shared ranks); entities `Competition`,
`Category`, `MatchGroup` (rule set), `Team`/`TeamPlayer`, `TeamMatch` (named so because `match` is
reserved in PHP) with `MatchLineup`, `Game`, `GamePlayer`, `GameSet`, `MatchScheduleChange`; admin for
competitions, categories, groups and team assignment (category/group/seed/withdrawal); club admin
"Mannschaften" (register/edit league teams with 3 regular players, venue, captain; cup teams with 2
players; number chosen by the club, all fields required), `TeamCreator` (free number + slug `{club}-{number}`) and `TeamRoster` (a player belongs to one team
per competition). Last season's final standings are not shown when assigning teams – the TK uses the
public league pages (decided 2026-12-08); translations of score errors came with the match report form (M7).

- Entities: `Competition` (type, match format, half-season periods),
  `Category`, `MatchGroup`, `Team`, `TeamPlayer`, `Match`, `MatchScheduleChange`, `MatchLineup`,
  `Game`, `GamePlayer`, `GameSet` (§2.2 generic storage: games reference players; nullable player =
  "Unbekannter Spieler").
- `MatchFormat` definitions: `League3v3` (10 games, WR 14.1 order, doubles = game 7, free doubles
  players) and `Cup2v2` (5 games, WR 22 order, doubles = A+B vs Y+Z); best of 5.
- `SetScoreParser` (accepts `11:5`, `11-5`, `11 5`, `11.5`, `11,5` and the shorthand `5`/`-5` = loser's points with sign, deuce from 10), `SetValidator` (strict ITTF:
  11 with 2-point lead, deuce; game ends at 3 won sets), set-score-only mode (`3:1`), walkover.
- `RuleSet` per group: `Firmensport` (default; points = games won) and `Stt` (0–2→0, 3–4→1, 5→2, 6–7→3, 8–10→4).
- Ranking by `RuleSet`: `Firmensport` = points, then a mini-table of the matches among all teams with
  equal points (game, set, ball difference), computed once; `Stt` = points, then overall game, set and
  ball difference; equal after all criteria → shared rank.
- Admin: create competitions for a season, categories/groups, assign teams to groups (TK, manual;
  last season's final standings on the public league pages), cup category assignment.
- **Tests** (extensive unit tests): parser/validator edge cases (deuce, 3:0 early end, invalid
  4th set), scoring tables, rule sets incl. 3-way ties in the Firmensport mini-table, walkover
  counting (3:0 sets, no balls).

## M7 – Match page: report display, entry and TK correction (with pairing admin) ✅ (done 2026-12-05)

Order changed (2026-12-05): M7 → M8 → M9 → M6 (generator) → M10.

Result: `MatchController` (`/match/{uuid}`, `/match/{uuid}/edit`) with `MatchVoter` (`MATCH_REPORT`
for logged-in users while there is no result, `MATCH_EDIT` for the TK); read model
`Query/MatchReportQuery` (lineup ranks, classification at the match date, totals, schedule history);
forms in `Form/Match` (`MatchReportType` + `MatchReportMapper`, `GameInputParser` for the score
input, `MatchAdminType` for status/forfeit, date/venue and public note); `MatchReporter`
(enter/correct; corrections update lineup, game, player and set rows in place) and `MatchScheduler`
(create league match, reschedule with history); Stimulus `set-score` controller for the shorthand;
pairing admin `TeamMatchCrudController` ("Spiele", "Unbekannte Spieler"). Dev fixtures
(`LeagueScheduleFixture`): 36 matches, 18 with results, one with a player who did not appear
("Nicht angetreten", three walkovers), one with an unknown player, one postponed. Team filter (home or away) added 2026-12-08.

- **Pairing admin** (EasyAdmin, TK): league matches without results – list with filters
  (competition, group, team, date), create (group, home, away, date/time, venue defaulting to the home
  venue), edit date/time/venue (recorded in `MatchScheduleChange`), delete while there is no result;
  each row links to the match page. Filter "Spiele mit unbekannten Spielern".
- **One match page** `/match/{uuid}` for display, entry and correction (§2.2.1 layout: header, lineups
  with classification, games with set points, sets, games, "(wo)", totals,
  remarks, public note, "Letzte Änderung Verein/Admin"). Same layout in edit mode
  `/match/{uuid}/edit` with input fields:
  - Logged-in users: "Resultat erfassen" while the match has no result (afterwards read-only, §3).
  - TK: "Bearbeiten" at any time, plus status (postponed/cancelled/forfeit home/away/both, 0:10),
    public note, date/time/venue (schedule history, "verschoben vom …"), replacing unknown players.
- Entry form: lineups A–C / X–Z, doubles players (league: free choice; cup: A+B vs Y+Z), each a choice
  of the club's registered players of the season, "Unbekannter Spieler" or "Nicht angetreten" (no row;
  its games must be walkovers for the opponent); per game 5 set inputs
  (shorthand expanded by JavaScript on blur, also accepted by the backend), set score only ("3:1")
  or walkover / not played; remarks. Validation via `SetScoreParser`/`GameResult`
  with German messages. `MatchReporter` stores lineup and games and completes the match.
- Dev fixtures: double round robin per group with dates, part of the first half with results.
- **Tests**: display, entry (happy path, validation errors, unknown player, walkover, set score only,
  shorthand), no second entry, permissions, TK correction, forfeit, reschedule history, pairing admin.

## M6 – League schedule generator ✅ (done 2026-12-07)

Spec: SPEC §4 item 4 (decisions of 2026-12-07). Matches can be entered by hand in the pairing admin (M7)
until the generator exists.

Status (2026-12-07): `Domain/Schedule` – `RoundRobinGenerator` (pure: `ClubRounds` first,
`DecisiveRounds` candidates last, `RoundFactorization` backtracking for the rest, middle rounds by
decreasing seed distance, `HomeAwayBalance` greedy + chain flips), `DateProposer` (pure, `SchedulePeriod`,
`VenueOccupancy`), `GroupSeeding`, `GroupSchedule` (generate/swap/publish), `ScheduleReview` +
`ScheduleConflicts` (derived from the stored matches, so manual edits are reviewed too). `MatchGroup::
schedulePublishedAt` and `TeamMatch::scheduleRound` (migration publishes groups that already had
matches); drafts hidden like cup drafts. Admin page "Spielplan" as an action on groups
(`/admin/match-group/{id}/schedule`). Reasons of impossible schedule/cup steps are translated for the
TK. Dev data: Gruppe D1 has a generated, unpublished draft.

- **Seeding**: `Domain/Schedule/GroupSeeding` – classification sum of the regular players in effect at
  generation (`CurrentClassification`), seeds 1…n stored on the team (league use of `Team::seed`/
  `seedPoints`), TK can change them before (re)generating.
- **Pairings** `Domain/Schedule/RoundRobinGenerator` (pure, unit-tested): circle method on n teams (+ a
  bye for odd n); searches team arrangements (n ≤ ~10: cheap) for a 1-factorization where one round
  holds the same-club pairs and one the seed pairs 1–2, 3–4, …; rounds ordered club round first, seed
  round last, the others by ascending closeness of seeds (sum of seed differences descending); returns
  the unmet wishes if no arrangement fulfils all. Home/away balanced (few breaks); Rückrunde = same
  order, home/away swapped.
- **Dates** `Domain/Schedule/DateProposer`: rounds spread evenly over each half period (one week per
  round, blocked dates skip to the next free week), match on the home venue's weekday and default start
  time; venue capacity (`max_parallel_matches`) counts every other match at the venue that evening –
  published ones of any group or the cup and other groups' drafts, not the group's own draft (it is
  replaced) – so the group generated first gets the free evenings; overflow moves to the next possible
  evening or is flagged; hint if a team plays twice within 7 days. Manual date changes are never blocked
  (capacity conflicts are only highlighted).
- **Draft & publishing**: `MatchGroup::schedulePublishedAt`; draft matches hidden like cup drafts
  (`TeamMatch::isPublic()`, `MatchVoter::VIEW`/`REPORT`, `TeamMatchRepository` lists, iCal); migration
  marks groups that already have (hand-entered) matches as published. Regenerating replaces only draft
  matches; draft edits are not recorded in `MatchScheduleChange`.
- **Admin "Spielplan"** per league (custom admin page, like the cup draw): seeding table per group
  (seeds editable, sums), "Generieren" **per group** (one group at a time keeps the preview manageable), preview per group and round with dates,
  conflicts and unmet wishes highlighted, swap home/away, edit date/venue (match edit page), then
  "Veröffentlichen" per group.
- **Tests**: generator properties (every pair twice, home/away swapped, one match per team and round,
  byes for odd n), same-club pairs in round 1 (also 3 teams of a club), seed pairs last and close seeds
  later, conflict club vs. seed rule, unmet wishes reported; date proposer (even spread, blocked dates,
  venue capacity across groups, twice-a-week hint); draft hidden for the public, publish, regenerate
  only drafts.

## M8 – Standings & public competition pages ✅ (done 2026-12-05)

Result: `Query/StandingsQuery` (set/ball totals per match in SQL, `StandingsCalculator` with the
group's rule set; withdrawn teams lose all their matches 0:10 and are placed last),
`Query/PlayerUsageQuery` (Stammspieler incl. 0 matches, Ersatzspieler, singles score and doubles
pairs without walkovers or unknown players), match lists in `TeamMatchRepository`. Pages: home
(latest results, upcoming matches; start page text in M11), `/season/{season}` (competitions, groups, season
archive), `/league/{uuid}`, `/group/{uuid}` (standings with sets/balls in a popover – Popover API, works
on tap and keyboard – plus schedule/results), `/season/{season}/team/{team-slug}`,
`/season/{season}/schedule` (GET filter form: club, team, category, from/to, "Diese Woche").
Navigation "Tabellen"/"Spielplan" for the current season (`current_season()` Twig function).
Dev fixtures: some matches with a substitute from the club's second team. Not done here: cup pages
(M10), iCal links (M11).

- `StandingsQuery` (SQL aggregates per team: played, W/D/L, games, sets, balls, points by scoring
  mode) + `StandingsCalculator` applying the tie-break rule; withdrawn teams last (WR 13.3).
- Pages: `/` (start page text, latest results, upcoming), `/season/{season}`, `/league/{uuid}`,
  `/group/{uuid}` (standings with sets/balls tooltip – accessible on tap/focus –
  + schedule/results), `/season/{season}/team/{team-slug}` (schedule, captain,
  player usage: Stammspieler and Ersatzspieler visually distinguished, each with team matches and
  singles score won:lost; doubles pairs with number of doubles and score), `/season/{season}/schedule` (filters club/team/
  category/date range).
- **Tests**: standings against hand-calculated fixtures (both rule sets, incl. 3-way ties),
  player usage (regular players without matches listed, substitutes marked, singles and doubles
  scores without walkovers, pairs independent of the order of the two players).

## M9 – Clubs & players pages ✅ (done 2026-12-05)

Result: `/player/{uuid}?season=…` (`Query/PlayerSeasonQuery`): season selector with the seasons the
player was registered or played in (default: current season if the player has data in it, else their
latest), record cards per competition (singles with win rate, doubles, matches; walkovers listed but
not counted), teams (Stammspieler / Ersatzspieler with match count), games grouped by match with a
won/lost icon, partner, opponents with their classification at the match date and set scores. Every
player name on match reports, team and club pages links to the player page of that season.
`/clubs`, `/club/{club-slug}?season=…` (`Query/ClubSeasonQuery`): club admins (contact data only when
logged in), active venues with `#venue-{id}` anchors (slugs until 2026-12-13) (linked from the match page) and map link,
teams and registered players of the season. Captain contact data on the team page when logged in.
Postponed: the per-season player list `/season/{season}/players` (search, club filter).

- `/clubs`, `/club/{club-slug}` (club admins, venues inline with `#venue-{id}` anchors (slugs until 2026-12-13) and map link,
  teams & players with `?season=` selector, contacts only when logged in).
- `/player/{uuid}` (season selector, teams, games count per competition, simple games list;
  unknown-player games excluded).
- Later: `/season/{season}/players` (search, club filter, classification).
- **Tests**: contact data hidden for anonymous users; season selector behaviour.

## M10 – Cup ✅ (done 2026-12-06)

Spec: SPEC §2.4 (with the decisions of 2026-12-06). Already in place: cup team registration (club
admin), category/seed in the team admin, cup report form (Cup2v2), cup matches in schedule, player
pages and breadcrumbs.

Status (2026-12-06): `Domain/Cup` – `BracketBuilder` (pure), `CupDraw` (seed by points, seeds by hand,
build/rebuild the draft, swap home/away, publish), `CupAdvancement` (called by `MatchReporter` and
`MatchAdminChanges`; a blocked correction shows a flash warning), `CupBracket` (display model). TK page
"Auslosung" as an action on cup categories in the admin (`/admin/category/{id}/cup-draw`); "Hinweise"
on the competition form. Draft matches are hidden by `MatchVoter::VIEW` (404) and in all match lists.
Public page `/cup/{uuid}` with one section per category (bracket, then the seeding list). Pairings are
adjusted via seeds + rebuild rather than swapping teams directly. Dev data: cup A (6 teams) published
with the first round played, cup B (4 teams) as a draft.

- **Seeding list** for the TK: cup teams with players, classifications and the classification sum
  (in effect at the draw), sorted by it; assign category A/B there.
- **Draw** per category (`BracketBuilder`): next power of two, standard seeding positions, byes to the
  top seeds, lower seed at home; all rounds created at once (later rounds without teams yet).
- **Draft → publish**: the TK adjusts pairings (swap teams, swap home/away) while the bracket is a
  draft only the TK sees; publishing makes it public and enables report entry.
- **Cup "Hinweise"**: free text on the cup (round deadlines, final evening), shown on the cup page –
  no deadline data. TK enters date/venue ahead where needed (final evening).
- **Match date in the report** (league and cup, SPEC §2.2.3): "Datum und Zeit des Spiels" in the
  report form for everyone who may report, prefilled, not in the future; a change goes through
  `MatchScheduler::reschedule()` (history, "Verschoben vom …"). The TK section keeps setting any date.
- **Advancement**: winner into the next round when a report is saved, byes immediately, forfeit
  advances the opponent; on a TK correction the new winner replaces the old one if the next match
  has no result, otherwise a warning.
- **Public page** `/cup/{uuid}`: tabs per category with seeding list (players, sums) and the bracket
  by round (CSS grid, responsive) with results and links to the reports; linked from the season page.
- **Tests**: bracket shape and byes for 8, 11, 14, 16 teams; home right in all rounds; advancement
  (report, bye, forfeit); correction before/after the next match was played; draft not public;
  seeding sum at the draw date; match date in the report (history, not in the future, league and cup).

## M11 – Content & calendars ✅ (done 2026-12-06)

Status (2026-12-06): `ContentBlock` (key `home`, seeded by the migration, `#[Auditable]`) edited under
"Website › Texte" in the admin and shown on the start page (`markdown` Twig filter, `MarkdownRenderer`:
HTML escaped, unsafe links dropped, external links `rel="noopener noreferrer"`, autolinks). iCal feeds
via `Domain/Calendar` (`IcsWriter` – own small RFC 5545 writer, times in UTC so no VTIMEZONE is
needed; `MatchCalendar` – 2.5 h events with venue, competition, result, match link, cancelled
status); the club feed covers league and published cup matches of the current season. Subscribe links
(webcal:// and https) on team and club pages; feeds cached publicly for an hour.

- **Start page text** (no dated news, SPEC §2.7): one Markdown text (`ContentBlock` with key `home`,
  `#[Auditable]`), edited by the TK in the admin (textarea with a preview/help on the Markdown
  syntax), rendered on the start page above the season links via league/commonmark (raw HTML
  disabled, unsafe links stripped, external links `rel="noopener"`). Empty text → nothing shown.
- iCal feeds: `/calendar/team/{season}/{team-slug}.ics`, `/calendar/club/{club-slug}.ics` (current
  season), stable event UIDs (match UUID) so reschedules update calendar entries; `Cache-Control`.
- **Tests**: start page text rendered and HTML/`javascript:` links neutralised; ICS validity (RFC 5545
  line folding, timezone Europe/Zurich).

## M13 – Scoresheet photo recognition (Claude) ✅ (done 2026-12-05, first evaluation 2026-12-08)

Spec: SPEC §2.2.4. Depends only on M7 (match edit page).

Evaluation (2026-12-08, `bin/console app:scoresheet:evaluate reference/scoresheets`): 1 case (the sample
SFFS match report), Claude Sonnet 5.5 – **20/20 correct** (lineup 6/6, doubles 2/2, games 10/10, totals
2/2), 7.4 s, 5,067 input / 810 output tokens ≈ USD 0.018 per sheet. Too small a set for an accuracy
figure: collect 5–10 real sheets from the first rounds (varied handwriting, corrections, a walkover, a
less sharp photo) as further cases (photo + JSON in `reference/scoresheets/`, git-ignored) and rerun.
The feature is enabled in production (decided 2026-12-08: `ANTHROPIC_API_KEY` in `prod.env`).

Status (2026-12-05): implemented with tests (fake reader, no API calls in CI): `Domain/Scoresheet`
(`ClaudeScoresheetReader` – Anthropic PHP SDK, beta Messages API with structured output and
server-side refusal fallback; `ScoresheetPrompt`, defensive `ScoresheetReadingParser`, private
`ScoresheetStorage`, `MatchScoresheet` entity), `Form/Match/ScoresheetImport` + `ScoresheetPrefill`
+ `ScoresheetChecks` (validation, totals checksum, header warnings), upload on the edit page with
client-side downscaling (`scoresheet-upload` Stimulus controller), highlighted uncertain fields,
photos on the match page for logged-in users, rate limit (10/hour/user), dashboard cost overview,
photo kept only when the report is saved (temporary until then, uploader only; TK can delete saved
photos), recognition log `ScoresheetRecognition` (cost overview: last 30 days and total),
`app:scoresheet:evaluate` (first case in `reference/scoresheets/`, git-ignored).
Privacy statement section: done with the privacy page `/privacy` (M12). Evaluation: see above; tune
prompt/effort only if the larger set shows weaknesses.

- **Samples & evaluation set first** (prerequisite): 10–20 photos of filled-in paper forms with the
  correct results as JSON; the first one is `reference/Match report example SFFS.jpeg` (Swiss Life 2 –
  ZKB 2, 7:3, sets 25:13, Z missing → three walkovers, a struck-through set). Real photos contain personal data → kept out of git (like `reference/`);
  plus a few fake filled-in sheets that may be committed. A console command runs the recognition over
  the set and reports accuracy per field type (players, set scores, walkovers, totals); it calls the
  real API (costs money) and is run manually, never in CI.
- **Storage**: entity `MatchScoresheet` (match, file name, uploaded by/at, status, model, token usage);
  `Domain/Scoresheet/ScoresheetStorage` in a **private** directory (not under `public/`, persistent
  volume, in backups); a controller serves the photo to logged-in users only.
- **Recognition**: `Domain/Scoresheet/ScoresheetReader` (interface) with `ClaudeScoresheetReader`
  using the official Anthropic PHP SDK (`composer require anthropic-ai/sdk`): one Messages request with
  the image (base64) + the match format (positions, the 10 games in WR order) + both clubs' registered
  players with ids, names and (optional help) licence numbers and classifications; structured output (`outputConfig` JSON schema) →
  `ScoresheetReading` DTO with a certain/uncertain flag per field, plus what the sheet says about the
  match (team names, category, date) and its written totals. The prompt carries the reading rules from
  SPEC §2.2.4 (match by name, licence number/classification only as optional help when the name is
ambiguous, rows drift, struck-through scores and names = correction – the remaining name counts, w.o. without
sets). The evaluation set includes sheets with crossed-out names. Claude Sonnet 5.5 at effort medium (decided 2026-12-05), adaptive thinking, server-side refusal fallback,
  check `stop_reason` (refusal, max_tokens) before using the result. Verify the SDK's image content
  block keys against the SDK repo when implementing.
- **Never trust the output**: the reading is validated and mapped in PHP onto `MatchReportData`
  (player ids must come from the two rosters, positions and game numbers must exist, scores go through
  the normal `GameInputParser` validation); anything unusable stays empty and is flagged uncertain.
  Checksums in PHP: computed sets total and points vs. the written "Endresultat" (mismatch → affected
  games uncertain); team names/category/date vs. the match (mismatch → warning).
- **UI**: upload on the match edit page (`<input type="file" accept="image/*" capture="environment">`),
  Stimulus controller downscales to ~1600 px JPEG via canvas before upload and shows progress;
  synchronous recognition, then the prefilled (unsaved) form with uncertain fields highlighted; the
  photo(s) linked on the match page for logged-in users. Privacy note at the button and a section in
  the privacy statement.
- **Operations**: API key via secrets vault (`ANTHROPIC_API_KEY`); feature hidden without a key;
  per-user rate limit (`symfony/rate-limiter`); upload limits (type, size); clear German error messages
  for API errors, refusals and timeouts; token usage summed in the admin dashboard (cost overview).
- **Tests**: unit tests for mapping/validation (incl. invalid or hostile model output: unknown ids,
  impossible scores, extra fields); functional tests with a fake `ScoresheetReader` (upload → prefilled
  form, nothing saved, uncertain highlighting, permissions, rate limit, feature off without key, photo
  only for logged-in users); the evaluation run documented with its accuracy before enabling the
  feature in production.

## M14 – Search ✅ (done 2026-12-06)

Spec: SPEC §4.2. Depends on M9 (player and club pages).

Status (2026-12-06): implemented as planned – migration with `unaccent`/`pg_trgm`, `search_normalize()`
(also turns hyphens into spaces) and trigram indexes; `SearchQuery` (DBAL, `LIKE` per word with escaped
wildcards); `SearchController` (`#[MapQueryString]`, which brought in `symfony/serializer-pack`);
`search_highlight` Twig filter; Stimulus `search` controller with the ARIA combobox. On small screens
the field takes its own line instead of an icon toggle. Club results show logo and current league teams.

- **Database**: migration enabling `unaccent` and `pg_trgm`; an immutable wrapper
  `search_normalize(text)` (= `lower(unaccent(…))`) and trigram GIN indexes on the normalised
  person name (`first_name || ' ' || last_name`) and club name/short name, so matching stays fast
  without a separate search engine.
- **Read model** `src/Query/SearchQuery` (DBAL): splits the query into words (max. 5, each ≥ 1
  character, LIKE wildcards escaped), every word must match a word start
  of the normalised text (`LIKE 'word%' OR LIKE '% word%'`, served by the trigram index); players
  limited to persons with a player record and at least one registration, with the latest
  registration (club, season) for display; ordering as specified; separate limits for suggestions
  and the results page.
- **Controller** `SearchController`: `/search` (results page, `noindex`) and `/search/suggest`
  (fragment for the dropdown, short public cache; no rate limit, SPEC §4.2); `#[MapQueryString]` with a
  `SearchRequest` DTO (`q`, length 2–100).
- **UI**: search field in the navigation (`base.html.twig`), Stimulus controller `search` (debounce
  ~200 ms, fetches the fragment into a Turbo frame / list, ARIA combobox: `aria-expanded`,
  `aria-activedescendant`, arrow keys, Enter, Escape, live region with the result count); mobile:
  icon toggles the field; results page with "Vereine" and "Spieler" sections, matched words
  highlighted.
- **Tests**: query unit/integration tests (accents, word order, prefixes, past-season players found
  and ranked after current ones, persons without player not found, LIKE wildcards in the query);
  functional tests for the results page, the fragment and the minimum length.

## M15 – Tournaments: ranking tournament (RLT) ✅ (done 2026-12-08)

Status (2026-12-07): implemented – `Domain/Tournament` (pure: `GroupRanking`, `TournamentStandings`,
`GroupDraw`, `GameOrder`, `TiedRanks`; services: `TournamentRegistration`, `CategoryAssigner`,
`TournamentDraw` + `DrawCandidates`, `GroupResults`, `TournamentScoring`), entities `TournamentRound`,
`TournamentEntry` (player column, unique per tournament), `TournamentGroup`, `TournamentGroupEntry`,
`Game` belongs to a team match or a tournament group (DB check). Admin: competition type "Turnier"
(rule, deadline), category classification ranges (no overlaps), "Turnierrunden" with the draw page,
"Anmeldungen" page per tournament. Club admin tab "Turniere". Public `/tournament/{uuid}`,
`/tournament-group/{uuid}` (+ `/edit`). Dev data: RLT 2027/28 with round 1 published and partly played.
Follow-ups done 2026-12-08: tournament games on the player pages (annulled ones struck through, not
counted); the "Final" mark only once all regular rounds are complete; groups of 7 score for the 6 who
played; TK withdrawal only while a player is in no published group (results stay).

Spec: SPEC §2.3 (decisions of 2026-12-07). Builds on M5 (registrations), M7 (game/set input), M6 (drafts).

- **Model & migration**: `CompetitionType::Tournament` with a ranking rule (`TournamentRule::SffsRanking`)
  and a registration deadline; `TournamentRound` (number, name, week – the final is the last round, derived from the rule); `TournamentEntry` +
  entry players (one now, two for doubles later); `TournamentGroup` (round, category, name, evening,
  venue, leader, published) with `TournamentGroupEntry` (position, status); `Game` belongs to a team match
  **or** a tournament group (nullable FKs + CHECK exactly one) – sets, players, parsing and player stats
  stay shared.
- **Club admin**: tab "Turniere" – register the club's registered players for open tournaments until
  the deadline (category assigned automatically if a range matches, else "noch nicht zugeteilt"),
  withdraw before the draw.
- **TK admin**: competition form with type "Turnier", rule and deadline; rounds of a tournament; categories
  with classification ranges (no overlaps); entries page with the distribution of classifications and
  the resulting category sizes, "Kategorien nach Klassierung zuteilen" (automatic and unassigned entries),
  moving single entries (marked "von Hand", can be reset to automatic), highlights for missing
  classification and mismatching categories; categories fixed once round 1 is drawn; **draw page** per round and
  category – `Domain/Tournament/GroupDraw` (pure: balanced zig-zag by classification or points so far,
  as few groups as possible ≤ 6, sizes differing ≤ 1, then swaps to avoid same-club players and earlier
  opponents without unbalancing), move players between groups, evening/venue/leader per group, publish
  the round; final round: the 6 qualified per category.
- **Game order** per group: fixed round robin order (reuse `RoundRobinGenerator` on players, rounds
  flattened) created on publish.
- **Results**: `/tournament-group/{uuid}/edit` – set scores per game in order (existing `GameInputParser`),
  status per player; any logged-in user while open, the TK corrects (audit log).
- **Scoring** `Domain/Tournament/GroupRanking` and `TournamentStandings` (pure): group table (wins,
  head-to-head for 2, sets/balls among 3+), annulled games of non-"played" players, points
  max(6, group size) + 1 − rank, cumulative ranking with set/ball ratios over all games, final qualification (6 per
  category, ties → TK decides by lot), final ranking.
- **Public pages**: `/tournament/{uuid}` (per category: rounds and groups, cumulative ranking, final),
  `/tournament-group/{uuid}`; linked from the season page and the navigation; tournament games on player
  pages. No iCal (later).
- **Dev data**: an RLT 2027/28 with ~30 entries, round 1 drawn and partly played, round 2 as a draft.
- **Tests**: group ranking (2-way head-to-head, 3-way among themselves, annulled games, groups of 7),
  cumulative standings and final qualification ties, draw balance and avoidance rules, registration
  deadline, draft hidden, result entry and TK correction.

## M13b – Scoresheet upload with match detection (optional, after go-live)

Spec: SPEC §2.2.4 ("Upload without choosing the match first"). Builds on M13.

- Page `/report` "Spielbericht fotografieren" (logged-in users; nav entry), same upload form and
  client-side downscaling as on the edit page.
- **User's clubs**: player registration of the user's person in the current season + administered
  clubs + clubs of captained teams; no club (the TK included) → hint to use the schedule.
- **Candidates** (`TeamMatchRepository`): no result, current season, a team of the user's clubs,
  scheduled up to 14 days ahead. Rosters: the user's clubs and the opponents' clubs in the candidates.
- **One request**: extend the reader with a "detect" variant – context with candidate matches and
  rosters grouped by club; schema adds `match_id` + `match_certain`; player ids must belong to the
  chosen match's two clubs (validated in PHP like today). Only when the user picks a different match
  on the choice page: a second request with today's single-match reader.
- Temporary photo storage (private, session-bound, cleaned up) until the match is known; then stored
  as `MatchScoresheet` and the redirect to the edit page with prefill and a "detected as …" notice.
  Choice page when unsure or several candidates; message when none fits. Rate limit: one consumption
  per upload.
- Tests: fake reader (one clear match → edit page; unsure → choice page → same match uses the reading,
  other match → second reading; none → message; candidates only open matches of the user's clubs up
  to +14 days; a user without club – also the TK – gets the hint; permissions). Evaluation cases with
  candidate lists (correct match + reading) in the evaluation command.

## M12 – Hardening & go-live ✅ code done (2026-12-08); deployed 2026-12-09

Deployment (2026-12-09): Infomaniak VPS Lite (Debian), domain `matchblatt.online`, app via
`docker/deploy.sh`, login links through the Infomaniak mailbox (SPF/DKIM/DMARC), nightly restic backups to
Swiss Backup (S3) – `docs/operations.md` updated along the way (sudo user of the image, update settings,
HTTPS clone, `restic init` as setup step, importing the old seasons). Open: load the import again with
the corrected match dates (`EvDate1`), set the running season's deadlines before the club admins get their
login links, then the go-live of the clubs.


Status (2026-12-08): FrankenPHP switch done – `docker/frankenphp/` (Dockerfile with base/dev/prod
stages, Caddyfile: only `index.php` executed, `nosniff` on uploads, compiled assets cached for a
year; PHP upload limit raised to 10 MB for scoresheet photos), `compose.yaml` with one `php`
service, `compose.prod.yaml` + `docker/prod.env.dist` for the VPS (volumes for database, uploads,
scoresheets and certificates; log rotation), CI builds the production image.
Backups: `docker/backup` (restic, encrypted snapshots of a `pg_dump` and the uploads in Swiss S3
storage, 14 daily/8 weekly/24 monthly, weekly data check, optional dead man's switch ping), nightly via
systemd timer; `restore.sh` – backup and restore (also onto empty volumes) tested locally.
Security headers via NelmioSecurityBundle: X-Frame-Options, nosniff, referrer policy, HSTS (prod);
Content Security Policy **report-only** (nonces for the import map/EasyAdmin, reports logged in the
`csp` channel via `/csp-report`) – enforce once the reports are clean; inline handler and admin style
attributes removed. Rate limits (login links, scoresheet recognition) and CSRF on all POST forms
checked; indexes: foreign keys indexed, data volume small – nothing added; page HTTP caching not
needed at this traffic (assets cached). `docker/deploy.sh` (backup, build, migrate, restart – tested
with a first and a second deployment) and `docs/operations.md` (server setup, unattended upgrades,
firewall, DNS/mail, backups, restore, monitoring).
Privacy statement `/privacy` (default text, editable like the contact page, which carries the imprint)
and audit log kept indefinitely (decided 2026-12-08).
Accessibility pass (2026-12-08): axe-core (WCAG 2.2 AA + best practices) in a headless browser over all
public pages, light/dark and desktop/phone – all findings fixed (text on the accent colour in dark
mode, links in running text underlined, unique search landmark names, 24px touch targets, the
tournament group highlight as a real toggle button per row instead of a row acting as button, header
cells with hidden labels, keyboard-scrollable table); abbreviations read in full by screen readers and
explained on tap (`templates/_ui.html.twig`); print stylesheet for match reports. Logged-in pages
checked in the templates only (labels, error association, live regions) – no browser login here.
TK guide: `docs/tk-anleitung.md`, shown in the admin under «Anleitung» (`/admin/guide`, German, one season from setup to corrections; deadline help texts in
the season form corrected on the way: teams until the Meldeschluss, players until the Nachmeldeschluss).
Club admin guide: `docs/club-admin-anleitung.md` (login, players, teams, tournaments, venues, club
details, match reports, calendars), shown as tab «Anleitung» in the club administration; both guides
read by `GuideReader` from `docs/`. Screenshots (22, one per feature, desktop width, dev data) in `assets/guide/`,
regenerated on demand with `make screenshots` (`tools/screenshots/`, Playwright in Docker).
**Open – go-live checklist:**
1. Server and domain: order the VPS Lite, domain/DNS (A/AAAA), mailbox `noreply@` with SPF/DKIM/DMARC,
   S3 backup storage and monitoring; set up per `docs/operations.md`, fill in `prod.env` (incl.
   `ANTHROPIC_API_KEY` and `ERROR_MAIL_TO` – error emails with the request's log messages, deduplicated
   per hour, `Domain/Monitoring/ErrorMailHandler`), first `docker/deploy.sh`, backup timer.
2. Texts: organiser's name and address on «Kontakt & Impressum»; check and complete the default privacy
   statement.
3. Staging test run with the TK: the planned 2027/28 setup on the server's test instance
   (`compose.test.yaml`, own database in production's PostgreSQL, `docs/operations.md`), worked through with the guides.
4. Elo: after the last legacy import of every region (Zürich and Bern, in any order), `bin/console app:rating:close zh-2026-27 --freeze-only` and `bin/console app:rating:close be-2021-22 --freeze-only` (M17, M18b; the later freeze wins, the other one only marks its seasons closed).

**After go-live:** enforce the Content Security Policy once the `csp` log is clean (move the directives
from `report` to `enforce`); add 5–10 real scoresheets to the evaluation set and rerun; test a restore
once, then about yearly; M13b optional.

- Accessibility pass (keyboard, focus, contrast, tooltip on tap), mobile testing in the hall
  scenario (match entry on a phone), basic print stylesheet for match reports (nice-to-have).
- Performance: indexes for read queries, HTTP caching for public pages, N+1 checks.
- Security: CSRF on all forms, rate limits, security headers (CSP), `symfony security:check` /
  `composer audit` in CI, privacy review (nDSG: contact data, audit log retention).
- **Switch to FrankenPHP** (decided 2026-12-08, SPEC §6): replace `docker/php` (PHP-FPM) and
  `docker/nginx` by a FrankenPHP Dockerfile (dev and prod stages) and a Caddyfile, one `php` service
  in `compose.yaml` (port 8080 locally), Makefile/README updated; classic mode first, worker mode only
  after a staging test. Check tests, Mailpit, uploads and file permissions.
- Production Docker image (multi-stage, opcache preload), env-based config, DB backups and restore
  test, error monitoring/logging. **Target: Infomaniak VPS Lite** (decided 2026-12-08, SPEC §6;
  alternative Nine Deploio): Docker Compose on the VPS, unattended security updates, nightly
  `pg_dump` + uploads to Swiss backup storage, SMTP relay on port 587 (port 25 blocked), TLS
  certificates by Caddy/FrankenPHP (DNS A/AAAA to the VPS, ports 80/443 open, certificate data on a
  volume), a simple deploy procedure (pull image, migrate, restart).
  Uploaded files (`public/uploads/`, club logos) on a persistent volume and included in backups.
- TK onboarding: short German admin guide (season setup, schedule, corrections, cup), test run with
  the TK on a staging instance using a copy of the planned 2027/28 setup.

---

## M16 – Import of the legacy data (planned 2026-12-08, implemented 2026-12-08)

Source: SQL exports (Navicat, MariaDB 10.3) of the old app in the git-ignored `reference/previous_data/`:
`ttsfs2425.sql`, `ttsfs2526.sql`, `ttsfs2627_0812.sql` (2026/27 until 08.12.2026), plus the old PHP code
(`zuerich2627/`) for the meaning of the columns. One database per season, same 15 tables in all three.
Real personal data: stays in `reference/`, never in the repo, tests or fixtures.

**Findings**
- Identifiers are stable across the seasons: licence number (`Spieler.LizNr`, max. 4444 < 5000), club
  (`Clubs.ClNr`), venue (`Spiellokale.SlNr`), contact (`Offizielle.Nummer`). `Spieler` is cumulative (524
  players over three seasons); `DelFlag = 0` = registered in that season (~160).
- Results are set counts per game only (`Spielresultate`, `E` singles / `D` doubles, e.g. 3:1) – no set
  scores, no balls. Walkover (`MMwo`) = 10:0 with 30:0 sets.
- **Only played games are stored** – no lineup, no walkovers: the old app saved the singles in the fixed
  game order and skipped every game with an absent player. A team with two players: its 3 games against the
  absent position are walkovers for the opponent (max. 7:3). **Both teams with two players** (WR 14, e.g.
  Swiss Re 2 – Swiss Re 1 2026/27: 3:6): the game between the two absent positions is not played, only 9
  points (max. 7:2). Per season: 2/1/1 matches with both teams incomplete, 20/24/6 with one team incomplete
  (2024/25, 2025/26, 2026/27 until 08.12.).
- Events (`Events.EvType`): `MM` league match, `MC` cup match, `RL` ranking tournament evening (group),
  `JT`/`TU` one-off events. RLT evenings were numbered by hand (2024/25 in blocks of 10: 201/211/221/231,
  2025/26 in blocks of 20: 201/221/241/261), so the round follows from the dates: rounds are about two
  months apart, a gap of more than three weeks starts the next one; participants with position in
  `Teilnehmer`.
- Not used: `Logs` (empty), `Spieler.Qual` (stored, never evaluated), `TTClass` (STT classification), the
  one-off events `JT`/`TU` (extra tournaments, decided 2026-12-08: ignored).

**Approach**
- Load the dumps unchanged into a temporary MariaDB (compose profile `legacy`, `make legacy-load`); one
  read-only DBAL connection `legacy` (`LEGACY_DATABASE_URL`, `pdo_mysql` in the dev image only).
- `bin/console app:legacy:import <start year> [--database=legacy_2526] [--dry-run]`, per season in order
  2024/25 → 2025/26 → 2026/27, one transaction each; writes through the entities and domain services (score
  validation, walkovers, constraints), not raw SQL. A mapping table (legacy key → new id per season) makes
  it repeatable: 2026/27 is imported again from the final export after the season.
- Mapping: clubs (`ClNr` → legacy id), venues from `Spiellokale` + `Hallentermine` (weekday, start, hall
  times), persons from `Offizielle` (captains via `MaCapt`), players + person from `Spieler`, registration
  and classification (`SFSClass`) per season for `DelFlag = 0`; league categories A–D with one group each
  (`Spielgruppen`), teams with regular players (`Mannschaften`, `Spielerstatus`), league matches with date,
  venue, lineup and games (`MMMatches`, `Events`, `Spielresultate`; set counts only, walkover (`MMwo`) →
  forfeit). **Lineup and absences are reconstructed** from the stored games: with at most one absent
  position per team only a few combinations exist, exactly one fits the stored order and players; games
  against an absent position → walkover, the game between two absent positions → not played. The total
  computed this way must equal the stored points (`MMPunkt1/2`) – deviations are listed in the report. A
  domain test for "both teams with two players" (7:2) is added; cup categories 1/2 → A/B, cup teams with seeding
  (`MCMann`), cup matches per round (`MCMatches`; bracket positions derived from the seeding – no slots or
  byes stored; lineup and absences reconstructed as in the league – e.g. 2025/26 only 14 of 23 cup matches
  have all 5 games stored); RLT groups per evening with players and games (`Events` RL, `Teilnehmer`,
  `Spielresultate`).
- **RLT categories** (decided 2026-12-08): not stored in the old data – inferred from the participants'
  classification of the season: 1–2 → Kat. 3, 3–4 → Kat. 2, from 5 → Kat. 1 (the imported categories get
  these ranges); a group whose participants fall into different categories gets the majority category and
  is listed in the report.
- **Club admin accounts** (decided 2026-12-08): each club's responsible person (`Clubs.ClTkChef` →
  `Offizielle`, always with email) of the newest imported season gets a login account (email from
  `EMail1`) as club admin of the club; matched by email, so a repeated import creates no duplicates. No
  email is sent by the import – the TK sends the login links («Anmeldelink senden») when the app goes live.
- The legacy pseudo-club "Gäste" (99, SPEC §2.1) is not imported; its players (3–6 per season, e.g. RLT
  guests) are imported as players without club registration, so their games stay.
- Broken records (e.g. results 0:0 without type, results without event) are skipped and listed in the
  report together with the counts per season.

**Limitations**: no ball-based tie-breaks for old seasons (sets and points are complete); cup bracket
positions are derived.

**Verification**: final standings of 2024/25 and 2025/26 (league tables, RLT ranking) compared with the
old pages; counts per season in the report; tests with a small fake legacy source (no real data).

**Status (2026-12-08)**: implemented in `src/Domain/LegacyImport` (`LegacyImporter`, one class per step),
command `app:legacy:import`, mapping table `legacy_import_key`; tests: `LineupReconstructorTest`,
`EveningRoundsTest`, `LegacyImporterTest` (fake source). Imported on dev: 2024/25 and 2025/26 – score of
every league and cup match and the games won/lost per league team equal the old data (2024/25: 156 league
matches incl. 3 forfeits, 21 cup matches, 27 RLT groups; 2025/26 analogous); one league match (2024/25) had
its doubles not stored and got it inferred from the totals; cup matches decided after 3 or 4 games keep the
rest as not played; the cup bracket is built like the TK's draw and every played match or walkover is put
where its teams' paths meet (the old round numbers are unreliable; 0:0 is a walkover if a team played on,
otherwise a pairing the old app filled in ahead); a match for 3rd place (between the semi-final losers) is
slot 1 of the final round and shown under the final – both 2025/26 brackets equal the old cup pages; the
2025/26 category A final ended 1:2 because the gym was closing – the team with 2
wins won (confirmed 2026-12-08), as imported (the report lists such undecided cup matches); a repeated import replaces the seasonal data and
creates no duplicates; the audit log is not written. 2026/27 can't be imported on dev, the dev fixtures
already contain that season (the import refuses a season it didn't create) – it is imported for real on
staging/production. Open: compare the RLT ranking with the old pages, staging run.

**Timing** (decided 2026-12-08): final import into production after the 2026/27 season ends (June 2027,
final export of 2026/27); if the new app takes over earlier, the then current state is imported and the
old app is switched off – the import is repeatable, so 2026/27 can be imported again until then.

---

## M16b – Import of the Bern legacy data (2026-12-13)

Source: `reference/previous_data/bern<yy><yy>.sql` (git-ignored, real personal data): 2013/14, 2014/15, 2015/16 (added 2026-12-20), 2016/17,
2017/18, 2018/19, 2020/21, 2021/22 – some seasons missing, some incomplete (dumps taken during the season, e.g.
2017/18 with 11 of 56 league results, 2020/21 with 6 of 44). Same schema as Zürich's, without `MCMatches`
(cup matches) and `Logs`. `make legacy-load` loads them as `legacy_be<yy><yy>`.

- `app:legacy:import <year> --region=be` (default `zh`; the region must exist – created in the admin); the
  default database follows the region (`legacy_2526` for Zürich, `legacy_be1314` for Bern).
- Mapping keys per region (`zh:season:2025`, `be:official:12`, …; a migration prefixed the existing ones with
  `zh:`), players remembered as `<region>:player:<licence>` (the migration added Zürich's for the players imported
  so far: licence numbers below 5000).
- Licence numbers are national, but each old app numbered on its own: a Bern number held by another person of
  another region (2: 452, 472) gets a new number from the sequence (5000+); a person with the same number and
  name in both regions stays one player (none so far). The rule "number reused for another person" (the earlier
  player loses the number) applies within a region only.
- Category S (seniors, `Spielgruppen.SgAKat`, alongside A–C with the same team numbers) → a competition of its
  own, "Seniorenmeisterschaft".
- A category's only group is "Gruppe X1" (Bern stored the group's id as its number: B2, S4).
- Regular players (`Spielerstatus`) are stored for 2014/15, 2016/17 and 2018/19, partly for 2020/21 and 2021/22,
  not at all for 2013/14 and 2017/18 – teams without them are imported without regular players.
- A season that is over never becomes current (Bern's newest imported season 2021/22 is not current).
- Clubs and venues per region (club `legacy_id` unique per region); the newest season of the region decides
  club slugs and active venues.
- Imported on dev: all eight seasons; a repeated import creates no duplicates; Zürich's import unchanged.
- Teams without slugs (decided 2026-12-13): team pages `/team/{uuid}`, feeds `/calendar/team/{uuid}.ics`
  (stable when a team is renumbered or its club renamed); the name is club short name + the league's team prefix
  (`Competition::teamPrefix`, "Mannschaftszusatz" in the competition form) + number. The season switcher finds
  the same team by club, number and prefix. Zürich 2009/10's second league phase has its own team pages now.
- A season that is over leaves out what never happened in it: groups without teams (Bern: C3 2013/14 and 2014/15,
  C1 2020/21, B1 and C1 2021/22) and a cup without any match stored (Bern 2018/19: 7 teams only). A running
  season keeps them (teams and the draw may still come). No Zürich season is affected.
- **Not imported**: the ranking tournament of 2018/19 (263 singles of 30 players stored under one undated event
  without participants – no groups or rounds; the only Bern season with tournament games).

## Polish after the import (2026-12-09/10) ✅

Found while checking the imported seasons and on the deployed app; each with tests.

- **Import fixes:** cup matches placed in the seeded bracket by their teams (the old round numbers were
  unreliable), walkovers stored as 0:0 recognised, the match for 3rd place (slot 1 of the final round);
  leftover walkover flags ignored when the totals are a real result; absent RLT players excused; the date a
  match was actually played (`EvDate1`); the import sets the current season (only seasons it created).
- **Seasons:** switcher in the breadcrumb to the same kind of page in another season
  (`/season/{season}/go/{target}`, fallbacks, no extra queries), the navigation follows the page's season
  with a notice on other seasons; season overview with key figures and a card per competition; the start
  page lists the seasons when none is current.
- **Cup:** bracket in seeded order (seed 1 top, 2 bottom), seed badges in the first round, "w.o." for
  forfeits, highlighting a team's way through the bracket (eye, click on any team line), cup teams linked
  to their place on the cup page (`#team-…`; before the draw the list of registered teams).
- **Club page:** team cards with "1. Mannschaft", a placement badge (league rank, cup placement or round
  reached: 1/8, 1/4, …) and the group link to the team's highlighted standings row.
- **Player page:** season record (singles, doubles, win rate, opponents' average classification); one game
  list per group by team match, doubles partner below the result; fixed column widths across sections.
- **Results display:** columns, balls and set scores only when entered (imported results have set counts
  only); winners in bold (match page games, match lists); "Bearbeiten" once tournament results exist.
- **Administration:** teams still to be assigned listed first; match groups link to their public page,
  account and player names to the person; season selection on all club admin season pages; the TK
  registers tournament players after the deadline; help texts for empty deadlines.
- **Look and feel:** light/dark switch in the footer, own icon (stylised scoresheet, PNGs, web manifest,
  `favicon.ico`), link previews (description and Open Graph; match pages describe the result),
  `robots.txt`, designed login e-mail with the embedded icon.
- **Accounts:** `app:user:create` links the account to an existing person with that e-mail (imported
  players).

## M17 – Elo rating ✅ (done 2026-12-11)

SPEC §2.5. `Domain/Rating`: `Elo` (STT formula, K = 15, scale 200), `RatingReplay` (pure: playing days
calculated together, decimals carried, resets, carry-over between seasons), `RatingReplayLoader` (DBAL:
open seasons locked `FOR UPDATE`, singles that count, classification history), `RatingDayWriter` (only
changed `rating_day` rows), `RatingRecalculator`, `RatingTrigger` (Doctrine listener: recalculates after
every flush touching games, matches, tournament groups/statuses, classifications, Elo ranges or seasons;
`deferred()` for the legacy import), `SeasonRatingClosing` (`close()` freezes and classifies the next
season, `freeze()` only freezes), `EloRangeTables` (own table → newest earlier → built-in STT 2026/27).
Entities `EloRange`, `RatingDay`, `StartingRating`; `Season::ratingsFrozenAt`;
`Classification::resetsRating` (max classification now 22 = A22).
Admin: "Elo-Wert zurücksetzen" in the classification form; per season "Elo-Bereiche" and "Elo-Wertung
abschliessen" (only the oldest open season). Player page: the season's Elo; career page
`/player/{id}/career` ("Karriere" next to the season tabs) with an SVG history graph across all seasons,
classification bands and a table per season (`Query/PlayerRatingQuery`, `Query/RatingGraph`). Commands `app:rating:recalculate` (repair) and
`app:rating:close <slug> [--freeze-only]` (closes all open seasons up to the given one, oldest first).

**Introduction (decided 2026-12-11):** warm up from the earliest season (2006/07): all seasons are open
and replayed in order (≈25,000 singles, under a second); before go-live
`bin/console app:rating:close zh-2026-27 --freeze-only` (and `be-2021-22` for Bern) freezes the legacy seasons without touching their
classifications; at the end of 2027/28 the TK closes it in the admin, which classifies 2028/29.

## M18 – Regions (planned 2026-12-13)

SPEC §2.9. One app and database for several regions; at first only `zh`. Two steps:

**M18a – Regions in the model and the URLs (before go-live)** ✅ (done 2026-12-13) – cheap now, but it
changes the season URLs, so it should not wait until after go-live.
- Entity `Region` (name, short name, slug), admin CRUD (TK). Migration: create `zh`, set `region_id`
  on all seasons and clubs (NOT NULL), season slugs `2026-27` → `zh-2026-27`, season name unique per
  region, `season_single_current` partial unique index per region, club `legacy_id` unique per region.
- `Season` constructor takes the region and builds the slug; `Club` gets a region (changeable by the
  TK). `CurrentSeason`/`SeasonResolver`/`SeasonSwitch`/Twig `SeasonFunctions`: "current" per region
  (no single current season any more); season selectors list only the region's seasons.
- Public: `/region/{slug}`; `/` lists all current seasons (unchanged with one region); `/clubs` grouped
  by region; club page and club iCal feed use the club's region; player page default from the latest
  registration's region; Elo ranking "active" over all regions; search ranks players of any current
  season first and shows the region with the season (only where seasons of several regions can mix).
- Club admin: registrations only for seasons of the club's region; player search stays global.
- Admin: regions CRUD (slug fixed after creation); region field and filter on seasons and clubs; season
  choices, filters and columns elsewhere show the region ("ZH 2027/28"); forms preselect a season or
  region only when there is a single one; the dashboard lists every current season with its pending
  registrations.
- Legacy import (M16): imports into region `zh`. `app:rating:close` takes the new slugs.
- Factories/`AppStory`: a region for every season and club; fixtures with a second (fake) region;
  tests for several current seasons (start page, club page, iCal, selectors).
- Existing season URLs on the deployed instance change (no redirect from the old slugs planned).
- Done as: `Region` entity + migration (`zh` created, slugs prefixed, reversible); `SeasonRepository`
  `findCurrentOf()` / `findAllCurrent()` / `findSoleCurrent()` (navigation and admin preselection with a
  single current season) / `findNewestCurrent()` (Elo table where no season is given, until M18b);
  `SeasonResolver` removed (unused). Twig `season_name` filter adds the region only when there are several.
  The "page of another season" notice links to the current season of the same region. Dev data: a second
  fake region "Region Bern (Beispiel)" with a current season, two clubs and a player who switched regions.

**M18b – Global classifications and Elo by date (before a second region plays)** ✅ (done 2026-12-13) – with
one region this changes almost no results (a player without a classification entry in a season now starts from
their latest classification instead of the lowest one).
- `classification` without `season_id` (history per player with valid-from date); lookups "in a
  season" use the season's clamped date (seeding, standings, match reports, cup seeding, tournaments,
  career page, player lists). No carry-over entry on registration any more.
- `elo_range` per season year (start year) instead of per season; `EloRangeTables` falls back to the
  newest earlier year.
- Replay over all regions: `starting_rating` per freeze date instead of per season, the replay starts
  at the latest freeze and covers all later games; `Season::ratingsFrozenAt` replaced by the global
  freeze date (+ per season "classified at"); the `FOR UPDATE` lock on open seasons becomes a global
  lock (`symfony/lock` or a lock row). `rating_day`: unique per player and day across regions – the
  season figures (Shootingstar etc.) use the season's date range and players instead of `season_id`.
- Done as: `RatingFreeze` (frozen_on, frozen_at) + `StartingRating` per freeze; `Season::ratingsClosedAt`
  (closed once, oldest first per region); the replay (`RatingReplay` with `ReplayCalendar` and
  `ReplayClassifications`) covers all regions' open seasons (ending after the latest freeze) as one timeline and
  still locks those season rows `FOR UPDATE`; `rating_day.season_id` stays – each day is attributed to a season,
  so the season figures are unchanged. `SeasonRatingClosing::close()` with a `ClosingMode` (classify and freeze,
  only one, or neither); the close dialog warns about matches without a result up to the freeze day. Migration:
  each closed season becomes a freeze up to its end with the starting ratings of the next season; Elo ranges get
  the season's start year; classifications lose the season. The factory's `season` attribute on
  classifications means "valid from the season's first day".
- `SeasonRatingClosing`: classify from the rating on the season's last day; optional freeze up to the
  season end (only forward; no "oldest first" rule); warning about matches without results before the
  freeze date. Tests with a player playing in two regions in the same season.

Later: a national region for joint tournaments (SPEC §2.9) – not part of M18.

**M19 – Reminders for overdue results** ✅ (done 2026-12-15, SPEC §2.2 "Match report entry")
- `reminder_sent_at` on `team_match` and `tournament_group` (not audited); cleared when the date changes
  (`TeamMatch::reschedule()`, `TournamentGroup::schedule()`), so a new date gets a new reminder.
- `src/Domain/Reminder/`: `ResultReminder` finds the matches and groups of the current seasons scheduled
  2–4 days before today (Europe/Zurich; the window catches up missed runs without reminding old matches)
  with nothing entered and no reminder yet; recipients: home team captain, else the home team's players
  (cup), the group leader for tournament groups; persons without e-mail are skipped. One e-mail per match
  or group (`emails/result_reminder.*.twig`) with a link to the result form; marked as reminded even
  without recipients (no retry).
- Command `app:reminders:send` (`--dry-run`), refuses on the test site (`TEST_SITE=1`); systemd timer
  `ttdb-reminders.timer` daily at 09:00 on production (`docs/operations.md`).
- Admin dashboard: overdue results of the current seasons (more than 48 h after the date, nothing entered),
  oldest first, with the link to the result form and the reminder status ("erinnert am …", "keine
  E-Mail-Adresse").
- Tests: recipients and the date window, the command (sent e-mails, dry run, test site), the dashboard list.

**M20 – Photo of a tournament group's sheet** ✅ (done 2026-12-16, SPEC §2.3)
- Shared with the league upload (M13): `ScoresheetUploadForm` (button, validation, rate limit), `PhotoRecognizer`
  (temporary photo, usage log), `PendingScoresheets` (prefill in the session until saved), `ScoresheetStorage`.
- Own: `GroupSheetPrompt`/`-Context`/`-Reading`/`-ReadingParser` in `Domain/Scoresheet`, `GroupScoresheetImport` and
  `GroupScoresheetPrefill` (mapping and checks) in `Form/Tournament`, entity `TournamentGroupScoresheet`,
  `TournamentGroupPhotoController`.
- Tested with a fake reader only. Open: try it with real filled-in sheets; `app:scoresheet:evaluate` covers
  league sheets only.

**M21 – Changing an entered report for 30 minutes; saving certain photo readings directly** ✅ (done 2026-12-18,
SPEC §2.2.3/§2.2.4)
- `TeamMatch::amendableUntil()`/`isAmendableBy()`: the user who entered the report, 30 minutes from `enteredAt`
  (not restarted by a change), not after a TK change since the entry; `MatchVoter::AMEND`,
  `MatchReporter::amend()` (keeps `enteredAt`, no `adminChanged*`). A save after the deadline: error message
  instead of 403. Match page "Bearbeiten (bis 23:30)", the deadline in the flash and on the edit page (with the
  saved photo).
- `Form/Match/MatchReportEntry`: saving the report form (first entry, change or TK correction, attaching the
  photo) for `MatchController`, and `saveFromPhoto()` for the upload: saved right away when the match has no
  result, nothing is uncertain, no warnings, no "Unbekannter Spieler" and the validation passes.
- Tournament groups: not yet (their games would need `entered_by`/`entered_at`).

**M22 – No-show in the report form; walkovers and forfeits in the totals** ✅ (done 2026-12-18, SPEC §2.2)
- Report form, folded into "Eine Mannschaft ist nicht angetreten?": select "Nicht angetreten" – / Gastmannschaft / Heimmannschaft (`MatchReportData::$noShow`, players
  only required when played – validation group); a no-show is saved as a forfeit without lineup and games
  (`MatchReport::noShow()`, `MatchReporter`), lineup and games hidden (`match_outcome_controller.js`).
  Remarks shown for forfeits too.
- Totals: a walkover 33:0 balls when the match has ball points (`MatchFormat::WALKOVER_BALLS`, match page and
  standings); forfeits and withdrawn teams as all games walkovers (30:0 sets; 330:0 balls in groups with
  balls), ignoring stored games (`StandingsQuery`).
- Not done: tournament walkovers (group ranking), a dashboard list of no-shows for the TK (fines).

**M23 – Tournament groups: live entry, 30 minutes after completing, direct save from a photo** ✅ (done 2026-12-18,
SPEC §2.3 "Results" and "Photo")
- Migration: `tournament_group.entered_by_id`, `entered_at` (the save that completed it), `admin_changed_by_id`,
  `admin_changed_at` (FKs `ON DELETE SET NULL`).
- `TournamentGroup`: `isLive(now)` (not complete and before date + 12 h), `markEntered()` / `markChangedByAdmin()`,
  `amendableUntil()` / `isAmendableBy(user, now)` as in `TeamMatch` (30 minutes from `entered_at`, not after a
  TK change since). The 12 hours and 30 minutes as constants.
- `TournamentGroupVoter`: REPORT = live, or nothing entered (after the 12 h), season not over; AMEND = the
  30 minutes; EDIT = TK. `ScoresheetUploadForm::forGroup()` and the photo controller follow them.
- Result form (`GroupResultType`, `TournamentController::edit`): no read-only rows for users; hidden original
  value per row; saving applies only changed rows, a row changed meanwhile by someone else → error, nothing
  saved. After the live phase (nothing entered, or the 30 minutes) a save must leave the group complete
  (form error otherwise). The save that completes the group sets `entered_*` (users); TK saves set
  `admin_changed_*`. Statuses stay TK-only.
- Photo (`TournamentGroupPhotoController`): save right away when the reading completes the group, nothing is
  uncertain/invalid, no warnings and it agrees with all entered games; otherwise prefill as before.
- Group page: "Erfasst von … / Geändert von … (TK)", button "Resultate erfassen" / "Bearbeiten (bis HH:MM)" /
  "Bearbeiten"; flash with the deadline after completing.
- Tests: the phases with `MockClock` (live partial saves and changes, completion → 30 minutes for that user
  only, after 12 h: empty → whole group only, partial → TK only), concurrent saves (other row kept, same row
  conflict), TK change ends the window, direct save from a photo and its exceptions.
- Done as planned: `GroupEntryRules` (live / open), `GroupResultEntry` (saving, also from a photo),
  `GroupResultChanges` (changed rows via a base64 hidden field of the loaded keys, `GameInputData::key()`),
  `TournamentScoring::missing()`. A photo prefill still keeps the entered games for users (TK: photo values).
- TK section on the group edit page (`GroupAdminType`/`GroupAdminData`/`GroupAdminChanges`): evening, venue,
  group leader, statuses (moved out of the results form), recorded as a TK change.

**M24 – Tournament groups: simpler edit rules** ✅ (done 2026-12-18, SPEC §2.3 "Results")
- One rule instead of phases: open while nothing is entered; incomplete → until max(date + 24 h, first entry
  + 30 min); complete → until completion + 30 min (a user's save); afterwards the TK. Anyone may edit while
  open; no whole-group save, no "must stay complete", no per-user window, a TK change doesn't close it.
- Migration: `tournament_group.completed_at`; `entered_by/at` now the first entry (set once).
- `GroupEntryRules::openUntil()` (deadline or null = no entry yet) and `isOpen()`; `TournamentGroupVoter`:
  REPORT = published, season not over, open; AMEND removed for groups. `TournamentGroup::markEntered()` only
  the first time, `markCompleted()` / clearing on a TK completion; `amendableUntil()`/`isAmendableBy()` go.
- `GroupResultEntry`: drop `leavesValidState()` and `tournament.complete_required`; record first entry and
  completion. Texts: help and button with the deadline, one "closed" message.
- Tests: rewrite `GroupResultEntryTest` for the new rule (evening, late first entry, completion closes after 30
  minutes, incomplete after 24 h → TK, TK completion opens nothing); photo tests keep working.

**M25 – Local draft and offline entry of the result forms** ✅ (done 2026-12-19; planned 2026-12-18/19, SPEC §2.2.3 "Local draft and
offline entry"), in three independently useful steps:
1. **Local draft and notice**: Stimulus controller `form_draft_controller.js` on the match report form and the
   tournament group result form: on every input (debounced) the fields go to `localStorage` under
   `draft:<form>:<id>` with a timestamp and the server state's version (a hash of the rendered values / the
   group's `loaded` field, as a data attribute). On connect: test write → show the notice (else the warning);
   no draft → nothing; same version and no photo prefill → restore with "Verwerfen"; otherwise "Wiederherstellen"
   / "Verwerfen". Restoring sets values and dispatches `input`/`change` (autocomplete selects, no-show toggle,
   set-score expansion). Live status "Entwurf gespeichert um …". Clearing on `turbo:submit-end` with success and
   on "Verwerfen". `turbo:fetch-request-error` → the "Keine Internetverbindung" message.
2. **Stateless CSRF tokens** for `match_report` and `group_result` (`stateless_token_ids`, the existing
   `csrf_protection_controller`); test that a save works without the session's token.
3. **Service worker** (`/sw.js` via a route, `Cache-Control: no-cache`, `Service-Worker-Allowed`), registered
   only on the two result forms with the scopes `/match/` and `/tournament-group/`; navigation preload;
   network first for `…/edit` (stored without flash messages), cache first for `/assets/…` (versioned) and icons;
   after registering, the page posts its own URL and asset URLs to the worker (the first load isn't controlled
   yet); other requests pass through; old caches removed on activation (version) and on logout (the logout page
   clears them). Offline banner from `online`/`offline` events.
- Tests: rendered data attributes, texts and draft keys, stateless token, the `/sw.js` route and headers; manual
  checks in airplane mode on iOS Safari and Android Chrome (no browser tests in the project yet).
- Done: `form_draft_controller.js`, `offline_controller.js`, `public/sw.js` (a static file instead of a route:
  browsers check the worker script for updates bypassing the HTTP cache), `templates/_form_draft.html.twig`; the
  CSRF tokens were already stateless (`submit`), `csrf_protection_controller.js` now loaded eagerly (offline).
  A form shown after a rejected save adopts the server's values as the draft (found in the browser check: a
  restore hid the conflict). Logged out: `app.js` deletes the offline copies (`body[data-signed-in]`).
  Checked with Playwright (throwaway script, fake fixtures in a scratch database): draft, reload, offline reload
  from the worker, offline save message, discard, autocomplete select, folded no-show, ask on a changed server
  state, group conflict. Still open: a check on real iOS Safari / Android Chrome devices.

**M26 – E-mail when a result is entered** ✅ (done 2026-12-23; planned 2026-12-20, reduced to the e-mail: no
confirmation or objection in the app; SPEC §2.2.3 "E-mail when a result is entered", §2.3 "E-mail when a group is complete"):
- `src/Domain/ResultNotification/ResultNotifier` for matches and tournament groups: recipients (match: both
  captains, else the team's players; group: all its players) without the person who entered the result, without
  duplicates and persons without e-mail; one e-mail with the sender address in "To" and all of them as
  recipients of an explicit `Envelope` (`MailerInterface::send($email, $envelope)`) – a BCC without a copy to the
  no-reply mailbox (`emails/result_entered.*.twig`, `emails/group_completed.*.twig`), none without recipients;
  nothing once the season is over; a `TransportExceptionInterface` is logged, the save succeeds.
- Called after the flush: matches from `Form/Match/MatchReportEntry::save()` (also reached by `saveFromPhoto()`) for
  a first entry (`MatchReporter::enter()`), not on amend/correct; groups from `GroupResultEntry::save()` and
  `saveFromPhoto()` and the TK's status changes (`GroupAdminChanges`), when the group was incomplete before, is
  complete now and `completed_at` was null before the save (read it before `record()`, which sets it).
- No migration, route or voter: `completed_at` stays as it is (null for a completion by the TK, which opens nothing
  for users). Accepted: a group completed by the TK, emptied and completed again sends a second e-mail.
- Help: `docs/resultate-anleitung.md` (who gets an e-mail; errors by e-mail to the TK).
- Tests: matches – entered by a captain, a player, somebody else and the TK; cup teams without captain; one person for
  both teams; first entry and direct save from a photo send, a change and a TK correction don't. Groups – a partial
  save sends nothing; completion by a player, somebody else, the TK, from a photo and by a status change; a change or
  completing again sends none. Both – e-mail content and link, season over, failed mail transport doesn't fail the
  save.

**M27 – Cup: arranging the match date** (planned 2026-12-25, SPEC §2.4 "Arranging the date"), in independently useful
steps:
1. **Contacts and agreed date** ✅ (done 2026-12-25): phone and e-mail of both teams' players on the cup match page (`CONTACT_DATA_VIEW`);
   `/match/{uuid}/dates` with the form for an agreed date and venue; `MatchVoter::ARRANGE_DATE` (published cup match
   with two teams, any round, no result, no date set by the TK, season not over; registered players,
   club admins of both clubs, TK); saving through `MatchScheduler::reschedule()`; e-mail to the other team; dashboard
   list of the cup matches without a date.
   - `TeamMatch::dateAgreed`: whether the teams agreed the date; the TK changing the date clears it, a changed pairing
     (`pairCupTeams()`) drops only an agreed date (not in the schedule history: the new pairing wasn't postponed; it is
     in the audit log).
   - `Domain/MatchDate` (`MatchDateAgreement`, `MatchDateNotifier`), `MatchDateController`, `MatchDateType` with all active
     venues in groups (`MatchVenueChoices`); `Domain/Notification/GroupMailer`: sending shared with `ResultNotifier`.
2. **Proposals** ✅ (done 2026-12-25): entities `MatchDateProposal` and `MatchDateOption` (partial unique indexes: one open
   per match, one accepted date per proposal), `MatchDateProposals` (propose, accept, decline, withdraw; every change locks
   and reloads the match, so a replaced or answered proposal can't be accepted), `ActingTeam` (for which team a user
   proposes), `MatchVoter::PROPOSE_DATE`, `MatchDateProposalVoter` (answer, withdraw), `MatchDateWarnings`; `TeamMatch` ends
   an open proposal with a new date, a result, a cancellation or a changed pairing. The dates page has the open proposal,
   the proposal form (six rows, the empty ones ignored) and the form for an agreed date.
3. **Pairing e-mail** ✅ (done 2026-12-25): `PairingAnnouncement` after the flush of a publication (`CategoryCrudController`)
   and of every saved result (`MatchReportEntry`, TK changes in `MatchController`); `TeamMatch::pairingAnnouncedAt`, reset
   by `pairCupTeams()`, makes it once per pairing (the migration marks the pairings of published brackets).
4. **Deadlines** ✅ (done 2026-12-25): `CupRound` (bracket, number, last day; `Category::changeRoundDeadline()`),
   `CupRoundDeadlinesType` on the draw page, `TeamMatch::playBy()`, warnings, dashboard. Open: a reminder for matches
   without a date.
- Help: `docs/resultate-anleitung.md` (arranging the date), `docs/tk-anleitung.md` (accounts for cup players, dashboard).
- Tests: who may see, propose and answer (own team's proposal, other cup team, substitute, anonymous, club admin of
  both teams); replaced and already answered proposal; TK date locks; changed pairing; no pairing e-mail for a semi-final; e-mails; calendar feed
  and reminder work with an agreed date.

**M28 – Rescheduling league and cup matches** ✅ (done 2026-12-25, SPEC §2.2.5): the M27 proposals for every match.
- `TeamMatch`: `isDateArrangeable()` without the cup condition and without the TK lock; `hasValidDate()` (date set, not `Postponed`) decides between proposing and rescheduling.
  `dateAgreed` stays: a changed cup pairing drops only a date the teams agreed.
- `MatchDateAgreement::enter()` and the direct form only without a valid date, checked again under the lock.
- `ActingTeam` / `Team::isRepresentedBy()`: also the captain.
- `MatchVoter`: `ARRANGE_DATE`, `PROPOSE_DATE` for league matches of a published schedule.
- Texts and e-mails by whether there was a date; button on the league match page.
- `MatchDateNotifier`: e-mail to all accounts with the TK permission when the teams move a match that had a date.
- No migration: `match_date_proposal` isn't tied to the cup.
- Help: `docs/resultate-anleitung.md`, `docs/tk-anleitung.md`. The cup rule "Hat die TK den Termin festgelegt, ändert ihn
  nur die TK" changes there.
- Tests: league request, accept, decline, withdraw; captain who isn't a player; no direct entry with a date (form and
  forged POST), possible again when postponed; TK date moved by request; overdue match; draft schedule; substitute and
  outsider; schedule history, calendar and reminder; e-mail wording; TK e-mail (moved, not for a first date or
  a change by the TK, not to the person who caused it); adapt the M27 tests that enter a second date.

**M29 – Results only by the people involved** ✅ (done 2026-12-25, SPEC §3): before, any logged-in user entered any result.
- Matches (`MatchParticipants`): players registered for one of the two clubs in the season, captains, club admins, TK.
- Tournament groups (`GroupParticipants`): players of the group, admins of their clubs, TK.
- Both used by the voters' `REPORT`, so form, photo upload and buttons follow. No explanation for others: no button; the
  edit page (reached by the sign-in hint) leads back to the match or group. Changes within 30 minutes stay as they were.

**M30 – Accounts of players without the TK** ✅ (done 2026-12-26, SPEC §3)
- A person's e-mail is unique; club admins maintain e-mail and mobile number of their players (`PlayerRegistrationVoter`).
- `PlayerAccountCreator`, used by `LoginLinkSender`: account at the first login of a registered player or captain;
  e-mail without a link for a contact address whose account has another login.

## Later versions (not in v1, design must not block them)

- Legacy data import: planned as M16 (above).
- Ranking tournament (§2.3), individual championships & other tournaments (§2.6).
- Non-blocking rule-violation warnings (substitute limits, regular players in lower teams, §2.2).
- Decision matches (WR 15), PDF match sheets for league and cup (tournament groups: done 2026-12-16).
- Same edit window for league/cup reports as for tournament groups (idea 2026-12-18): open until the later of
  date + 24 h and first entry + 30 min, once complete 30 minutes after completing, for anybody, a TK change
  doesn't close it; one shared rule/implementation (an embeddable entry record for `TeamMatch` and
  `TournamentGroup`, removing `MatchVoter::AMEND`).
- Partly saved league/cup reports on the server (idea 2026-12-18): a "partly entered" state (lineup and some games
  stored while the match has no result; "nicht angetreten" stored explicitly instead of a missing position),
  completeness checks, row-wise saving as for groups, provisional match page, standings/cup/Elo only on
  completion. Only needed for entering on several devices or a live score for spectators – the local draft
  (M25) covers one device.

## Open decisions to take during implementation

| Decision | When | Default if not decided |
|---|---|---|
| ~~EasyAdmin vs. custom admin for CRUD screens~~ | decided | EasyAdmin for simple CRUD, custom pages for workflows |
| ~~Production hosting/deployment~~ | decided 2026-12-08 | Infomaniak VPS Lite (alternative: Nine Deploio), SPEC §6 |
| ~~Legacy data source~~ | decided 2026-12-08 | SQL exports of the old app, 2024/25–2026/27 (M16) |
