<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TournamentEntry;
use App\Entity\Venue;

/**
 * The state of importing one legacy season: the source, the season and the records already imported, by
 * their legacy keys, so later steps can link to them.
 */
final class SeasonImport
{
    /** @var array<int, Club> by legacy club number (ClNr) */
    public array $clubs = [];

    /** @var array<int, Person> by legacy official number (Offizielle.Nummer) */
    public array $officials = [];

    /** @var array<string, Person> who has an e-mail address (lowercase), see {@see LegacyEmails} */
    public array $emailHolders = [];

    /** @var array<int, Person> by legacy official number: the person with the official's e-mail address, if it has one */
    public array $officialEmailHolders = [];

    /** @var array<int, Player> by licence number */
    public array $players = [];

    /** @var array<int, int> licence number => classification of the season (SFSClass) */
    public array $classifications = [];

    /** @var array<int, Venue> by hall slot (Hallentermine.HtNr) */
    public array $venues = [];

    /** @var array<string, Team> league teams by "phase:club number-team number" (see LeagueImport) */
    public array $leagueTeams = [];

    /** @var array<string, Venue> the league teams' hall slots by the same key (also of another club) */
    public array $homeHalls = [];

    /** @var array<string, Team> cup teams by "club number-team number" */
    public array $cupTeams = [];

    /** @var array<int, ?TournamentEntry> ranking tournament entries by licence number (null: player unknown) */
    public array $tournamentEntries = [];

    /** @var array<int, string> ranking tournament category name by licence number: the one most evenings had */
    public array $tournamentCategoryOf = [];

    /** @var ?array<int, list<LegacyGame>> stored games by event number, see {@see games()} */
    private ?array $games = null;

    /** @var ?array<int, LegacyRow> events by number */
    private ?array $events = null;

    public function __construct(
        public readonly LegacySource $source,
        public readonly Season $season,
        public readonly ImportReport $report,
        /** Whether the season was over when imported: what never happened in it (no teams, no results) is left out. */
        public readonly bool $over = false,
    ) {}

    /**
     * The mapping key of a legacy record in the season's region (SPEC §2.9): every region's old app numbered
     * its records on its own, e.g. "be:official:12".
     */
    public function key(string $key): string
    {
        return self::regionKey($this->season->region, $key);
    }

    public static function regionKey(Region $region, string $key): string
    {
        return $region->slug . ':' . $key;
    }

    /**
     * The stored games of an event in storage order (results without type or event are skipped).
     *
     * @return list<LegacyGame>
     */
    public function games(int $event): array
    {
        if (null === $this->games) {
            $this->games = [];

            foreach ($this->source->rows(LegacyTable::Games) as $row) {
                $game = match ($row->string('SrType')) {
                    'E' => new LegacyGame(
                        [$row->int('SrLiz11')],
                        [$row->int('SrLiz21')],
                        $row->int('SrSatz1'),
                        $row->int('SrSatz2'),
                    ),
                    'D' => new LegacyGame(
                        [$row->int('SrLiz11'), $row->int('SrLiz12')],
                        [$row->int('SrLiz21'), $row->int('SrLiz22')],
                        $row->int('SrSatz1'),
                        $row->int('SrSatz2'),
                    ),
                    default => null,
                };

                if (null === $game) {
                    // Empty rows (no type, no event) are left-overs of the old app's forms.
                    if (0 !== $row->int('SrEvNr')) {
                        $this->report->note(sprintf('Result %d without type skipped.', $row->int('SrNr')));
                    }

                    continue;
                }

                $this->games[$row->int('SrEvNr')][] = $game;
            }
        }

        return self::withoutRepetition($this->games[$event] ?? []);
    }

    public function event(int $number): ?LegacyRow
    {
        if (null === $this->events) {
            $this->events = [];

            foreach ($this->source->rows(LegacyTable::Events) as $row) {
                $this->events[$row->int('EvNr')] = $row;
            }
        }

        return $this->events[$number] ?? null;
    }

    /**
     * Whether the event has a start time of its own (EvTime): the old app mostly stored none ("00:00:00").
     */
    public function eventHasTime(int $number): bool
    {
        $time = $this->event($number)?->nullableString('EvTime');

        return null !== $time && '00:00:00' !== $time;
    }

    /**
     * Date and start time of an event, null if unknown. The old app kept the originally scheduled date in
     * EvDate and the actual one – set when a match was rescheduled or its result entered with the date it was
     * played – in EvDate1, which its result pages show: EvDate1 counts, EvDate only without it. Before about
     * 2020 the old app often stored an entered "24.08.2009" as 2024-08-20 (year from the day, day "20" from
     * the year): such a date outside the season is read back ({@see readBackDate()}), else EvDate is taken.
     */
    public function eventStart(int $number): ?\DateTimeImmutable
    {
        $event = $this->event($number);

        if (null === $event) {
            return null;
        }

        $date =
            $this->plausibleDate($event->nullableString('EvDate1'))
            ?? $this->readBackDate($event->nullableString('EvDate1'))
            ?? $this->plausibleDate($event->nullableString('EvDate'));

        if (null === $date) {
            return null;
        }

        $start = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date . ' ' . ($event->nullableString('EvTime') ?? '00:00:00'),
        );

        return false === $start ? null : $start;
    }

    /**
     * The date if it lies within the season (July of its start year to September of the next one).
     */
    private function plausibleDate(?string $date): ?string
    {
        $year = $this->season->startYear;

        return null !== $date && $date >= $year . '-07-01' && $date <= ($year + 1) . '-09-30' ? $date : null;
    }

    /**
     * A date stored as "20YY-MM-20" for an entered "YY.MM.20…": day YY, month MM, in the season's year of that
     * month; null if the date is not of that form or not plausible.
     */
    private function readBackDate(?string $date): ?string
    {
        $parts = [];

        if (null === $date || 1 !== preg_match('/^20(\d{2})-(\d{2})-20$/', $date, $parts)) {
            return null;
        }

        [, $day, $month] = array_map(intval(...), $parts);
        $year = $month >= 7 ? $this->season->startYear : $this->season->startYear + 1;

        return checkdate($month, $day, $year)
            ? $this->plausibleDate(sprintf('%d-%02d-%02d', $year, $month, $day))
            : null;
    }

    /**
     * Some matches were stored twice (the whole sequence of games again): taken once.
     *
     * @param list<LegacyGame> $games
     *
     * @return list<LegacyGame>
     */
    private static function withoutRepetition(array $games): array
    {
        $half = intdiv(count($games), num2: 2);

        if (0 === $half || 0 !== (count($games) % 2)) {
            return $games;
        }

        $values = static fn(LegacyGame $game): array => [$game->home, $game->away, $game->homeSets, $game->awaySets];
        $first = array_slice($games, offset: 0, length: $half);
        $repeated = array_map($values, $first) === array_map($values, array_slice($games, offset: $half));

        return $repeated ? $first : $games;
    }
}
