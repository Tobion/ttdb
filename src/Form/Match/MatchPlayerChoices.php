<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Side;
use App\Entity\Game;
use App\Entity\MatchLineup;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\PlayerRegistrationRepository;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The players to choose from in {@see MatchReportType}, in groups: the team's regular players, players
 * who already played for the team, the club's other registered players – plus "Unbekannter Spieler" and
 * "Nicht angetreten".
 */
final readonly class MatchPlayerChoices
{
    public const string GROUP_REGULAR = 'regular';
    public const string GROUP_USED = 'used';
    public const string GROUP_SUBSTITUTE = 'substitute';
    private const array GROUP_ORDER = [self::GROUP_REGULAR => 0, self::GROUP_USED => 1, self::GROUP_SUBSTITUTE => 2];

    public function __construct(
        private PlayerRegistrationRepository $registrations,
        private Connection $connection,
        private TranslatorInterface $translator,
    ) {}

    /**
     * Players of the team's club registered for the season plus players already in the report (so
     * corrections keep working if a registration was withdrawn), by group and name.
     *
     * @return array<string, array<string, array{player: Player, label: string, group: string}>> side => id => player
     */
    public function forMatch(TeamMatch $match): array
    {
        $result = [Side::Home->value => [], Side::Away->value => []];

        foreach ([[Side::Home, $match->homeTeam], [Side::Away, $match->awayTeam]] as [$side, $team]) {
            if (!$team instanceof Team) {
                continue;
            }

            $regulars = array_map(static fn(Player $player): string => $player->id->toRfc4122(), $team->players());
            $used = $this->playedFor($team);
            $registered = array_map(
                static fn(PlayerRegistration $registration): Player => $registration->player,
                $this->registrations->findByClubAndSeason($team->club, $match->competition->season),
            );
            $inReport = array_filter(array_merge(
                array_map(static fn(MatchLineup $entry): ?Player => $entry->side === $side
                    ? $entry->player
                    : null, $match->lineup->toArray()),
                ...array_map(static fn(Game $game): array => $game->playersOf($side), $match->games->toArray()),
            ));

            foreach ([...$registered, ...$inReport] as $player) {
                $id = $player->id->toRfc4122();
                $result[$side->value][$id] = [
                    'player' => $player,
                    'label' => $player->person->sortName,
                    'group' => match (true) {
                        in_array($id, $regulars, strict: true) => self::GROUP_REGULAR,
                        in_array($id, $used, strict: true) => self::GROUP_USED,
                        default => self::GROUP_SUBSTITUTE,
                    },
                ];
            }

            uasort(
                $result[$side->value],
                static fn(array $a, array $b): int => (
                    [self::GROUP_ORDER[$a['group']], $a['label']] <=> [self::GROUP_ORDER[$b['group']], $b['label']]
                ),
            );
        }

        return $result;
    }

    /**
     * Grouped choices for the select (values: player id, "unknown", "none"), with the labels and the
     * licence numbers (shown and searchable in the autocomplete) and first names (shown beside the games) by value.
     *
     * @param array<string, array{player: Player, label: string, group: string}> $players
     *
     * @return array{choices: array<string, array<string, string>>, labels: array<string, string>, licences: array<string, ?int>, firstNames: array<string, string>}
     */
    public function choices(array $players): array
    {
        $choices = [];
        $labels = [];
        $licences = [];
        $firstNames = [];

        foreach ($players as $id => $entry) {
            $choices[$this->translator->trans('match.player_group.' . $entry['group'])][$id] = $id;
            $licence = $entry['player']->licenceNumber;
            // The licence in brackets also shows without JavaScript; the autocomplete shows it on the right.
            $labels[$id] = $entry['label'] . (null === $licence ? '' : sprintf(' (%d)', $licence));
            $licences[$id] = $licence;
            $firstNames[$id] = $entry['player']->person->firstName;
        }

        $other = $this->translator->trans('match.player_group.other');
        $choices[$other] = [
            MatchReportData::UNKNOWN_PLAYER => MatchReportData::UNKNOWN_PLAYER,
            MatchReportData::NO_PLAYER => MatchReportData::NO_PLAYER,
        ];
        $labels[MatchReportData::UNKNOWN_PLAYER] = $this->translator->trans('match.unknown_player');
        $labels[MatchReportData::NO_PLAYER] = $this->translator->trans('match.no_player');
        $firstNames[MatchReportData::UNKNOWN_PLAYER] = $this->translator->trans('match.unknown_player_short');
        $firstNames[MatchReportData::NO_PLAYER] = $this->translator->trans('match.no_player_short');

        return ['choices' => $choices, 'labels' => $labels, 'licences' => $licences, 'firstNames' => $firstNames];
    }

    /**
     * Players who played for the team (lineup or doubles) in one of its matches.
     *
     * @return list<string>
     */
    private function playedFor(Team $team): array
    {
        $sideOfTeam = "(m.home_team_id = :team AND %1\$s.side = 'home') OR (m.away_team_id = :team AND %1\$s.side = 'away')";

        return array_map(strval(...), $this->connection->fetchFirstColumn(
            sprintf(<<<'SQL'
                SELECT ml.player_id FROM match_lineup ml JOIN team_match m ON m.id = ml.match_id
                WHERE ml.player_id IS NOT NULL AND (%s)
                UNION
                SELECT gp.player_id FROM game_player gp JOIN game g ON g.id = gp.game_id JOIN team_match m ON m.id = g.match_id
                WHERE gp.player_id IS NOT NULL AND (%s)
                SQL, sprintf($sideOfTeam, 'ml'), sprintf($sideOfTeam, 'gp')),
            ['team' => $team->id->toRfc4122()],
        ));
    }
}
