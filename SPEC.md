# TTDB Zürich – Modern Results Service: Specification

Status: **v1.8** – agreed specification for v1. Remaining ❓ concern later versions only.

Rules source: *Wettspielreglement Tischtennis, Ausgabe 2019* (WR, `docs/wettspielreglement-2019.pdf`)
plus later amendments (e.g. OV 2025). References like "WR 14.1" = Artikel 14 Absatz 1.

## 1. Purpose & Context

A modern replacement for the results database of the **SFFS Tischtennis Region Zürich**
(Schweizerischer Firmen- und Freizeitsport, table tennis, Zurich region), currently at
<https://www.zuerich.ttdb.ch/> (legacy PHP/Apache app, ~2007 era, HTML tables, Latin-1/UTF-8 mixed).

The service publishes fixtures, results, standings, players and classifications for the
company-sports table tennis competitions, and lets clubs enter match reports.

### 1.1 Legacy app — observed features (season 26/27)

| Legacy page | Content |
|---|---|
| `index` | News/announcements (free text, maintained by TK), links to rules PDF, archives, external Etherpad/forms |
| `uebersicht_mm.php` | Standings tables of the team championship (Gruppe A–D) |
| `res_kat.php?MKat=n` | Full fixture list/results of a group (match no., date, home – away, score or start time, link to details) |
| `res_mann.php?MKat&MClNr&MNr` | Fixtures of one team + registered players + usage statistics (per player per match: G=gemeldet, S=played, E=Ersatz/substitute, -=not played) |
| `mreport1.php?EvNr=n` | Match report: lineup (3 vs 3 with classification), 9 singles + 1 doubles with set score (e.g. 3:1) |
| `clubs.php` | Clubs: club no., TK-Chef (club contact), venues (day, start time, which teams play there), teams |
| `lokal.php` | Venue: name, club, weekday, hall open/close, address, phone |
| `mannschaft.php` | Team captains per team |
| `person.php` | Contact details (company, address, phones, emails) – currently rendered empty publicly |
| `showlizall.php` / `showliz.php` / `showliztotal.php` | Player lists per club / alphabetical: name, licence no., classification, club |
| `res_spieler*.php` | Player stats: teams played in, record vs. each opponent classification (wins/losses + cumulative balance), match count by competition (MM / RL / MC), list of all individual games |
| `rangliste.php`, `res_rang.php` | Ranking tournament (Ranglistenturnier): rounds (date ranges), categories 1–3, groups of 3–6 players playing round robin; table (club, name, class, wins, set ratio), games, points per placement, cumulative total; per-group PDF "MB" (Matchblatt) |
| `show_cup.php` | Team cup entry/seeding list: Kategorie A / B, 2-player teams, seeded by sum of classifications |
| `cup_a.php`, `cup_b.php` | Cup knockout brackets (pasted Excel HTML!), home right marked with `*`, deadlines |
| `adminc/matchinputc.php` | Match report entry by clubs (HTTP Basic Auth) |
| Archives | One full static copy per season (`zuerich2526.ttdb.ch`, `archiv.ttdb.ch/zuerich2425`, …) |

Pain points of the legacy app (to address): no mobile layout, frames, Excel-generated brackets,
encoding issues, no per-user login, archives as separate copies, no direct links/search,
manual standings/PDFs.

## 2. Domain Model

### 2.1 Core entities

- **Season** – e.g. `2026/27` (runs ~August to May). All competition data is scoped to a season;
  past seasons remain browsable in the same app (replaces separate archive sites).
  Seasons belong to a **region** (§2.9). Exactly one season per region is **current** ("aktuell"): the season being played, which the public site shows
  by default (home page, navigation, default of season selectors, club iCal feed) and which the
  admin preselects. A new season can be created and prepared beforehand – clubs register teams for it
  until its registration deadline (Meldeschluss) and players until its late registration deadline
  (Nachmeldungen are for players only) – and is made current by the TK at season start
  (action "Als aktuelle Saison setzen", not a form field, because it also unsets the previous season of the region).
- **Club (Verein)** – region (§2.9), name (e.g. "TTC Swiss Life"), short name used for
  teams ("Swiss Life"), contact persons = its club admins (see Person). The legacy pseudo-club "Gäste" (99) is
  **not** carried over.
  WR 5 combined teams of two clubs: **not supported in v1** (rare; TK can model as one club if needed).
- **Venue (Spiellokal)** – name, address (street, ZIP, city), phone, weekday, hall opening/closing
  time, default match start time; belongs to a club (not season-scoped; an `active` flag hides venues no longer in use); teams assigned to it.
- **Person** – name, contact data (company, department, address, phones, emails) – private.
  An **e-mail address belongs to one person only** (decided 2026-12-26; optional, stored lowercase): it identifies the
  person, e.g. a "new" player who is already recorded. Persons sharing a mailbox: only one of them can have it. The
  legacy import leaves the address with the first person and notes the others in its report.
  Roles: player, captain, club admin, TK member/admin. **Club admin** is a permission in the app:
  a club can have several. It is independent of a person's role in the club – the club's TK-Chef
  (club contact in the league) is often one of its club admins, but not necessarily the only one.
- **Player licence** – SFFS licence number (e.g. 4279, stable across seasons; **auto-assigned by the
  app** as the next free number **when the TK confirms the registration** – sequence **starts at
  5000** (all legacy numbers are below 4500), so a later legacy import doesn't collide; per WR 29.1 the player is
  eligible from then on. Registration status: `Pending` (entered by a club admin) → `Confirmed` (TK)), club per season
  (WR 27.2: only one club per season), **classification (Klassierung)** per season (integer,
  observed range 1–12; higher = stronger; same numbers as the STT classes D1–A22, §2.5), gender and birth year (needed for Damen/Senioren/
  Veteranen categories, WR 24 – only needed later, optional in v1), eligibility status.
  - WR 27: clubs register players before the season (Meldeliste) by a deadline set by the TK;
    late registrations allowed until **31 January**; after that no new eligibility for the season.
    In the app, clubs can register players for every season whose late registration deadline has not
    passed (default selection: the newest such season); afterwards only the TK. Clubs can withdraw
    their registrations as long as the TK has not confirmed them. Ways to register: carry over last
    season's players (several at once), register a player who played before (any club), or enter a
    new player with a provisional classification.
  - WR 28: returning players are classified by the TK; new players are classified by their club
    (STT classification adopted if available) → **provisional** until confirmed by the TK.
  - WR 30: not eligible if not registered, no licence number, suspended or boycotted.
- **Team (Mannschaft)** – club + number ("Swiss Life 1"), season, group, captain (chosen by the club among
  its players of the season; the TK can set any **person**, not necessarily a player),
  registered (gemeldete) players.

### 2.2 Team championship (Mannschaftsmeisterschaft, MM)

- **Categories (Stärkeklassen)** A, B, C, D, … (WR 11). Every category except A *may* be split into
  **groups** (e.g. C1, C2). Today each category has exactly one group (legacy shows "Gruppe A1").
  Model: Category → 1..n Groups; standings per group.
- Assignment of teams to categories by TK, based on last season's standings (WR 11.3/11.5).
  **Max. 2 teams of the same club per category**, except the lowest category (WR 11.4) – TK's
  responsibility; at most a non-blocking hint in the admin.
- Group of ~7 teams, **double round robin** (Vor- und Rückrunde, WR 13.1) → 12 matches per team, 42 per group.
- Winner of category A = **Regionalmeister** (WR 16), qualifies for the Swiss team championship.
- **Team withdrawal** after entry deadline (WR 13.3): all its matches are scored 0:10 (counted like a forfeit: 30:0 sets, 330:0 balls), team is placed
  last and relegated. Its matches stay in the schedule (they carry the 0:10 in the standings – they must not
  be cancelled), marked "zurückgezogen" in match lists and on the match page. A team withdrawn before the
  schedule is generated gets no matches (the ranking of the others is the same; their point totals lack
  the 0:10 wins). The schedule review is based on the generated schedule, so later withdrawals don't
  change the Vorrunde/Rückrunde boundary or the round-order wishes.
- **Promotion/relegation** between categories for the next season: **TK assigns teams to
  categories/groups manually** when setting up the new season (no automation; last season's final
  standings are on the public league pages – not repeated in the admin, decided 2026-12-08). To show
  what is at stake, the TK sets per group the number of **promotion and relegation places** (default 0);
  the standings mark them (green/red bar at the row start, explained on hover – no legend; a withdrawn team is always in
  the relegation zone, WR 13.3; zones never overlap). Display only – the assignment stays manual.
- **Match (Begegnung)**: date, start time, venue (home team's), home team, away team.
- **Match format** (WR 14.1, fixed for the league entry form): 3 vs 3 players, **9 singles + 1 doubles
  = 10 games**, each best of 5 (3 sets to win). Home players A, B, C – away players X, Y, Z.
  Order may never be changed (WR 14.3):

  | # | 1 | 2 | 3 | 4 | 5 | 6 | **7** | 8 | 9 | 10 |
  |---|---|---|---|---|---|---|---|---|---|---|
  | Game | A–X | B–Y | C–Z | B–X | A–Z | C–Y | **Doubles** | B–Z | C–X | A–Y |

  **Doubles players are chosen freely**: they need not be among A, B, C / X, Y, Z. A doubles pair
  can be two singles players, one singles player + an extra doubles-only player, or two
  doubles-only players. So a team may use 3–5 players in a match.
  **Decided**: new app follows the WR order (doubles = game 7), as in the STT/OTTV report example
  (see 2.2.1); the legacy app's "doubles last" display is not kept.
- **Incomplete teams** (WR 14.2): a team may play with only 2 players; a 3rd listed player arriving
  later may join, but skipped games count as lost. A team playing with 2 can win at most 7:3; if both
  play with 2, max. 7:2 (one game not played at all). → games need a **status**: `Played`,
  `Walkover` (w.o.), `NotPlayed`. A walkover counts as **3:0 sets and 33:0 balls** (11:0 per set) in the
  totals, without set scores of its own (STT example: "Hinnen, Oliver (wo)" → 3:0 sets, 1:0 games, no set
  points shown, but included in the totals 21:10 sets and 310:232 balls – 277 + 33; corrected 2026-12-18).
  The balls of a walkover only count when the match has ball points (imported results have set counts
  only: no balls at all).
- **Forfeit** (WR 31/33): match not played / not finished by a team's fault → **0:10**. Also 0:10
  if a not-eligible player was used (all games of that player lost, WR 31.2), and for the home club
  if no result is entered 16 days after a postponed date without approval (WR 10.2).
  All of these are **set manually by the TK** (nothing automatic in v1) – except a team that **did not
  turn up** or wasn't ready to play 15 minutes after the start (WR 8.2/31.1): whoever enters the report
  chooses "Nicht angetreten: Gast-/Heimmannschaft" (a select, empty by default) instead of the lineup and games (decided 2026-12-18; the
  30-minute change window applies, 2.2.3). Both teams absent: only the TK.
  **A forfeit counts as if every game was a walkover** (decided 2026-12-18, WR 40 – WR 33 only fixes the
  games): 30:0 sets and 330:0 balls (cup 15:0 and 165:0), so not turning up never improves the set or ball
  ratio; stored games (the TK's forfeit over a report) are ignored. The balls only in groups where balls
  are known (any match with ball points; imported groups have none). Both at fault: 0:0.
  → match has a status: `Scheduled`, `Played`, `Forfeit(home|away|both)`, `Postponed`, `Cancelled`;
  TK can set a forfeit with a public note. Partial forfeits (single games lost, WR 31.1/31.2) are
  done by the TK editing the games (status `Walkover`).
- **Postponements** (WR 10): bringing forward = both teams agree, TK informed; postponing <14 days =
  both agree + inform Technischer Leiter; >14 days needs TK approval. In the app the two teams agree on a new
  date by a **reschedule request** (2.2.5; the 14-day rule is not checked there); without the other
  team's consent only the TK changes a date. Whoever enters the report records the date the match was
  actually played (2.2.3). Every change is kept in a
  **schedule history** (old/new date, who, when) and shown on the match ("verschoben vom …").
- **Start time**: default per venue (usually 20:00, WR 8.1); 15 min tolerance.
- **Storage is format-agnostic**: a match has N games (ordered, each `Single` or `Double`, with
  1–2 players per side), each game has N sets. **Each game references its players directly**
  (no hard coupling to lineup positions); lineup positions (A/B/C, X/Y/Z) are stored for the singles
  players to render the report, doubles players are just selected players. Nothing in the schema assumes 10 games, 3 players
  or best-of-5. The *format* (number of players per side, game order/pairings, doubles, best-of-N)
  is a code-level definition (e.g. a `MatchFormat` enum/class) bound to the competition type; the
  entry form is generated from it. Changing the format later = new/changed format definition
  (form rows, player selection), no schema change.
- **Ball points per set are optional.** Entry form offers either per-set points (11:7, 9:11, …;
  set score derived) or only the game's set score (3:1). Legacy/imported data has set scores only.
  For the ball-difference tie-breaker, missing ball points count as 0.
  **Validation (strict ITTF)** when ball points are entered: a set is won by reaching 11 with at
  least 2 points lead (11:x with x ≤ 9, or deuce 12:10, 13:11, …); a game ends as soon as one side has
  3 sets (no further sets allowed). Set-score-only entry: one side exactly 3, the other 0–2.
  Walkover games have no sets (counted 3:0). Format-specific (best-of-N, points per set) values come
  from the `MatchFormat` definition.
- **Match result** = games won, e.g. 7:3 or 5:5 (draws possible). All 10 games are always played.
- **Rule set (one setting per group)** — enum **`RuleSet`**, chosen when the group is created
  (default **`Firmensport`**). It determines both the match points and the ranking order:

  | | `Firmensport` (WR 14.4, default) | `Stt` (Swiss Table Tennis) |
  |---|---|---|
  | Match points | games won (7:3 → 7 and 3 points) | by games won: 0–2 → 0, 3–4 → 1, 5 → 2, 6–7 → 3, 8–10 → 4 (5:5 → 2:2, 6:4 → 3:1, 8:2 → 4:0) |
  | Ranking | 1. points; 2. for teams with equal points, a **mini-table of their matches against each other** (first and second half): a) game difference, b) set difference, c) ball difference | 1. points; 2. game difference; 3. set difference; 4. ball difference – all over all matches |

  - Teams equal on all criteria **share the rank** (the decision matches that both rule sets then
    prescribe are not part of the app, see below).
  - Firmensport mini-table: computed **once** for all teams with equal points; teams still equal in
    it share the rank (no further re-comparison of a remaining subgroup – the WR does not prescribe one).
  - Differences, not ratios (the WR says "Verhältnis"; decided to use differences like STT).
  - Implemented as enum methods (points per match result, ranking) so a further rule set can be added.
