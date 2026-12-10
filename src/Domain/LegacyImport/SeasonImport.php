<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Player;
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

    /** @var array<int, Player> by licence number */
    public array $players = [];

    /** @var array<int, int> licence number => classification of the season (SFSClass) */
    public array $classifications = [];

    /** @var array<int, Venue> by hall slot (Hallentermine.HtNr) */
    public array $venues = [];

    /** @var array<string, Team> league teams by "club number-team number" */
    public array $leagueTeams = [];

    /** @var array<string, Team> cup teams by "club number-team number" */
    public array $cupTeams = [];

    /** @var array<int, ?TournamentEntry> ranking tournament entries by licence number (null: player unknown) */
    public array $tournamentEntries = [];

    /** @var ?array<int, list<LegacyGame>> stored games by event number, see {@see games()} */
    private ?array $games = null;

    /** @var ?array<int, LegacyRow> events by number */
    private ?array $events = null;

    public function __construct(
        public readonly LegacySource $source,
        public readonly Season $season,
        public readonly ImportReport $report,
    ) {}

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

        return $this->games[$event] ?? [];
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
     * played – in EvDate1, which its result pages show: EvDate1 counts, EvDate only without it.
     */
    public function eventStart(int $number): ?\DateTimeImmutable
    {
        $event = $this->event($number);
        $dates = array_filter(
            [$event?->nullableString('EvDate1'), $event?->nullableString('EvDate')],
            static fn(?string $date): bool => null !== $date && !str_starts_with($date, '0000'),
        );
        $date = array_values($dates)[0] ?? null;

        if (null === $event || null === $date) {
            return null;
        }

        $start = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date . ' ' . ($event->nullableString('EvTime') ?? '00:00:00'),
        );

        return false === $start ? null : $start;
    }
}
