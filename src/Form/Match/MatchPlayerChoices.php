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
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The players to choose from in {@see MatchReportType}.
 */
final readonly class MatchPlayerChoices
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
        private TranslatorInterface $translator,
    ) {}

    /**
     * Players of the team's club registered for the season, regular players of the team first, plus
     * players already in the report (so corrections keep working if a registration was withdrawn).
     *
     * @return array<string, array<string, array{player: Player, label: string}>> side => id => player
     */
    public function forMatch(TeamMatch $match): array
    {
        $result = [Side::Home->value => [], Side::Away->value => []];

        foreach ([[Side::Home, $match->homeTeam], [Side::Away, $match->awayTeam]] as [$side, $team]) {
            if (!$team instanceof Team) {
                continue;
            }

            $regulars = array_map(static fn(Player $player): string => $player->id->toRfc4122(), $team->players());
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
                    'label' => $player->person->sortName . (in_array($id, $regulars, strict: true) ? ' ★' : ''),
                ];
            }

            uasort(
                $result[$side->value],
                static fn(array $a, array $b): int => (
                    [!str_ends_with($a['label'], '★'), $a['label']] <=> [!str_ends_with($b['label'], '★'), $b['label']]
                ),
            );
        }

        return $result;
    }

    /**
     * @param array<string, array{player: Player, label: string}> $players
     *
     * @return array<string, string> label => id
     */
    public function choices(array $players): array
    {
        $choices = [];

        foreach ($players as $id => $entry) {
            $choices[$entry['label']] = $id;
        }

        return $choices
        + [
            $this->translator->trans('match.unknown_player') => MatchReportData::UNKNOWN_PLAYER,
            $this->translator->trans('match.no_player') => MatchReportData::NO_PLAYER,
        ];
    }
}