- **Standings** columns: rank, team, matches played ("Bg."), won / drawn / lost (hidden on small screens,
  so the table fits without scrolling), games won:lost, points.
  Sets won:lost and balls won:lost are **not shown as columns**, but appear with their difference
  ("Sätze 122:3 (+119)") as a **tooltip on the games cell** (hover on desktop; tap/focus on mobile – must be
  accessible, not hover-only).
- **Decision matches (Entscheidungsspiele, WR 15)**: **not in v1** (rare; TK communicates the outcome
  via the start page text). Later: extra match type in a group, excluded from regular standings.
- **Player usage & eligibility** (WR 12): per team the club registers **3 regular players
  (Stammspieler)** by a TK deadline. Per match the lineup can change within these rules:
  - Regular players of a higher team are **not eligible for lower teams** of the same club (12.2).
  - A substitute (Ersatz) may substitute in **only one team** (12.4).
  - A substitute may play max. **2× (WR 2019) / 3× (OV 2025 amendment, legacy homepage)** in a team;
    after the limit he becomes bound to that team (12.5). → limit configurable per season.
  - Categories B + C: substitute may play in the same category, but only in a team with a
    "tieferen Mannschaftsnummer" (12.7) (reference only – not enforced in v1).
  - Category D: substitutes within D regardless of team number (12.8).
  - No requirement to play in a higher category anymore (12.6).
  - **Player usage** on the team page: all players who played for the team in the season,
    **Stammspieler** (the team's regular players, also listed with 0 matches) and **Ersatzspieler**
    (anyone else who played for the team) visually distinguished. Per player: number of **team matches**
    played for this team and the **singles score** (games won:lost). Below, the **doubles pairs** that
    played for the team with their number of doubles and score (won:lost). Walkovers and games not
    played do not count in the scores (a player at a position counts as having played the match);
    unknown players are not listed (a doubles pair with an unknown player neither). No "Rang" ("1.2")
    and no per-match G/S/E grid as on the old site.
  - **Decided: no rule enforcement in v1.** Eligibility rules (substitute limits, regular players in
    lower teams, cup point caps, …) **never prevent saving** a result, and v1 does **not detect**
    violations at all. The TK checks manually (helped by the public player usage per team) and edits
    the result, e.g. sets a forfeit. Automatic detection/warnings may come in a later version
    (non-blocking only).

#### 2.2.1 League match report (Matchblatt) – layout & content

Modelled on the STT/OTTV match sheet example (`reference/Match report example STT.pdf`, click-tt/nuLiga style).
The same structure is used for the **entry form** and the **public report page**.
**No PDF export in v1** (a basic print stylesheet is nice-to-have).

1. **Header**: competition + season ("Mannschaftsmeisterschaft 2027/28"), category/group
   ("Kategorie A, Gruppe A1"), match status if not regular (e.g. "Forfait",
   "verschoben"); no approval status ("genehmigt") since there is no approval workflow. "Home : Away – 7 : 3", date and start time, venue.
2. **Lineups**, side by side: position (A, B, C / X, Y, Z), "Name, Vorname",
   classification; plus the doubles pair per side ("Doppel: Name/Name, Kl./Kl.") – may include
   players not in A–C / X–Z.
3. **Games table**: per row: game label (A-X, B-Y, C-Z, B-X, A-Z, C-Y, Doppel, B-Z, C-X, A-Y), home
   player(s), away player(s), set 1–5 points ("11:5"), sets ("3:1"), games ("1:0"). Walkover marked
   "(wo)" behind the absent player. Doubles row shows both players per side.
4. **Totals**: balls ("Bälle: 310:232"), sets ("21:10"), games ("7:3" = match result).
5. **Match info**: start and end time, free-text remarks (e.g. "X ist 25 Minuten zu spät erschienen",
   "unter Protest").
   (The STT checklist – jerseys, court boundaries, scoreboards – is **not** used.)
6. **Audit footer**: "Letzte Änderung Verein: dd.mm.yy hh:mm", "Letzte Änderung Admin: …".

**Entry form UX**: select the 3 singles players per side and the 2 doubles players per side, each a
free selection from the club's registered players for the season (no eligibility checks). Each player
field is an **autocomplete select** (Symfony UX Autocomplete, all options in the page – no lazy loading;
a plain select without JavaScript) with the groups **Stammspieler** (the team's regular players),
**Eingesetzte Spieler** (already played for the team), **Ersatzspieler** (the club's other registered
players) and **Sonstiges** ("Unbekannter Spieler", "Nicht angetreten"); the licence number is shown on
the right and can be typed to find a player. On touch devices the phone's keyboard stays closed; «In der Liste suchen» above
the options opens it (2026-12-30, all autocomplete selects). If the player who actually played cannot be found, the user selects
**"Unbekannter Spieler"**; if nobody played at a position, **"Nicht angetreten"** (see 2.2.2). Then 10 rows with 5 set inputs each: **free text per set**
in the form `11:5` (home:away; tolerant parsing of `11-5`, `11 5`, `11.5`, `11,5` so that mobile
numeric keyboards without ":" work), validated per strict ITTF rules. Phones show the decimal keypad (2026-12-28; there is
no keypad with a colon): while typing, the colon is added by itself from the third digit on (`115` → 11:5, `511` → 5:11, `1113` →
11:13; `111` is 11:1); a point or comma also becomes ":", at the start the "-" of the shorthand.
**Shorthand**: only the loser's points with a sign – `5` → 11:5 (home won), `-5` → 5:11 (away won);
from 10 on deuce applies (`10` → 12:10, `-13` → 13:15); `0`/`-0` → 11:0/0:11. JavaScript expands the
shorthand when leaving the field (immediate feedback; treat the input as text so `-0` keeps its sign),
and the backend parser accepts the shorthand as well (works without JavaScript; one tested set of rules); or only the set score per game (e.g. `3:1`)
when ball points are not known; or "w.o." per game. **Score pad** (2026-12-29, league and cup; tournament groups 2026-12-30): on touch devices the results are tapped
instead of typed. Several games are usually played at the same time, so every entry is one set of one game: a tap on a game
opens the pad for its next set, a tap on the result (11:0–11:9 for either side, further ones after «ab 12:10») enters it and
closes the pad. A tap on an entered set changes or empties it; the last entry can be undone. Used by default if a finger is the main
input (`pointer: coarse`), whatever the screen size, and on request on every other device (2026-12-30); «Tastatur» in the pad and links under «Alternative Eingaben» switch, kept per
device. The pad fills in the same fields – without JavaScript they are typed. **Compact list** (2026-12-29, tournament groups 2026-12-30): on small screens
each game takes two lines with all five sets side by side. The sets won so far are shown per game. Once a game is
decided (e.g. 3:0), its empty set fields are faded and the tab key skips them (2026-12-30). **Live result** (2026-12-27/28) with the values entered so far, as a
confirmation before saving: the title with the two teams stays visible while scrolling – also above the keyboard of phones, where the browser
supports `interactive-widget=resizes-content` – and shows the games won (a changed
number rolls like on a scoreboard); beside «Spielbericht speichern» are the sets, the number of open games and the games to
check. Only complete, valid games count (a preview in the browser, the server calculates the stored result). **First names** of the selected players beside the label of each game («A-X», «Tobias – Karl»; 2026-12-27), so it is
clear who plays whom. **Lineup errors** (2026-12-30): one message per team
in its box (players missing, a player selected twice), the fields concerned are outlined in red. **Covered lineups** (decided 2026-12-27): with one device for both teams, the team that chooses first
can cover its players («Aufstellung verdecken») until the other team has chosen too, then «Aufdecken» (a deliberate tap,
not automatic; earlier only after a confirmation). The doubles are covered on their own («Doppel verdecken»), as they are
usually chosen after the first six singles; «Doppel wählen» in the doubles row leads up to them. Optional and only in the
browser (kept in the local draft): against accidental peeking, not against cheating. Mobile-friendly (often entered right after the match in the hall).
**Set points or set results** (decided 2026-12-19; result forms of league, cup and tournament groups): the form
shows either the columns "1.–5. Satz" or the column "Sätze" (set result only), switched on the page by a link in the
folded «Alternative Eingaben» above the games ("Satzpunkte nicht bekannt? Satzresultat eintragen" / "Satzpunkte eintragen"); if the columns
to be hidden have values, both are shown instead (a game can't be saved with both, the user must see what to
clear). It starts with the set results when only those are entered (e.g. imported results),
with both columns ("Nur Sätze") when both are, otherwise with the set points.

#### 2.2.2 Unknown player

- Every player slot (singles position, doubles player, in league and cup; later also RL) can be set to
  **"Unbekannter Spieler"** instead of a registered player, so a result can always be saved.
- Storage: the game participant has a nullable player reference (`null` = unknown player).
  No free-text hint – details are communicated to the TK by other means (e.g. email).
- Display: "Unbekannter Spieler" on reports; results count normally for the
  team (games, sets, balls, standings) but are excluded from player statistics and classification
  records until the TK replaces the unknown player with a real one (editing the report).
- TK admin has a filter "Spiele mit unbekannten Spielern" to find and resolve them.
- **Not the same as "Nicht angetreten"**: if nobody played at a position or doubles slot (e.g. a team
  appeared with two players), the user selects **"Nicht angetreten"**. Stored as *no row*
  (`match_lineup` without the position, `game_player` without the slot) – unlike the unknown player
  (row with `player_id` null). The games of that position must be "w.o." for the opponent or "nicht
  gespielt" (WR 14.2; if both sides lack a player, only "nicht gespielt"); the form shows an error
  otherwise. Displayed as "Nicht angetreten" (with "(wo)" in the games); such matches are not listed
  under "Spiele mit unbekannten Spielern".

#### 2.2.3 Report entry rules

- Match report entry (WR 7.3): the **home club (Platzclub, first-named team)** must enter the result
  **within 48 h** – by rule; technically **the players, captains and club admins of both clubs** and the TK
  can enter it (see 3). The report is
  **published immediately**. The user who entered it can **change it for 30 minutes** (typos; decided 2026-12-18):
  counted from the entry – a change doesn't restart it, a save after the deadline is rejected – and ended early
  once the TK has changed the match; afterwards only the TK can change it. Paper match form kept by the club until
  season end. Errors: home club emails TK; away club may object within **7 days by email** to
  TK president + Technischer Leiter (outside the app). After 7 days the result is final.
  TK can correct any report in the admin (audit log keeps who changed what).
  Late entry is fined (WR 7.4) – the app does not track fines. **Reminder e-mail** (decided 2026-12-15,
  PLAN M19): two days after the scheduled date (daily run at 09:00, e.g. match on 15.12. 19:30 → reminder
  17.12. 09:00), league and cup matches of a current season with **nothing entered** (still scheduled, no
  scoresheet photo uploaded) get one e-mail – to the home team's captain, or to all players of the home
  team if it has no captain (cup teams). Tournament groups (§2.3) likewise to the group leader when no
  game result is entered. Only one reminder per date, no repetition, no copy to the TK; a new date
  allows a new reminder. Runs missed by up to two days are caught up, older matches are not reminded.
  The **admin dashboard** lists the overdue results of the current seasons (more than 48 h after the
  scheduled date, nothing entered) with the reminder status.
- **Match date in the report** (league and cup): the date and time a match is played is often agreed
  by the teams and differs from the schedule. Whoever enters or corrects the report sets the date and
  time it was **actually played** (prefilled with the scheduled date; **not in the future**). A change
  is recorded in the schedule history and shown as "Verschoben vom …". Future dates
  are set by the TK (e.g. a final evening) or agreed by the two teams (2.2.5, §2.4 "Arranging the date").
- **Local draft and offline entry** (decided 2026-12-18/19): so the app can replace the paper while the match
  is played – usually one device at the table, often with bad reception in the hall – and nothing typed is lost,
  the report form keeps every input in the browser's **local storage** (per match), not on the server, and can
  be **opened again without a connection**. The report is still saved as a whole; until then the match has no
  result (standings, cup, Elo and reminders are unaffected).
  - **Notice**: above the form "Deine Eingaben werden laufend auf diesem Gerät zwischengespeichert – auch ohne
    Internet oder wenn der Browser geschlossen wird. Gezählt und für alle sichtbar sind sie erst mit
    «Spielbericht speichern»." with a live status "Entwurf gespeichert um 21:14". Shown only when it is true:
    rendered hidden, shown by the script after a test write to the local storage succeeded; otherwise a warning
    "Zwischenspeichern auf diesem Gerät nicht möglich – bitte regelmässig speichern." Without JavaScript nothing
    is shown.
  - **Restoring**: opening the form again (reload, closed tab, crashed browser, logged in again, offline)
    restores the draft with a notice "Nicht gespeicherte Eingaben vom 20.09. 21:14 wiederhergestellt" and a
    "Verwerfen" button (back to the values from the server). It **asks instead** ("Nicht gespeicherte Eingaben
    vom … – Wiederherstellen / Verwerfen") when the report on the server changed since the draft was taken
    (e.g. somebody else saved it) or when the form is prefilled from a photo.
  - **Clearing**: after a successful save; a failed or rejected save (network, validation) keeps it. "Verwerfen"
    removes it. A form shown again after a rejected save shows the server's values (the user's input with the
    errors, or the current games after a conflict) and they become the draft – nothing is restored over them.
  - **Offline**: a **service worker** keeps a copy of the result forms the device has opened while online
    (network first: online the page comes from the server and the copy is updated; offline the copy is shown)
    and of the scripts, styles and icons they need. So once the form was opened online – e.g. at the start of
    the evening –, it can be reloaded or reopened offline and the draft is restored on top of it. Only the two
    result forms (match report, tournament group); other pages show the browser's offline page. An offline
    banner says "Offline – deine Eingaben werden auf diesem Gerät gespeichert".
  - **Saving offline** fails with "Keine Internetverbindung – deine Eingaben bleiben auf diesem Gerät gespeichert.
    Bitte später nochmals speichern."; the draft stays. No automatic sending in the background (the user sees
    the validation; not supported by iOS Safari).
  - **CSRF tokens of the two result forms are stateless** (already the default token id `submit` of all public
    forms, as the login): a form opened hours earlier or from the offline copy can still be saved – the session
    may have expired after 24 minutes without a request, the user stays logged in by remember-me.
  - **Logout** deletes the offline copies (they show the user's name).
  - **Performance**: none for visitors who never open a result form – the service worker is only registered
    there and only controls `/match/…` and `/tournament-group/…` pages (two scopes, navigation preload, so the
    network request isn't delayed by starting the worker); other pages are passed through. The draft is a few
    KB, written debounced; the offline copies a few hundred KB of cache storage per device.
  - Not covered: continuing on another device, a private window or cleared browser data, a form never opened
    online, a live score for others – that would need saving partly on the server (a later idea, PLAN).
  - The same for the result form of tournament groups (§2.3), between its (partial) saves; the draft also keeps
    the games as they were loaded, so a restored draft never silently overwrites games others saved meanwhile
    (those rows show the usual conflict).
- **E-mail when a result is entered** (decided 2026-12-23, PLAN M26; replaces the optional confirmation planned on
  2026-12-20): **information only** – the captains know that the result is entered, needn't enter it and can check
  it. The app has **no confirmation and no objection**: confirming would make no difference to doing nothing, as a
  result without an objection is final after 7 days anyway; the rare objections and protests are handled by
  e-mail. The same for league and cup matches and tournament groups (§2.3):
  - **Recipients**: the captains of both teams; for a team without a captain (cup teams) all its players. The
    **person who entered the result is left out**; otherwise it doesn't matter who entered it (a captain, a
    player, anybody else or the TK). Persons without an e-mail address are skipped, somebody who is a recipient for
    both teams gets it once. One e-mail to all with the recipients in **BCC**, so the addresses aren't disclosed
    to each other (greeting "Hallo zusammen"; the app's no-reply address in "To", without a copy delivered to it).
  - **When**: right after the save that enters the result (also directly from a photo, or a no-show) – not after
    later changes or TK corrections, and not once the season is over (old results completed by the TK). A failed
    sending is logged and doesn't fail the save.
  - **Content**: teams, date played, final result (games, sets), lineup, one line per game with the winner and
    set scores, remarks, "Erfasst von … am …", a link to the match page (public, no login needed) and a note that
    nothing needs to be done if the result is correct, otherwise to contact the TK by e-mail within 7 days
    (WR 7.3). No contact data.
- **Objections** (WR 7.3), **protests** (WR 34–37) and **fines** (Bussen, WR 38) are **handled outside the app** (not tracked). A match can carry a public note (e.g. "unter Protest", "Forfait").

#### 2.2.4 Scoresheet photo recognition ("Spielbericht aus Foto erfassen")

Clubs fill in the paper match form in the hall; typing it in afterwards is the tedious part. Users who
may enter or correct a report (2.2.3, 3) can instead upload a photo of the filled-in form; the app has
it read by **Claude (Anthropic API)** and **prefills the report form**.

- **Flow**: on the match edit page, "Foto des Spielberichts hochladen" (camera on phones, file picker
  on desktop) → the browser downscales the photo (~1600 px long edge, JPEG – also turns iPhone HEIC
  into JPEG) → upload → recognition (**synchronous**, ~10–30 s with a progress indicator) → the edit
  form is shown **prefilled but not saved**; the user checks, corrects and saves as usual. **Saved right
  away** (decided 2026-12-18) – the match page with a notice to check it – only when nothing needs a check:
  the match has no result yet (first entry, never over an entered result), no field is uncertain, no
  warning (header, totals), no "Unbekannter Spieler", and the report passes the form's validation. A
  mistake is fixed in the 30 minutes the user may still change the report (2.2.3); the edit page then
  shows the saved photo next to the form.
- **The paper form** (`reference/Match report example SFFS.jpeg`, local only): SFS "Matchblatt /
  Feuille de match" (German/French). Header with Platzclub / Gastclub (name + club/team number), round
  ("1. Hin"), category, place and date, captains' signatures. Per team three positions (A–C / X–Z) with
  name, licence number and classification (in practice usually **only the name** is filled in); doubles as ticked boxes (A/B, A/C, B/C – X/Y, X/Z, Y/Z).
  Games in WR order (separate "Cup" column with the cup order on the same form) with set scores from
  the home team's view, sets, winner (first name) and points; "Endresultat" with the sets total and
  the points (e.g. 25:13, 7:3); "Bemerkungen". **No start/end time fields.**
- **What is recognised**: per singles position the player, the doubles pairs (ticked box → the two
  lineup players), per game the set scores (or only the set result, or w.o.), remarks. Players are
  chosen from the **registered players of both clubs** (passed to Claude with id, name, licence number
  and classification) **by name** – usually the only thing filled in; the licence number and
  classification columns are often empty, but where written they help to pick the right player when
  the name is ambiguous or hard to read (e.g. two players with similar names, an abbreviated or
  first-name-only entry); otherwise "Unbekannter Spieler", or "Nicht angetreten" for an empty
  position (2.2.2). Every field carries a **certain / uncertain** flag; uncertain fields are
  highlighted in the form. The usual validation (set rules, walkovers, duplicate players) applies on
  saving.
- **Reading rules** (from the example): handwriting does not follow the printed rows – games are
  identified by order and consistency, not by line position; **struck-through entries are
  corrections** and ignored – this applies to scores and to **player names** (a crossed-out name
  with another name next to or above it: the remaining name is the player who played; a position
  with only crossed-out names counts as uncertain); games of a missing player have no sets, only the point (w.o.); set scores
  are from the home team's view.
- **Checks**: the computed sets total and points (walkovers count 3:0) are compared with the written
  "Endresultat"; a mismatch flags the affected games as uncertain. Team names, category and date on the
  sheet are compared with the match; a mismatch shows a warning ("Foto gehört evtl. zu einem anderen
  Spiel").
- **Photo kept with the match – only when the report is saved**: after the upload the photo is held
  temporarily (private, for the uploading user only); "Spielbericht speichern" attaches it to the
  match as evidence for the TK (disputes, corrections). A wrong photo is simply replaced by uploading
  another one; unreadable photos are deleted at once, abandoned temporary photos at the next upload after a day.
  Saved photos are stored privately (not a public file), visible on the match page to **logged-in
  users only** (who, when); the **TK can delete** them.
- **Privacy**: photos contain names and handwriting and are sent to Anthropic for recognition. A short
  note next to the upload button says so ("wird zur Erkennung an Anthropic übermittelt"), and the
  privacy statement has a section on it. No extra consent click.
- **Who**: the same users as report entry (see 3) while the match has no result, the user
  who entered it within the 30 minutes (only prefilled then), the TK always (correction).
- **Robustness and cost**: one Claude request per upload (Claude Sonnet 5.5 at effort medium, structured output against a
  fixed JSON schema, refusal fallback enabled); a few cents per photo. Per-user rate limit; size and
  type limits on the upload (JPEG/PNG/WebP). Without an API key, or when the API fails or declines,
  the button is hidden or shows "Erkennung nicht möglich – bitte manuell erfassen"; manual entry
  always works. Every recognition is logged with its token usage, also for photos that were never
  saved (cost overview on the admin dashboard: last 30 days and in total).
- **Quality**: an evaluation set of real filled-in scoresheet photos with known correct results
  measures accuracy before go-live and after prompt or model changes.
- **Upload without choosing the match first** (page "Spielbericht fotografieren", `/report`, linked
  in the navigation for logged-in users): the user uploads the photo without opening a match; the app
  **detects the match** and continues on that match's edit page with the prefilled form.
  - **The user's clubs** – people normally enter the results of their own club: the club the user's
    person is registered with as a player in the current season, the clubs they administer
    (club admin) and the clubs of teams they captain. A user without any club – the TK included, so the
    request stays small when the league grows – sees a hint to open the match in the schedule and
    upload there.
  - **Candidates**: the open matches (**no result**) of the current season of the user's clubs,
    **from the season start until 14 days ahead** (id, date, teams, group).
  - **One Claude request** with the photo, the candidates and the **registered players of the clubs
    involved** (the user's clubs and their opponents in the candidates, grouped by club). Claude picks
    the match from the sheet's header (teams, date, category, round – handwritten team names vary:
    "Swisslife 2", "ZKB", "Zürcher KB", so the model compares, not PHP fuzzy matching) **and** reads
    the report against that match's two clubs, with a certain/uncertain flag for the match too. Same
    output and checks as above; then the edit page with the prefilled form and a notice which match
    was detected ("Erkannt als Swiss Life 2 – ZKB 2, 03.12.2026").
  - **Unsure or several candidates → the user chooses** ("Welches Spiel ist das?": the most likely
    candidates with date, teams and group, plus all other candidates). If the user picks the detected
    match, the reading is used as is; if they pick a **different** match, a second request reads the
    photo against that match's clubs (the only case with two requests). **No candidate fits** → a
    message (e.g. the match already has a result) and the photo is discarded.
  - Until the match is known, the photo is held temporarily (private, tied to the user's session);
    then it is stored with the match as above. An upload counts once for the rate limit, also when
    the second request is needed. The per-match upload on the edit page stays (direct route, TK
    corrections, users without a club).
- Not in scope: recognising cup sheets before the cup report form exists (M10 – the same paper form
  has a cup column, so it can follow), batch import of many sheets, recognition without a matching
  scheduled match.

#### 2.2.5 Rescheduling a match (league and cup)

Decided 2026-12-25, PLAN M28. The teams move a match with the same flow as they arrange the date of a cup match
(§2.4 "Arranging the date"), and the same rules apply to **league and cup**. The only difference is whether the match
already has a date:

| | No date yet (or status `Postponed`: the old date is no longer valid) | Date set – by the TK, the schedule or the teams |
|---|---|---|
| Usual case | Cup | League |
| Button on the match page | "Termin vereinbaren" | "Verschiebung anfragen" |
| Form | "Termine vorschlagen" | "Verschiebung anfragen" (same fields) |
| "Schon geeinigt? Termin eintragen" (direct entry) | yes | **no** |
| Without the other team | direct entry | only the TK can change the date |

- **Request**: one to six dates with time and venue and an optional note (e.g. the reason). The other team accepts one,
  declines, or answers with other dates; the asking team can withdraw. One open request per match. **The current date
  stands until a new one is accepted**, also if the request is declined or never answered; the page says so.
- **Already agreed outside the app**: one team requests the agreed date and the other accepts it. If nobody of the other
  team can (no account), or if they don't agree, they ask the TK. There is no
  request to the TK inside the app.
- **Contact data**: as for the cup (§2.4), the page for the dates (not the match page) shows the phone and e-mail of both
  captains to those who can open it (teams without a captain: nothing).
- **A wrongly entered date** is corrected the same way, by a request or by the TK.
- **Who**: registered players and the captain (who need not be a player) of both teams and the club admins of both clubs.
  Substitutes who are not registered in the team have no access. The TK sees requests and changes the date in the
  TK section of the match form, as before; this ends an open request.
- **When**: published matches with two teams and no result, not cancelled, season not over – also after the scheduled
  time has passed (the match didn't take place). New dates are in the future and within the season; bringing a match
  forward works the same way.
- **WR 10**: the 14-day limit and the approval of the TK are **not checked** in the app (decided 2026-12-25).
- **Warnings** as in the cup: blocked dates, full venue, other matches of the registered players on that day; the round
  deadline only in the cup. They never prevent anything.
- **E-mails**: those of the cup, with "Verschiebung" in subject and text if there was a date: request, declined and
  withdrawn to the other team, the new date to both teams. Recipients as for results: the captain, else the players.
- **Accepted**: date and venue change at once, "Verschoben vom …" appears, calendars and lists follow, and a new result
  reminder is due for the new date.
- **All cup rounds alike**: no exception for semi-finals, final and match for 3rd place (decided 2026-12-25); also a date the TK has
  set for a final evening can be moved if both teams agree.
- **E-mail to the TK** (decided 2026-12-25) when the teams move a match that had a date (also a postponed one that gets its new
  date), as WR 10 asks the teams to report it: match, old and new date, venue, who accepted or entered it, link to the match. To every
  account with the TK permission except the person who caused it. For information only, nothing to approve. Not for
  requests, declined or withdrawn ones, the first date of a match, or changes by the TK in the match form.

### 2.3 Tournaments: ranking tournament (Ranglistenturnier, RLT) – specified 2026-12-07

Rules: `docs/rl-modus-2026-27.md` (transcription of the TK circular for season 2026/27, "Spielmodus bleibt gleich"; without the personal contact details of the original PDF, which stays local in `reference/`). The model is generic
for **individual tournaments** of players (singles now, doubles possible later); the RLT is the first one.

**RLT rules (from the Modus)**
- About 70 participants, split by classification into **categories 1, 2, 3**.
- **3 rounds + final round**, each in a fixed week (Mon–Thu), e.g. weeks 39, 47, 4 and 10 (March).
- Per round and category: **groups of at most 6 players** (exceptionally 7), round robin in the order of
  the group's game list. All games best of 5 sets to 11 (ITTF/STT).
- **Group ranking**: most wins; 2 players level → head-to-head; 3+ players level → set ratio, then ball
  ratio, **only of the games among them**; still level → lot (decided by the TK).
- **Points per round** (rounds 1–3): rank 1 = 6, 2 = 5, 3 = 4, 4 = 3, 5 = 2, 6 = 1; in a group of 7
  every player gets 1 extra point. In general (decided 2026-12-07): **points = max(6, group size) + 1 −
  rank** – independent of the size up to 6 players (in a group of 5 the last gets 2), and every player
  beyond 6 gives everyone one more point (groups of 8 or more should not happen). The group size counts
  only the players who played the round (decided 2026-12-08): a group of 7 with one excused player awards
  points like a group of 6.
- **Not counted**: a player more than 15 minutes late is disqualified for the round; an excused player
  (Abmeldung); a player forfeiting the remaining games – in all three cases **all games of that player
  in that round are annulled** (no win points for anybody).
- **Final qualification**: sum of the points of rounds 1–3; level → set ratio, then ball ratio over
  **all** games of rounds 1–3; still level → lot. The **6 best per category** play the final.
- **Final**: one group of 6 per category; only the final counts – most wins; level → set ratio, then
  ball ratio of the games among the tied players.

**Model (decided)**
- **Competition** of a third type **"Turnier"** (next to league and cup) with its categories (1, 2, 3)
  and a **ranking rule** (like the league's rule set; first: "SFFS Ranglistenturnier" with the rules
  above) and a registration deadline.
- **Rounds** of a tournament: number, name ("1. Runde" … "Finalrunde"), week (from–to). Whether a round
  is a **final** follows from the ranking rule, not from a field (decided 2026-12-07): with "SFFS
  Ranglistenturnier" the **last round is the final** (the 6 qualified per category, ranked on its own),
  all earlier rounds are regular rounds (all entries, points adding up). A tournament without a final
  gets another rule.
- **Entries** (instead of teams): an entry belongs to the competition and (once assigned) a category and
  has one player (two for doubles later). **Club admins register** their club's registered players for
  the tournament until the deadline – independent of whether categories exist yet.
  After the first draw only the TK withdraws (abmelden) an entry, and only while it is in no published
  group: it leaves the draft groups and the remaining players move up (decided 2026-12-08). A player who
  has played keeps their results and points; for a missed round the TK sets "excused" in the group and
  leaves them out of later drafts.
- **Categories by classification** (decided 2026-12-07): a tournament category may have a
  **classification range** (min, max – max open-ended), e.g. Kategorie 1 from 5, Kategorie 2 3–4,
  Kategorie 3 1–2; ranges of a tournament must not overlap (gaps allowed, shown as a hint).
  - On registration the entry goes into the category whose range contains the player's current
    classification – if one exists; otherwise it stays "noch nicht zugeteilt" (club admins see either).
  - The number of categories and their ranges often depend on the participants: the TK's entries page
    shows the **distribution of classifications** and how many entries each category's range would get;
    the TK creates/deletes categories and changes ranges, then **"Kategorien nach Klassierung zuteilen"**
    assigns all entries by their current classification.
  - Each entry records **how its category was set**: automatically (by range, on registration or by the
    button) or **by hand** (the TK moved it). The button only touches automatic and unassigned entries;
    hand-placed ones are marked "von Hand" in the list and can be turned back into automatic ones. Every
    change is in the audit log.
  - Entries without classification stay unassigned and are highlighted; entries whose category no
    longer matches their classification (e.g. a confirmed provisional classification) are highlighted.
  - Categories and ranges can change until the **first round is drawn**; afterwards the categories are
    fixed and nothing moves automatically.
- **Player groups** (like league groups, but of entries and per **round**, so a player can be in another
  group each round): name, category, evening and venue (host club), a **group leader** (one of its
  players, assigned by the TK), and per entry a **status**: played / excused / disqualified / forfeited.
  Any status but "played" annuls the player's games of the round (shown as annulled, counted for nobody,
  no points for the round).
- **Games**: the existing game/set storage (as in the league's singles) – a game belongs either to a team
  match or to a player group; set input and parsing, player pages and statistics are shared.
- **Draw** per round and category with the help of the app: **balanced groups** – players sorted by
  classification (round 1) or by the points so far (later rounds; classification between equal points),
  distributed in a zig-zag over as few groups as possible with at most 6 players and sizes differing by
  at most one; as far as the balance allows, **players of the same club and opponents of earlier rounds**
  are not put together. Final round: the 6 qualified per category in one group. The TK moves players,
  deletes a group when fewer players are available than proposed (its players are then without a group until placed
  in another one; the remaining groups are renumbered without a gap; 2026-12-31),
  sets name (default "Gruppe 1", "Gruppe 2", …), evening, venue and group leader, then **publishes** the round (draft hidden like league drafts);
  every group needs a **date** to be published and keeps one afterwards (DB check) – its games count on that
  day (standings, later the Elo rating, §2.5).
- **Order of the games** in a group (decided 2026-12-16, in passes 2026-12-17): everyone against everyone in
  **passes** ("Durchgänge"): in each pass every player plays once – with an odd number of players one sits out,
  each player once. The games of a pass can be played at the same time, so nobody waits while a few players of
  one club play a series of games among themselves. Of all ways to split the games into passes (1 for 3–4
  players, 6 for 5–6, 6240 for 7–8; beyond that the circle method) the order best meets, in this priority:
  1. the games between players of the same club early – as many as possible in the first pass, then in the
     second, …; first in their pass (three players of a club: one of their games in each of passes 1–3);
  2. the games between neighbours in strength in the last pass: …, 5–6, 3–4 and 1–2 at the very end (1–2 last
     has priority, then 3–4, …); neighbours of the same club count as the same club (1.) and play first;
  3. as few players as possible play twice in a row (end of a pass, start of the next);
  4. passes with players close in strength late (each game weighs (n − distance)²); within a pass far apart
     first.
  The order follows the positions (strongest first, also after the TK moved a player); it is worked out when
  shown, not stored – a game's number only identifies its pairing. Group page, result form and sheet show the
  passes ("1. Durchgang", …).
- **Results**: set scores per game in the fixed order; "Unbekannter Spieler" is not needed (the players of a
  group are known). The players' **statuses** (excused, disqualified, forfeited) are set by the TK only.
  **Who enters and changes what** (simplified 2026-12-18; before: phases with a whole-group save and 30
  minutes for the user who completed it; originally any logged-in user added the missing games until the season's
  end, entered games read-only). **The players of the group** (the group leader is one of
  them), **the admins of their clubs** and the TK (decided 2026-12-25; before: any logged-in user) enter and **change
  any game**, also clear a row, and
  **save a partly filled form** – players can record each game right after playing it instead of on paper –
  while the group is **open**:
  - **nothing entered yet**: open (the first save starts the clock below);
  - **not complete**: open until the **later** of **24 hours after the group's date** (e.g. 19:30 → 19:30 the
    next evening; also before the date) and **30 minutes after the first result was entered** – so a sheet
    typed in days later can still be entered and corrected for 30 minutes, also in several saves;
  - **complete** (all games between players who count, see "Points" below): open for **30 minutes after the
    save that completed it** (typos), no longer the 24 hours. A save that empties a game makes it incomplete
    again (rule above). A completion by the TK opens nothing.
  Afterwards only the TK. A save after the deadline is rejected with a message ("Die Resultate können nicht
  mehr geändert werden – Korrekturen über die TK"). If the TK moves the date, the 24 hours move with it.
  Examples: entered on the evening and completed at 22:10 → open until 22:40; one game missing → open until
  19:30 the next evening, then only the TK; nothing entered until two days later → the first save at 10:00
  opens it until 10:30, completing it at 10:20 until 10:50.
  - **Once the season is over** only the TK (as before; e.g. old seasons imported without all results).
  - **The TK** corrects at any time: games (also clearing them) and statuses. The TK has
    its own page ("Gruppe verwalten", apart from the results as for matches; decided 2026-12-27): evening
    (required), name, venue, group leader and the players' statuses – name, evening, venue and leader as in the admin draw.
  - **Several people entering at once** (live entry on several phones): the form also sends the values it
    was loaded with, and saving applies **only the rows the user changed**, so one person's save never empties
    a game someone else entered meanwhile. If a row the user changed was also changed by someone else since
    loading, nothing is saved: the row shows the current value with an error ("Inzwischen von jemand anderem
    geändert – bitte prüfen"), the user's other input stays in the form.
  - **Local draft and offline entry**: the form keeps its inputs in the browser until saved and can be reopened
    offline, as the league report form (§2.2.3).
  - **A player who doesn't turn up or stops**: users enter that player's remaining games as w.o. for the
    opponent – then the group can be completed –, or leave them empty; the TK sets the status (which decides
    the points) and completes the group.
  - The group records the first entry (`entered_by/at`, never changed afterwards), when a user's save completed
    it (`completed_at`) and the TK's last change (`admin_changed_by/at`); the group page shows "Erfasst von … am
    …" / "Geändert von … (TK) am …", the button reads "Resultate erfassen" (nothing entered), "Bearbeiten (bis
    20.09. 19:30)" (open, with the deadline) or "Bearbeiten" (TK).
- **E-mail when a group is complete** (decided 2026-12-23, PLAN M26): the same rules as for league and cup matches
  (§2.2.3 "E-mail when a result is entered"), with these differences:
  - **Recipients**: all players of the group, whatever their status, except the person whose save completed it.
  - **When**: right after the save that completes the group (also by a status the TK sets, when no game is missing
    any more), not for partial saves. Not again when a game is emptied and the group completed again after a user had
    completed it (`completed_at` is already set).
  - **Content**: tournament, category, round, group, date, the group table with the points of the round, one line per
    game with the winner and set scores, a link to the group page and a note to report errors to the TK by e-mail.
- **Points count once a group is complete** (all games between players who played are entered); until
  then its table is shown as provisional (decided 2026-12-07).
- **Pages**: tournament overview (rounds and groups per category, cumulative ranking with the points per
  round and the final qualification marked, final ranking), group page (players with status and their
  classification on the group's day – today's while a draft has no date –, game list
  with set scores, group table with wins, sets, balls and the points awarded), group result entry page.
- **Sheet to print** (decided 2026-12-16): a published group with games still missing (2026-12-17; before: without
  any result) has a button for its sheet as a
  PDF (A4, one page up to 7 players; no login needed, as the group page shows the same): tournament with region and season, category,
  round, group, date, venue and group leader (a line to fill in where missing), a QR code to the group page, the
  players (classification, club; blank wins and sets) and the games in playing order by pass (blank sets 1–5 and
  winner; for more than 15 games without the headings "Spieler" and "Spiele" and with lower rows). The sheet is
  always blank, also once results are entered; players who don't play (excused, disqualified, forfeited) and
  their games are struck through, as on the group page.
- **Photo of the filled-in sheet** (decided 2026-12-16): as for league matches (§2.2.4), the group page has
  "Matchblatt fotografieren" for users who may enter or change results (rules above) and for the TK. Claude
  reads the photo, the result form is **prefilled but not saved**; saving keeps the photo
  with the group (logged-in users only, the TK can delete it; several photos possible, as the games can be
  entered in steps) and follows the rules above.
  Same privacy note, rate limit, model and usage log.
  - **Saved right away** (decided 2026-12-18, as in the league): when the user may save, the reading
    **completes the group** (a valid result for every game between players who count), no game is uncertain
    or invalid, there is no warning (header, written wins/sets), and it **agrees with every game already
    entered** (it only adds games, never overwrites one). Then the group page with a notice to check it; the
    30 minutes after completing apply. Otherwise the prefilled form as before.
  - Claude gets the category, round, group, date, the players' **names** and the games in the order of the
    printed sheet, and identifies each game by its two players. The app maps the sheet's rows to the pairings.
  - Games already entered stay as they are unless the TK corrects; rows without an entry stay empty;
    a row with a winner but no sets is a walkover for that player, a struck-through row without sets and winner is «nicht gespielt».
    Players' statuses are not read: the TK sets them.
  - **Checks**: highlighted are uncertain and invalid games, empty rows and games whose written winner
    contradicts the sets or is neither of the two players (a first name, last name or nickname is fine, and so is an
    empty winner column); on a complete sheet also the games of players whose written wins or sets differ from the
    recognised games. A different category, round, group or date on the sheet shows a warning.
    Below every highlighted game a line says why (for an uncertain reading in Claude's words).
- **Not in v1**: iCal feeds for tournament groups (player-based feeds later), the players' blocked dates
  for the next round (stay on the paper form), doubles.

### 2.4 Team cup (Mannschaftscup, MC)

Knockout tournament between teams of two players. Stored with the same generic
match/game/set model (see 2.2), with its own fixed entry form format.

- **Cup team** (WR 19/20): 2 players, named club + number (e.g. "Swiss Life 1"), independent from
  MM teams; unlimited teams per club (18.1). Held only if **≥ 8 teams** enter (18.2).
- **Categories**: Kategorie **A** (strong) and **B** – **the TK assigns each cup team** to a category.
  The assignment criteria change over time (WR 19.2 originally capped classification points per
  team; the latest cup decision puts the **top 8 teams by classification sum into the highest
  category**), so the app does not encode any rule and stores no point cap. The seeding list
  (sorted by classification sum) helps the TK assign.
- **Entry list / seeding list** (Melde-/Setzliste): teams ordered by sum of classifications.
- **Lineup changes per round** (20.1): allowed if at least one originally registered player remains
  and the total classification points do not exceed the registered total.
  A player registered for or used as substitute in a cup team is not eligible for any other cup
  team (20.2). → not enforced or detected in v1 (see 2.2); TK checks manually.
- **Draw / bracket**: the app builds a **full seeded bracket** from the seeding list (per category,
  seeded by sum of classifications) when the TK starts the cup: bracket size = next power of two,
  standard seeding positions (1 vs 16, 8 vs 9, …), **byes (Freilos) go to the top seeds**. TK can
  adjust pairings before publishing. Home right: the **lower-seeded (weaker) team plays at home**
  and is listed first (21.1: first-named = Platzclub); TK can swap. Loser is eliminated (21.2).
  Rounds have a deadline ("bis Fr. 29.1.2027"). Semi-finals and final are organised by the TK (23.1),
  e.g. on a final evening. Cup winner qualifies for the Swiss cup final (23.2).
- **Match format** (WR 22): home A, B – away Y, Z, 5 games, order fixed:

  | # | 1 | 2 | 3 | 4 | 5 |
  |---|---|---|---|---|---|
  | Game | A–Y | B–Z | **Doubles A+B – Y+Z** | A–Z | B–Y |

  **Entry form**: 2 players per side; the doubles is always formed by these two (A+B vs Y+Z), no free
  selection in the cup form. Storage is the same generic model (each game references its players), so
  a different pairing is representable if ever needed. Report layout analogous to 2.2.1.
  Best of 5 sets. All 5 games are played even if decided (legacy example: 1:4). Winner = more games won
  (no draw possible). ⚠ Legacy report shows the doubles last; new app follows the WR.
- **Result entry**: like the league (rule: home club; the same users as there, see 3); only TK can edit afterwards.
- **Bracket view** replaces the Excel HTML: rounds, pairings, results, home right, links to reports.
- **Decided (2026-12-06):**
  - The seeding sum uses the classifications **in effect when the TK builds the bracket**; later
    reclassifications don't change it.
  - **Lower seed plays at home in every round** (higher seed number = weaker); TK can swap.
  - The bracket is built as a **draft** only the TK sees and can adjust (swap teams between pairings,
    swap home/away); **publishing** makes it public and allows report entry.
  - **Advancement**: when a report is saved, the winner moves into the next round's match; byes
    advance immediately, a forfeit advances the opponent. When the TK **corrects** a result, the new
    winner replaces the old one in the next round **as long as that match has no result**; otherwise
    the TK gets a warning and fixes the bracket by hand.
  - A free-text **"Hinweise"** field on the cup (e.g. "Finalabend 23.04.2027") is shown on the cup page; the
    deadlines of the rounds are data since 2026-12-25 (see "Deadlines" below). Clubs
    agree the dates themselves; whoever enters the report records the date it was played (see 2.2.3),
    the TK can set dates and venues ahead (semi-finals and final evening).
- **Arranging the date** (decided 2026-12-25, PLAN M27): cup matches are usually not scheduled by the TK; the home
  team contacts the away team with several possible dates and they agree on one. The app supports this and
  gets the date before the match is played, so that calendar feeds, bracket, result reminder and the overdue list work
  for cup matches too.
  - **Who**: the registered players of both teams, the club admins of both clubs and the TK – **with an
    account** (no signed links, no access without login); a captain too, if the team has one. The same group sees the proposals, makes them and answers
    them; everybody else sees only "Datum noch offen" until a date is agreed. Substitutes who are not
    registered in the cup team have no access.
  - **Propose**: one to six dates, each with time and venue, and an optional note. Usually the home team starts, but
    either team can. Venue and start time are prefilled from the home club's venue (its weekday is shown with it); all
    active venues can be chosen, those of the home club listed first, then the away club's (the same choice in the TK section of the match form). Blocked dates, a full venue
    and other matches of the registered players on that day are shown as warnings with the proposed dates, to both
    teams, and never prevent anything. Only future dates within the season. At most **one open proposal per match**: a
    new one replaces it (the own one is prefilled to change it).
  - **Answer**: the other team accepts one of the dates, declines ("Keiner passt", optional note) or makes a
    counter-proposal. Nobody accepts the proposal of their **own team**; the proposing team can withdraw it. A person
    belonging to both sides (club admin when both teams are from the same club) can do both.
  - **Agreed outside the app** (phone, WhatsApp): either team enters the agreed date directly, without an answer
    from the other one. This is also the way when nobody of the other team can log in.
  - **Agreed**: the match gets date and venue, recorded in the schedule history. From then on it is only moved by a
    reschedule request (2.2.5) or by the TK.
  - **TK**: sets a date directly in the match form as before; an open proposal ends. The teams can move such a date by
    request too. The admin dashboard lists the cup matches of the current seasons with two known
    teams and no date.
  - **Changed pairing** (corrected result, swapped home right): an open proposal and a date agreed by the teams are
    dropped; a date set by the TK stays.
  - **Ends** with a result, a cancellation or the end of the season.
  - **E-mails**: to the other team on a proposal, an answer or a withdrawal, to both teams when a date is agreed –
    never to the person who caused it. Recipients and sending as for results (2.2.3: hidden recipients, no address =
    skipped, a failed sending doesn't affect the save). They say to log in with the address the
    e-mail was sent to. The e-mails contain no contact data.
  - **E-mail when the pairing is known**: to the players of both teams when the bracket is published (first round, and
    second round where both teams have a bye) or a result moves the second team into a match. It names the round and
    its deadline and asks the home team to propose dates – or shows the date the TK has already set. Once per
    pairing; a corrected result that changes the pairing sends a new one to the new pair (the team that dropped out
    gets none). Also to the person who entered the deciding result: they only learn the opponent here. Not for
    semi-finals, final and match for 3rd place, nor after the season.
  - **Contact data**: the page for the dates (not the match page) shows the phone and e-mail of the players of both cup
    teams (they have no captain and no team page) to those who can open it.
  - **No chat**: the notes and the contact data cover the rest.
  - **Rounds**: possible in every round. Only the e-mail when the pairing is known is limited to the rounds before the
    semi-finals, as the TK organises semi-finals and final (23.1).
  - **Deadlines** (decided 2026-12-25): the TK can set an optional last day per bracket and round on the draw page, as
    soon as the bracket is built and also after the publication; within the season and not before an earlier
    round's. Shown in the bracket, on the open match and in the pairing e-mail. Later dates get a warning and stay
    possible. The dashboard marks matches without a date whose deadline has passed. A rebuilt bracket keeps the
    deadlines of the rounds it still has. No reminder e-mails yet.

### 2.5 Player statistics

- All individual games of a player across MM and MC (later also RL), with opponent and opponent's classification.
- Player page: teams played in this season, number of games per competition (MM / MC), and a
  **simple list of all games** (date, competition, own team, opponent, opponent's classification,
  result). The legacy "Klassierungsauswertung" table (wins/losses per opponent classification +
  cumulative balance) is **not** reproduced.
- **Re-classification is decided manually by the TK** (no formula), usually **once a year before the
  season**, and only a **few players** change. Hence **no bulk editing**:
  - When a returning player is registered for a new season, the last classification is **carried
    over** automatically (not provisional).
  - New players get a provisional classification from their club (WR 28.2) until the TK confirms it.
  - The TK changes single players' classifications one by one (player admin page); each change is a
    new history entry (who, when, valid from).
  - **Which classification applies on a day**: the newest decision (latest "set at") among the entries
    already valid on that day – a later decision replaces earlier ones from its "valid from" on, and a
    planned change applies only from its date. The "current" classification of a season uses today,
    clamped to the season (not started yet → first day; past season → last day = final classification).
- **Regions** (§2.9, PLAN M18): Elo and classifications are global across regions; the classification
  history and the Elo ranges are no longer tied to a season, and closing/freezing works by date. The
  rules below describe the single-region implementation of M17 and change as described in §2.9.
- **Elo rating** (decided 2026-12-11, implemented in PLAN M17): the manual re-classification was an
  estimate without a clear formula. It is replaced by the **Elo system STT uses**: every player has a rating that
  is updated **after each playing day**; the classification is **not** updated continuously but derived
  **after the season** from Elo ranges (rating range → classification) and stored as a new history
  entry valid from the next season (as today, just computed instead of decided). Consequences for
  the design:
  - **Games of the same day are calculated together**, not one after another: every game of the day
    uses both players' ratings from the start of the day, and a player's changes from all games of
    the day are summed and applied at the end of the day. The order on the scoresheet need not be the
    order of play, and sequential updates would make the rating fluctuate within one evening. Days
    are processed in date order (team match date; tournament group date). Walkovers and games not
    played don't count (as for the statistics, §2.2), nor annulled tournament games (§2.3) or games
    with an unknown player; the played games of a forfeited match do.
  - The rating belongs to the player (across seasons), with a history per player and day (games,
    change, new rating) so changes are traceable.
  - **Recalculation = replay of the open seasons** (normally only the current one): the first open
    season starts from the frozen **starting ratings**; all playing days are replayed in date order. Any save,
    correction or deletion of a result (match report, tournament group) replays the whole current
    season – a few thousand singles, well under a second – so late results and corrections are
    handled without tracking the earliest affected day. Only changed history rows are written.
  - **Synchronous, right after the save is committed** (same request; Doctrine has no hook between
    writing and committing): after saving, the ratings already include it. The replay is idempotent,
    so a failed one is logged and repaired by the next save or `app:rating:recalculate` instead of
    rolling the result back. No Messenger/worker needed. Concurrent recalculations are serialised by
    a **pessimistic lock on the open season rows** (`SELECT … FOR UPDATE`, released with the
    replay's transaction); each reads all results committed before it.
  - **Closing a season** (TK, together with deriving the new classifications from the Elo ranges)
    **freezes** its ratings: each player's rating at the end becomes their starting rating for the
    next season. A closed season is never replayed – corrections to it still change standings and
    statistics, but no longer ratings (the classifications derived from it are decided; the TK can
    still adjust a single classification manually). Details: seasons are closed **oldest first**, the
    next season must exist; every rated player gets a starting rating (also those not playing that
    season, so returning players keep theirs); the classifications are computed for the season's
    players (classified or with games) and stored only where they change. **"Only freeze"** (no
    classifications) is possible, and classifications are **never** computed into a season before the
    current one – warming up the ratings never changes past classifications.
  - **Elo ranges** modelled on the STT classification table
    (https://www.click-tt.ch/static/documents/Klassierungstabelle_2627.pdf, per season; STT classes
    D1–A22 with min / mean / max Elo, separate tables for men and women – e.g. men D1 ≤ 629,
    D2 630–699 (mean 665), C6 930–989 (960), B11 1200–1239 (1220), A16 1426–1481 (1454),
    A22 ≥ 1977). **SFFS classifications are the STT class numbers** (decided 2026-12-11): 1 = D1,
    6 = C6, 10 = C10, 12 = B12, … up to 22 = A22 (today's players: 1–12). So the ranges are simply the
    STT **men's** table of the season – **one table for everyone**, no separate ranges for women, so
    gender stays optional. A season without a table of its own uses the newest earlier season's, else
    the built-in STT table 2026/27. The TK enters it per season as **classification → min Elo + starting
    Elo** (nothing else: max = next min − 1; the lowest class has no min, the highest no max).
    Starting Elo = the STT mean; for classification 1 (D1, no mean) the table simply holds **600**
    (as for new D1 players in STT) – no special case in the code.
  - **Starting ratings** for players without one (new players, returning after a break, first Elo
    season): the **starting Elo** of the classification in effect at their first game of the season
    (provisional if not yet confirmed; without any, the lowest one: 600) – as for a TK override. A
    player's STT Elo is not recorded (decided 2026-12-11): new players get their STT classification
    anyway (WR 28.2), and the difference to the exact STT Elo evens out after a few games.
  - **Introduction** (decided 2026-12-11): warm up from the **earliest imported season (2006/07)** –
    the legacy seasons are replayed in order, then frozen with "only freeze"
    (`app:rating:close zh-2026-27 --freeze-only`, after all regions' legacy seasons are imported), so their classifications stay as they were.
  - **TK override stays** (decided 2026-12-11): the TK can still change a single player's
    classification at any time as today (new history entry with "set by"); the computed
    classifications at season end are only the default.
  - **Rating reset is a flag on the classification entry**: "Elo-Wert zurücksetzen" (`resetsRating`,
    default **off**), ticked by the TK when changing a classification. Only then the rating is set to
    the **starting Elo of the new classification** from the entry's "valid from" day on (that day's
    games already use it, earlier days keep the old rating) – otherwise the rating continues and the
    next season-end calculation may undo the change. Carried-over, provisional, imported and computed
    entries never have the flag. The flag is not a separate state: the entry stays in the
    classification history, so every replay sees it again and repeats the reset (no matter from
    where the replay starts).
  - **In the replay**: before a player's games of a day, the classification in effect that day is
    determined (newest decision among the entries valid then, as today). If it is an entry with
    `resetsRating` that was not yet in effect at the player's previous game, the rating is reset first.
    Closing the season applies such a reset even without later games (override after the last game
    or before the first), so a flagged override before the season replaces the frozen starting
    rating. Saving a classification entry triggers the replay like a result (same transaction and
    lock).
  - **Formula** (as STT): expected score of A against B
    `E_A = 1 / (1 + 10^((R_B − R_A) / 200))`; change per game `K × (S_A − E_A)` with `S_A` = 1 for
    a win, 0 for a loss, and a fixed **K = 15**. The changes of all games of a day are summed (each
    with the ratings from the start of the day). The replay runs **in memory with decimals** and
    carries the exact rating from day to day – no rounding error accumulates. Only what is shown
    and stored per day in the history is **rounded to an integer**; the classification at season
    end uses the rounded rating (what the player sees), and the frozen starting rating of the next
    season is the rounded rating too – one rounding per season is negligible, so **all stored
    ratings are integers**. (STT calculates per month and rounds each month's result; we keep
    playing days and round only for display.)
  - **Classification at season end is purely by Elo range** (decided 2026-12-11): no limit on
    how far a player moves, no minimum number of games; a player without games keeps the rating and
    hence ends up in the class of that rating (the TK can override, see above).
  - **Public**: the player page (per season; without `?season=` the current one, or – for a player not
    active in the current season – a redirect to the career page) shows the rating at the end of the selected season (or
    today) with the change over the season (▲/▼), the classification the Elo maps to in brackets when it differs ("Klassierung 10 (11)", the range on hover) and the Elo points won or lost per team match / tournament group in the "Begegnung" column
    (the day's change; with several on one day, each its singles from the start-of-day ratings); the cross-season history is on a separate **career page** (`/player/{id}/career`, tab
    "Karriere" after the season tabs): a **rating graph across all seasons** (one point per playing day
    with date, Elo, corresponding classification and singles as tooltip; season boundaries and rating
    resets marked; horizontal bands with the classification each Elo corresponds to, from the newest
    Elo ranges) and a row per season from start to end: classification played with (at the first game;
    "3 → 4" if changed during the season), Elo at start and end, change, singles, and the classification
    the final Elo gives (what closing would assign) with its Elo range as tooltip. Above the graph,
    **career stats** (decided 2026-12-11) over all counted games (played, not annulled): overview
    (seasons, singles, sets, first/last game), highest Elo, best win / worst loss (largest Elo gap, start-of-day ratings), deciding sets
    (3:2/2:3), longest winning streak in singles, doubles record with the most frequent partner,
    opponents (most frequent; Angstgegner / Lieblingsgegner by the Elo points lost / won against them
    over all singles – the per-game terms of the replay from start-of-day ratings, so losing to a weaker
    player weighs more than to a stronger one; at least two singles and a negative / positive sum;
    decided 2026-12-18, shown with record and sum, e.g. "1:3, −24 Elo"). Comebacks (won
    after trailing in sets) and the closest game (most sets, smallest point difference) need set scores
    and only appear once such games exist (the legacy results have set counts only). The highest Elo shows the classification it corresponds to (Elo ranges of
    its season). A **home/away** card ("Heimvorteil?", decided 2026-12-22): team matches (league and cup, with a counted game) at home and away, each with the share of
    singles won. An **Engagement** card shows how often the player's person was captain ("4× Captain", one per team)
    with the latest team, and how many match reports the person entered – team matches and tournament groups,
    one each ("12 Resultate erfasst", decided 2026-12-22; TK corrections and imported results don't count); only for players who were
    captain or entered a report at least once.
  - **Only singles count**, but from **every competition** (league, cup, ranking tournament,
    individual championships and other tournaments); doubles never change the rating.

  Classifications range from 1 (D1) to 22 (A22).

### 2.6 Individual championships & other tournaments (Einzelmeisterschaften, WR 24) – later version

WR 24 mentions TK-organised individual championships: singles Herren / Damen / Senioren (turning 40
in the season) / Veteranen (turning 50); doubles Herren / Damen / Mixed. Ladies may play in the
men's category if no ladies' event takes place. Tournaments like the season-opening tournament or the
Rheumaliga handicap tournament are currently only news items.
**Decided: not in v1** (results published in the start page text). Planned for a later version on the
tournament model of §2.3 (competition of type "Turnier", rounds, entries, player groups; KO brackets and
doubles entries to be added then).

### 2.7 Content

- **Start page text** instead of dated news (decided 2026-12-06): one text in Markdown that the TK
  edits in the admin and that is shown on the start page above the results (announcements, links to
  documents or forms). No titles, dates or archive; changes are kept in the audit log.
- **Contact page** `/contact`, linked in the footer: a second Markdown text ("Kontakt & Impressum")
  edited the same way (who to contact for what, plus the imprint – decided 2026-12-08); a hint is shown
  while it is empty.
- **Privacy statement** `/privacy` (decided 2026-12-08): a separate page with a third Markdown text
  ("Datenschutz"), linked in the footer, on the login page and at the scoresheet photo upload. Until the
  TK saves a text, a **default text** fitting the app is shown (public and login-only data, cookies,
  recipients: hosting at Infomaniak in Switzerland, photo recognition by Anthropic in the USA; retention,
  rights); the admin form starts from it. The association checks and completes it.
- **Audit log retention** (decided 2026-12-08): kept indefinitely (traceability of results and
  corrections); stated in the privacy statement.
- **No document upload** (decided 2026-12-06): PDFs such as the Wettspielreglement are hosted
  elsewhere and linked from the start page text.

### 2.8 Persistence model (draft proposal)

PostgreSQL, snake_case, primary keys **UUIDv7** (Symfony Uid, PostgreSQL `uuid` type), timestamps
`timestamptz`. Additionally **slugs** (unique columns) for season (`zh-2027-28`) and club (`swiss-life`); teams
have none (decided 2026-12-13, see `team`).
Enums are PHP backed enums stored as `text` (+ CHECK constraint).

| Table | Key columns | Notes |
|---|---|---|
| `region` | name, short_name, slug (`zh`) | §2.9 |
| `season` | region_id, name (`2027/28`, unique per region), slug (`zh-2027-28`), starts_on, ends_on, registration_deadline, late_registration_deadline (31.1.), substitute_limit, is_current, ratings_closed_at | |
| `club` | region_id, name, short_name, slug, homepage?, logo?, legacy_id? (legacy club number `ClNr`, unique, editable in the admin) | identified by the slug; no own club number |
| `person` | last_name, first_name, email (unique if set), phone_mobile, phone_business, phone_private, company, department, address_street/zip/city (embedded `Address`), gender?, birth_year? | contact data private; the TK may delete a person nothing refers to (no account, captain of no team, no player who took part in games, line-ups, teams or tournaments – e.g. a duplicate from the legacy import or a wrong registration); a player with only registrations is deleted along with its registrations and classifications; the legacy import keys go with them, the audit log keeps the data |
| `app_user` | person_id (unique), email (unique, login), is_tk, last_login_at | account; magic-link login |
| `club_admin` | user_id, club_id | club admin rights (`ROLE_CLUB_ADMIN` voter); several per club |
| `player` | person_id (unique), licence_number (unique, nullable until confirmed) | licence number sequence starts at 5000 |
| `player_registration` | player_id, season_id, club_id, status (`Pending`/`Confirmed`), registered_by/at, confirmed_by/at | unique (player, season) – one club per season |
| `classification` | player_id, value (smallint), provisional, valid_from, set_by, set_at, resets_rating | history, global (§2.9); in effect on a day = newest decision already valid |
| `elo_range` | start_year, classification, min_elo, starting_elo | per season year, all regions (§2.5, §2.9) |
| `rating_freeze` / `starting_rating` | frozen_on, frozen_at / freeze_id, player_id, rating | ratings frozen up to a day; the replay starts at the latest (§2.9) |
| `rating_day` | player_id, day (unique together), season_id, games, wins, rating_before, rating, reset | rating history; season_id = the season the player's day belongs to (§2.9) |
| `venue` | club_id, name, address_street/zip/city (embedded `Address`), phone, weekday, opens_at, closes_at, default_start_time, max_parallel_matches (default 1), active | |
| `competition` | season_id, type (`League`/`Cup`), name, short_name (where space is short – match lists, schedule filter, region menu, player's teams; required, e.g. «Meisterschaft», «Cup», «RLT», «Senioren» for a second league), match_format, first_half_from/to, second_half_from/to (league: Vorrunde/Rückrunde periods for schedule generation) | one league + one cup per season (more possible) |
| `blocked_date` | season_id, date_from, date_to, reason | holidays, cup final evening etc.; skipped by the schedule generator |
| `category` | competition_id, name (displayed label, e.g. "Kategorie A"), sort (1 = strongest), classification_min?, classification_max? | names need not be unique; the classification range only for tournaments (§2.3) |
| `match_group` | category_id, name (displayed label, e.g. "Gruppe A1"), rule_set (`Firmensport`/`Stt`) | league only; identified by UUID in URLs, so names need not be unique |
| `team` | competition_id, club_id, number (chosen by the club, strongest team = 1; unique per club and competition; may be changed), no slug (decided 2026-12-13: pages by id; the name is club short name + the league's team prefix + number, e.g. «Swiss Life 1», «RUAG Thun S1»), category_id?, group_id?, captain_person_id?, venue_id? (league), seed? (cup), withdrawn_at? | league and cup teams; registered and changed by the clubs until the regular registration deadline (not during the late registration period, which is for players only) and only while not yet assigned – all players required, venue and captain for league teams (cup teams have no captain) –; category/group assigned by the TK, after which only the TK changes the team |
| `team_player` | team_id, player_id, sort | league: 3 regular players; cup: 2 players; a player belongs to at most one team per competition (WR 12, WR 20.2) |
| `team_match` (entity `TeamMatch`; `match` is reserved in PHP) | competition_id, group_id?, cup_round?, bracket_slot?, scheduled_at, venue_id?, home_team_id?, away_team_id?, status, home_games, away_games (denormalised), remarks, public_note, entered_by/at, admin_changed_by/at, reminder_sent_at? | `?` team null = bye / not yet determined (cup) |
| `match_schedule_change` | match_id, old_scheduled_at, new_scheduled_at, changed_by, changed_at | history |
| `cup_round` | category_id, number (1 = first round), play_by (last day) | cup (§2.4): only rounds with a deadline; unique per bracket and round |
| `match_date_proposal` | match_id, team_id (proposing team), proposed_by?, proposed_at, note?, status (`Open`/`Accepted`/`Declined`/`Withdrawn`/`Replaced`/`Ended` – no longer needed), answered_by?, answered_at?, answer_note? | league and cup (§2.2.5, §2.4); at most one open per match |
| `match_date_option` | proposal_id, starts_at, venue_id?, accepted | the dates of a proposal; at most one accepted |
| `match_scoresheet` | match_id, file (private storage), uploaded_by, uploaded_at | photo the report was saved with (2.2.4); the TK can delete it |
| `tournament_group_scoresheet` | tournament_group_id, file (private storage), uploaded_by, uploaded_at | the same for tournament groups (§2.3) |
| `scoresheet_recognition` | match_id? or tournament_group_id?, user_id?, recognized_at, status, model, input/output tokens | log of every recognition (usage, cost), no photo |
| `match_lineup` | match_id, side (`Home`/`Away`), position (`A`,`B`,`C`/`X`,`Y`,`Z`), player_id? | singles positions; null = unknown player; no row = nobody played ("Nicht angetreten") |
| `game` | match_id, number, type (`Single`/`Double`), label (`A-X`, `Doppel`), status (`Played`/`Walkover`/`NotPlayed`), home_sets, away_sets | |
| `game_player` | game_id, side, slot (1/2), player_id? | null = "Unbekannter Spieler"; missing slot = nobody played (only for the loser of a walkover or a game not played) |
| `game_set` | game_id, number, home_points, away_points | optional (ball points) |
| `content_block` | key (unique, e.g. `home`), body (**Markdown**, rendered with a safe CommonMark renderer, raw HTML disabled), updated_at, updated_by_id | start page text; more keys later if needed |
| `tournament_round` | competition_id, number, name, week_from, week_to | tournaments (§2.3); the final is the last round (by the ranking rule) |
| `tournament_entry` | competition_id, player_id (unique per competition), category_id?, category_assignment (automatic/manual), registered_by/at | one player; doubles later add a partner column |
| `tournament_group` | round_id, category_id, name, scheduled_at?, venue_id?, leader_entry_id?, published_at?, reminder_sent_at?, entered_by/at? (first result entered), completed_at? (a user's save that completed it), admin_changed_by/at? | per round and category |
| `tournament_group_entry` | group_id, entry_id, position (strongest first), status (played/excused/disqualified/forfeited) | |
| `game` (extended) | match_id? **or** tournament_group_id? (exactly one) | tournament games reuse games, sets and game players |
| `audit_log` | entity, entity_id, user_id, at, action, changes (jsonb) | report corrections, admin changes |

Derived (SQL views/queries → readonly DTOs): standings per group (with the group's rule set applied in
PHP), team player usage (regular/substitute), player game list, cup bracket.

### 2.9 Regions (decided 2026-12-13, PLAN M18)

One app and **one database for several regions** (SFFS Tischtennis Region Zürich, later e.g. Bern;
the term also fits STT's regional associations like OTTV or MTTV) instead of a copy per region, so
players stay one record across regions and joint tournaments are possible later.

- **Region** – name ("SFFS Tischtennis Region Zürich"), short name ("Zürich"), slug (`zh`). At first
  there is only `zh`; every existing season and club belongs to it.
- **Per region**: **seasons** (and with them all competitions, teams, matches, tournaments, blocked
  dates, registrations) and **clubs** (with their venues). A club belongs to exactly one region; a
  company playing in two regions is two clubs. Club slugs stay globally unique (`post`, `post-bern`).
- **Global**: persons, players, **licence numbers** (national: one sequence for all regions, as
  today), accounts, **Elo** and **classifications** (a player has one rating and one classification,
  whichever region they play in), content texts (§2.7).
- **Seasons**: slug `{region}-{start}-{end}` (`zh-2027-28`); the name stays `2027/28`, unique per
  region. **One current season per region**, so several seasons can be current at once; "Als aktuelle
  Saison setzen" only unsets the previous current season of the same region. Wherever seasons of
  several regions appear together (admin, career page, search results), the region's short name is
  shown with the name ("ZH 2027/28": the region's slug in capitals).
- **Players across regions**: registrations stay unique per player and season (WR 27.2: one club per
  season). A player can be registered in seasons of several regions at the same time – e.g. after
  switching to a club of another region during the season; **no check**. Club admins register players
  for the seasons of their own club's region, choosing from all players (any region).
- **Roles**: unchanged. The **TK** keeps all rights across all regions (no regional TK); club admins
  stay scoped to their club.
- **Where the region comes from**: the **path**. Region pages are under `/region/{slug}`; a
  season-scoped page gets the region from its season (the slug contains it), a club page from its club.
  "Current season" always means the current season of that region (club page default, club iCal feed,
  player page default = region of the latest registration). Pages without a region:
  - `/` lists **all current seasons** (each with its latest results and upcoming matches) – with a
    single region it looks as before.
  - There is no list of all regions' clubs (decided 2026-12-27, before: `/clubs`): each region page lists its
    clubs. "Vereine" in the navigation leads there – with several current seasons as an item of each region's menu.
  - `/players` (Elo ranking): "active" = played in a season of any region that started in the last two
    years (decided 2026-12-17; normally the current and the previous one – a region without recent seasons
    has no active players); the club column comes from the latest registration (any region).
  - Search: players registered in any current season rank first; results show the region with the
    season ("Muster AG, ZH 2027/28").
- **Elo and classifications are global**:
  - The replay covers the games of **all regions** in date order (a player's games in two regions
    count in one rating).
  - The **classification history** belongs to the player, not to a season: an entry has a "valid
    from" date (no season); "the classification in a season" is the one valid on the season's clamped
    date (§2.5). Carrying over the classification on registration is no longer needed – the latest valid
    entry simply applies.
  - **Elo ranges** are global per season year (start year, e.g. 2027 for all 2027/28 seasons); a year
    without its own table uses the newest earlier year's, else the built-in STT table.
  - **Each day of the rating history belongs to a season** (for the per-season figures): the season of the
    player's first game that day, else a season containing the day in which they play (a reset day between
    seasons moves to the next season's first day).
  - **Closing a season stays a TK action per season** – there is no global cut date; the seasons of a region
    are closed oldest first, the regions independently, each season once (classify and freeze, only one of
    them, or – when there is nothing left to do – neither). *Classifying*
    computes the new classifications of the season's players from their rating **on the season's last
    day** (from the rating history), valid from the next season. *Freezing* (optional) fixes **all**
    ratings up to the season's end date (all regions): the replay then starts from that snapshot and
    never replays earlier days. Freezes only move forward – freezing a season that ends before the
    latest freeze does nothing, so the order in which regions close does not matter. A result entered
    or corrected after a freeze for a day before it no longer changes ratings (as for closed seasons
    today); the closing dialog warns about matches without a result before the freeze date. A player
    classified by two regions' closings gets the later entry (normal history rule).
- **National region (later, not now)**: joint tournaments between regions will belong to a national
  region (e.g. `ch`) with its own seasons. It has no clubs; players will appear with their club from a
  regional registration. Its details (club lookup, who enters players, titles) are decided when it is
  needed.

## 3. Users & Roles

| Role | Capabilities |
|---|---|
| Public (anonymous) | Browse everything except personal contact data |
| Logged-in user | Enter the match report of a match without a result (league + cup) **of their club** (decided 2026-12-25; before: any match): the players registered for one of the two clubs in the season, the captains, the club admins of both clubs and the TK – more people than agree on the dates (2.2.5), as every registered player can be a substitute. Enter the games of a published tournament group: its players, the admins of their clubs and the TK – also partly, until 24 hours after its date or 30 minutes after the first entry, once complete 30 minutes after completing it (§2.3) – while the season is not over (afterwards only the TK, e.g. old seasons imported without all results) – not restricted to the home club (WR 7.3 duty stays with the home club, but the app doesn't enforce it). **Changes for 30 minutes after saving** by the user who entered it (2.2.3), afterwards corrections via TK. **Set the date and time the match was actually played** in the report (not in the future; a change is recorded in the schedule history: who, when). Future dates are set by the TK or agreed by the players, captains and club admins of the two teams (2.2.5, §2.4). See contact data. |
| Captain | A **label** on a team (contact person, e.g. for rescheduling); no extra rights, except that they act for their team when it agrees on match dates (2.2.5) and enter its results, also without being a player. The club chooses the captain among **its players registered for the season**, not necessarily a player of the team (decided 2026-12-25; before: any person); only the TK can set **any person**, who then stays selectable for the club; the team references the person directly. The captain can log in with their contact email like a player. |
| Club admin (any number per club) | For their own club only: register players for the season (Meldeliste, incl. late registrations until 31 Jan, provisional classification for new players, WR 28.2); register league teams + 3 regular players + captain (one of the club's players of the season), and cup teams (2 players, no captain); register players for tournaments (RLT) until the deadline; maintain venues, weekdays, start times; maintain the **contact email and mobile number of their registered players** (decided 2026-12-26) until the season is over, also after the deadlines – a player who already has a licence only once the TK has confirmed the registration, as clubs can register any existing player; an address that is another person's contact or login email is rejected |
| TK admin (Firmensport TK) | Everything: accounts & roles, seasons, categories/groups, schedule, classifications (confirm/override), cup categories & draw, tournaments (rounds, categories of entries, group draw, statuses), start page text, report corrections, forfeits |

**Authentication: personal accounts** (one login per person, no shared club logins). A person
can have several roles (e.g. club admin of a club + captain + TK admin). Roles are scoped to a club
(and season where relevant). **Login via magic link** (passwordless, link sent by email; Symfony
Security login link authenticator; valid 15 minutes, single use; "remember me" session of 60 days;
requests rate-limited; the form never reveals whether an address has an account; a link that is expired or
already used leads to the form with a message saying so).
The first TK account after deployment is created with `bin/console app:user:create <email> <first> <last> --tk`.
**Accounts of players and captains are created automatically** (decided 2026-12-26; before: only by the TK) when they first
request a login link with their **contact email**: players with a confirmed registration and captains of a team (not
withdrawn) in a season that is not over. Such an account has no role and stays after the season; what it may do depends on
the match or group. **All other accounts and all roles** are given by the TK (name, email, club, role). No self-signup of
unknown persons, no invitations by clubs. A contact email never opens an existing account with another login email, as
clubs can change it: that address gets an email saying so, without a link. Roles: `ROLE_USER` (every account), `ROLE_CLUB_ADMIN`
scoped to a club (club admin, checked via a Symfony security voter), `ROLE_TK`.

The **login email** of the account and the **contact email** of the person are independent (decided 2026-12-26): usually
the same, but changing one never changes the other. Login links go to the login email only, notifications to the
contact email. The admin's account list shows the contact email where it differs or is missing.

**Contact data** (phones, emails, addresses of captains, club admins, TK members, players of cup teams): visible to
**logged-in users only**; the public sees names and roles only.

## 4. Functional Requirements (draft)

1. Public: standings, group schedules, team pages, match reports, clubs, venues (with map link),
   player lists & player pages, cup brackets, start page text, season switcher/archive.
2. Match report entry form (league + cup): player selection from the club's registered players or
   "Unbekannter Spieler", no eligibility checks; set score validation (strict ITTF); auto-computed result.
3. Automatic standings and player usage per team (who played how often, regular players and substitutes
   distinguished – information for the TK, no rule checks).
4. **Schedule generation** (league): the app generates the double round robin for a group and
   proposes dates; the TK reviews and edits before publishing.
   - **Seeding** (decided 2026-12-07): per group by the sum of the 3 regular players' classifications
     in effect when the TK generates (strongest = seed 1; ties by team number, then name); the TK can
     change seeds and regenerate.
   - **Round order** (decided 2026-12-07): teams of the **same club play each other in the first
     round** (3 teams of a club in the lowest category: rounds 1–3); the **decisive matches 1–2, 3–4,
     … are the last round**, and in the rounds between, matches of close seeds tend to come later. The
     club rule wins over the seed rule (seed neighbours of one club play in round 1, the last round
     takes the next closest pairs). If not everything can be met, the best order is taken and the TK
     sees which wish was not met.
   - Pairings via circle method; Rückrunde = Vorrunde **in the same round order** with home/away
     swapped (derby first, decisive matches last in both halves); balanced home/away (who hosts the
     same-club match does not matter); odd team counts: one bye ("spielfrei") per team and half.
   - **Draft** (decided 2026-12-07): generated matches are stored as normal matches of the group but
     hidden until the TK **publishes the group's schedule** (only the TK sees them; not in lists or
     feeds; no report entry) – like the cup bracket. Generating again replaces the draft; changes in
     the draft are not recorded as postponements.
   - Dates proposed from the home team's venue weekday and default start time, rounds **spread
     evenly** over the season's Vorrunde/Rückrunde periods (one week per round), skipping blocked dates (holidays, school holidays, cup final evening
     – maintained by the TK per season).
   - Each venue has a **max. number of parallel matches** per evening (default 1); the generator
     respects it when proposing dates, counting the other matches at the venue that evening (published
     ones and other groups' drafts); the TK generates one group at a time. Manual date changes are not
     blocked – capacity conflicts are only highlighted. Non-blocking hint for a team playing twice in a
     week.
   - **No match numbers**: matches are identified by UUID and listed by date.
   - TK can regenerate before publishing; after publishing changes are edits (with history).
5. **Schedule page** across all groups and the cup: matches by date, filters by club, team,
   category, date range ("diese Woche"). Published tournament groups are listed too, as on the home page (the
   club filter finds the groups with one of the club's registered players). **iCal feeds** (`.ics`) per team and per club so players can
   subscribe in their calendar (updates on rescheduling).
6. No PDF generation in v1 for league and cup (match sheets, reports); tournament groups have a sheet to print (§2.3).
7. **Go-live** with season **2027/28**, including the **legacy seasons 2024/25–2026/27** imported from SQL
   exports of the old app (decided 2026-12-08, PLAN M16): a final import after the 2026/27 season ends
   (June 2027); if the new app takes over earlier, the then current state is imported (repeatable). The
   legacy seasons are shown as regular past seasons. Legacy data has set counts only (no set scores or
   balls), licence numbers and legacy club numbers (`legacy_id`) are kept; the old one-off events (`JT`,
   `TU`) and the pseudo-club "Gäste" (99) are not imported. Login accounts are created for each club's
   responsible person (club admin) from the old data.
8. Older seasons (23/24 and before) are not available as exports; not planned.
9. **Search** for clubs and players by name (§4.2).

### 4.1 Pages & URLs

**URL paths are in English** (route segments, anchors, query parameters); only the UI text is German.
Slugs are derived from names/years and may therefore look German (e.g. `zueri-nord`), which is fine.
**Readable slugs** for seasons and clubs; **UUIDv7** for teams, players, matches and competitions
(leagues, cups, later tournaments). No season-less redirect URLs (a redirect would only put the
season-specific URL into bookmarks); the home page, navigation and season selectors lead to the current
season (with several current seasons the navigation has a menu per region, by short name, with the season overview,
the season's competitions and the region's clubs; the page's region is highlighted and its menu shows the page's season – with a single
current season the competitions and "Vereine" are in the navigation itself), and the club iCal feed always serves it. All season-scoped pages live under the `/season/{season}` prefix – no path starts with a wildcard, so routes stay unambiguous and order-independent.
Slugs: lowercase ASCII, umlauts transliterated (`ü` → `ue`), e.g. region `zh`, season `zh-2027-28`, club `swiss-life`.

| URL | Page |
|---|---|
| `/` | Start page text, links into **all current seasons** (one per region, §2.9), latest results, upcoming matches |
| `/region/{region-slug}` | Region (§2.9): its clubs – the active ones (registered players or teams in the current season), the inactive ones collapsed below; without a current season all in one list – then its seasons; the current season is linked beside the title |
| `/season/{season}` | Season overview: key figures (registered players and clubs, «Shootingstar» = largest Elo gain, «Dauerbrenner» = most played games, singles and doubles, singles/doubles played in all competitions (on the players' card, so there are four cards), «Traumpaar» = pair with the largest difference of won and lost doubles, on a tie fewer defeats; the matches played per competition are on its card), competitions (league, cup, tournament), links to standings, schedule, clubs; once decided the winners – per league group (all matches finished: first of the standings), cup category (final) and tournament category (final complete) |
| `/league/{uuid}` | League: all group standings |
| `/group/{uuid}` | Group (e.g. "Gruppe A1"): standings + full schedule/results |
| `/cup/{uuid}` | Cup: bracket and seeding list (players, classification sums) per category; **no separate cup team pages** |
| `/match/{uuid}` | Match report (league or cup): date and venue with its full address (the name links to the venue on the club page; Google Maps link up to the day of the match – the same on the tournament group page); "Resultat erfassen" (logged in, while there is no result) / "Bearbeiten (bis 23:30)" (the user who entered it, 30 minutes) / "Bearbeiten" and "Spiel verwalten" (TK) |
| `/match/{uuid}/edit` | Same layout with inputs: report entry (logged in, while there is no result); date and time the match was played (anyone who may report; not in the future); TK: correction |
| `/match/{uuid}/manage` | "Spiel verwalten" (TK): date/time (also future), venue, status/forfeit, public note. Its own page, so nobody changes them by accident in the report form; the admin's match list links here instead of having an edit form (decided 2026-12-27) |
| `/match/{uuid}/dates` | Agree on the date of a match (league and cup) – propose, answer, enter an agreed date (only without a date), ask for a reschedule (players, captains and club admins of the two teams, TK; anonymous: login first, then back here) |
| `/team/{uuid}` | League team (no slug, decided 2026-12-13 – a season can have several leagues with the same clubs' teams, e.g. Bern's seniors «RUAG Thun S1»): schedule/results, captain, player usage (Stammspieler and Ersatzspieler with matches and singles score, doubles pairs with score), iCal link |
| `/club/{club-slug}` | Club (not season-scoped): club admins (contacts), **venues inline** (address, weekday, hall times, start time, map link; anchor `#venue-{id}` used by match pages – venues have no slug, decided 2026-12-13), iCal link. Season-dependent data – **teams and players** – defaults to the current season with a **season selector** (`?season=zh-2026-27`; only seasons of the club's region), same as the player page. Contacts if logged in. |
| `/season/{season}/schedule` | Schedule across all groups, cup and tournament groups with filters (`?club=…&team=…&category=…&from=…&to=…`) |
| `/season/{season}/players` | Player list (filter by club, search), classification – **later** (not in M9) |
| `/player/{uuid}` | Player page: teams, games list; defaults to the current season with a season selector (`?season=…`) |
| `/contact` | Contact page with imprint: the TK's Markdown text "Kontakt & Impressum" (§2.7), linked in the footer |
| `/privacy` | Privacy statement: the TK's Markdown text "Datenschutz", default text until saved (§2.7) |
| `/search?q=…` | Search results: clubs and players (§4.2); `/search/suggest?q=…` returns the suggestion list (HTML fragment) |
| `/tournament/{uuid}` | Tournament (e.g. RLT): rounds and groups per category, cumulative ranking, final |
| `/tournament-group/{uuid}` | Player group of a round: players with status, games with set scores, table, points of the round; `/edit` result entry (logged in, while open: until 24 hours after the date or 30 minutes after the first entry, once complete 30 minutes after completing – §2.3; TK corrects); `/manage` "Gruppe verwalten" (TK): evening, venue, leader and statuses; `/scoresheet.pdf` blank sheet to print; `/scoresheet` photo upload (§2.3) |
| `/players` | **Elo ranking** across seasons ("Spieler" in the main navigation, after "Vereine"): every player's latest rating; by default only active players (played in a season that started in the last two years), ranked; "inklusive inaktive" adds the others greyed out without rank. Columns: rank, player (→ career page), club and classification of the latest season (the classification the Elo maps to in brackets when it differs), Elo, trend (change over the last 12 months), highest Elo (date on hover), singles, last game. Filters club and name; sortable by Elo, trend or singles (column headers). |
| `/help/elo` | **How the Elo works** (linked from the career page, the ranking and `/help`; `/elo` until 2026-12-19): what counts, the formula with an example table (difference → win chance, points for the stronger/weaker winner), starting values, classification by the Elo ranges (the current season's table). |
| `/help` | **Help** (decided 2026-12-19, linked in the footer): `docs/hilfe.md` – overview of the app (source available on GitHub – no licence yet, so not called open source; features, differences to click-tt) and links to the guides and to `/help/elo`; written to render on GitHub too (links to other guides as `….md`, to app pages as `https://matchblatt.online/…`, rewritten by the app) |
| `/help/{results,club-admin,tk,calendar}` | The guides from `docs/` (`resultate-anleitung.md` for captains and players: report entry, live/offline, photo, several people at once in tournament groups; `club-admin-anleitung.md`; `tk-anleitung.md`; `kalender.md`: subscribing to the team and club feeds), public – also shown in the club administration and the admin |
| `/club/{club-slug}/history` | Club history ("Geschichte" tab after the season tabs): **titles** per competition and category and the **number of promotions and relegations** (the ▲/▼ below) (league: group won with all matches finished, category A = Regionalmeister; cup: final won; one line per category with its seasons) and a **league table with one row per season and one column per team number** – category (shaded by level) and final rank, ▲/▼ when the same team number plays a category higher/lower the next season (compared by the category letter – the sort only orders one competition; a season with a second league phase, as 2009/10, shows both: "C 6. → D 8.", the last one is compared), linked to the group table. Cup teams only count as titles (several per season and category, no continuity). |
| `/calendar/team/{uuid}.ics`, `/calendar/club/{club-slug}.ics` (always the current season, so a subscription keeps working across seasons) | iCal feeds |
| `/login` | Magic-link request; `/login/check` link target; `/logout` |
| `/me` | Redirect to the logged-in user's player page (login first if needed; without a player page: start page with a note). Target of the installed app's shortcut "Mein Spielerprofil"; the web manifest also has shortcuts to `/players` and to the clubs (`/region/zh`, fixed: the manifest is static and this region always exists) |
| `/club-admin/...` (club admins) | Player registrations, teams, cup teams, venues of own club |
| `/admin/...` (TK) | Seasons (incl. blocked dates), competitions, categories/groups, schedule generation, registrations & classifications, cup bracket, report corrections, unknown players, accounts, start page text |

### 4.2 Search (decided 2026-12-06)

- **Where**: a search field in the header on every public page (on small screens on its own line,
  full width – always visible rather than behind an icon). Suggestions appear while typing (from 2 characters, short debounce);
  Enter or "Alle Resultate" opens the results page `/search?q=…`, which also works without
  JavaScript.
- **What is found**: **clubs** (name and short name) and **players** – every player with a player
  page, i.e. registered in any season (current and past). No teams (reachable from the club page), no
  persons without a player record (e.g. TK members), no contact data.
- **Matching**: case- and accent-insensitive (`muller` finds "Müller", `zurich` "Zürich"); every
  word of the query must match the start of a word of the name, in any order (`erika mu` and
  `muster e` find "Erika Muster"; `bank` finds "Burri Bank"). Licence numbers are not searched.
- **Ranking**: players registered in the current season first, then by last and first name; clubs by
  name. Suggestions show up to 5 clubs and 8 players, the results page up to 50 per group (with a
  hint to refine the search when there are more).
- **Results show**: club – logo, name, current teams; player – name, club and season of the
  latest registration ("Muster AG, 2027/28"), linking to the player page.
- **Accessibility**: the suggestion list follows the ARIA combobox pattern (arrow keys, Enter,
  Escape, screen reader announcement of the number of results); without JavaScript the field is a
  plain GET form.
- **Protection**: public and read-only; each lookup is a cheap indexed query and only shows what is
  public anyway, so there is **no rate limit** (it would hit colleagues behind a shared company IP);
  general abuse protection is part of the go-live hardening (M12). The results page is `noindex`.

## 5. Non-functional Requirements

- Mobile-first, responsive, fast; stable, shareable URLs.
- UI language: **German only** (de-CH conventions: dates `dd.mm.yyyy`, no ß). Texts still go through
  Symfony Translation (single `de` locale) so a second language could be added later cheaply.
- Privacy: comply with Swiss nDSG; personal contact data not public.

## 6. Technology

### 6.1 Decided

- **Scope v1**: team championship (MM), team cup (MC), player statistics & classification,
  start page text/content, administration.
  **Later versions**: individual championships & other tournaments (2.6, on the tournament model of 2.3),
  import of legacy seasons (4, item 8), optional non-blocking rule-violation warnings.
- **Language/runtime**: latest stable **PHP** (8.6 at project start; always target the newest
  stable release), using modern features throughout:
  attributes (routing, validation, DI, ORM mapping, console commands, event listeners),
  `readonly` classes/properties, enums (backed enums for e.g. group level, competition type, match status,
  usage type regular/substitute), property hooks & asymmetric visibility, first-class callables, `#[\Override]`,
  pipe operator, `declare(strict_types=1)` everywhere, constructor property promotion.
- **Framework**: latest stable **Symfony** (8.2 at project start), full-stack (Twig, Forms, Validator, Security,
  Messenger, Mailer, Translation, AssetMapper).
- **Database**: latest **PostgreSQL** (19 at project start).
- **Static analysis / lint / formatting**: **Mago** (`mago lint`, `mago analyze`, `mago fmt`),
  enforced in CI; zero-error baseline from the start.
- **Persistence**: Doctrine ORM with attribute mapping for the write model (entities,
  forms), Doctrine Migrations for schema; read-heavy views (standings, player stats, usage statistics)
  as plain SQL via Doctrine DBAL hydrated into `readonly` DTOs, possibly backed by PostgreSQL views.
- **CSS**: **plain modern CSS** (nesting, custom properties, cascade layers, container queries),
  served via AssetMapper – no CSS framework, no Node build step.
- **Local development**: **Docker Compose** with **PostgreSQL** and the same PHP runtime as production.
  Today a PHP-FPM container with nginx in front; switching to **FrankenPHP** with M12 (see below).
- **PHP runtime** (decided 2026-12-08): **FrankenPHP** (PHP app server on Caddy) in development and
  production – one container for web server and PHP, automatic HTTPS (Let's Encrypt certificates,
  stored on a volume), HTTP/2 and HTTP/3; based on the Symfony Docker setup (`dunglas/symfony-docker`).
  Start in classic mode (one fresh app per request like PHP-FPM); worker mode only after testing on
  staging (services with state implement `ResetInterface`). Not RoadRunner/Swoole (extra integration,
  no benefit at this traffic).
- **Deployment/hosting** (decided 2026-12-08): **Infomaniak VPS Lite** (Swiss data centres, 2 vCPU,
  4 GB RAM, 60 GB NVMe, ~CHF 7.20/month with annual commitment) running the production Docker image
  with Docker Compose (FrankenPHP, PostgreSQL; ports 80/443 open, 443/UDP for HTTP/3). Unmanaged: automatic security updates, nightly
  backups of the database and uploads to Swiss storage (restore tested) and monitoring are set up as
  part of the deployment (M12). Mail via an SMTP relay on port 587/465 (outbound port 25 is blocked on
  the VPS), e.g. an Infomaniak mailbox of the domain with SPF/DKIM/DMARC. **Alternative**: Nine
  **Deploio** (Swiss managed PaaS, ~CHF 23–35/month with database; OS, updates and database backups
  managed) – would need uploads in object storage and a PostgreSQL version with the extensions below.
  Keep the app portable (12-factor config via env vars, Docker images usable in production, no
  provider-specific services), so a move stays possible.
  Requirement for the database: the standard PostgreSQL extensions `unaccent` and `pg_trgm`
  (search, §4.2; trusted extensions, enabled by the migration – available with common managed
  PostgreSQL offerings, on Azure after allow-listing them).

- **Frontend**: server-rendered Twig + Symfony UX (Turbo, Stimulus, Live Components for the match
  report form); no SPA.
- **Testing**: PHPUnit (latest), unit tests for domain logic (rule sets: points and ranking, set
  validation, schedule generator, cup seeding), functional tests with Symfony's WebTestCase, DB tests
  against a real PostgreSQL (Docker).
- **Code hosting & CI**: **GitHub** + **GitHub Actions**: `mago fmt --check`, `mago lint`,
  `mago analyze`, Doctrine schema validation, PHPUnit against a PostgreSQL service container;
  required to pass on pull requests.
- **PDF**: only the sheet of a tournament group (§2.3) – Dompdf from a Twig template (`src/Domain/Print`), QR code
  with `chillerlan/php-qrcode`.
- **AI**: scoresheet photo recognition (2.2.4) via the **Claude API** with the official Anthropic PHP
  SDK (`anthropic-ai/sdk`), model **Claude Sonnet 5.5** at effort **medium**, structured outputs; API key from the secrets
  vault / env (`ANTHROPIC_API_KEY`). The feature is optional: the app runs without a key.

## 7. Open Questions Log

See ❓ markers above. Resolved answers are recorded in the respective section.
