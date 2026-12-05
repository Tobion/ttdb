<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameInputParser;
use App\Domain\Match\GameResult;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\Side;
use App\Entity\Game;
use App\Entity\MatchLineup;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\PlayerRegistrationRepository;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Bridges {@see MatchReportType} and {@see MatchReport}: the players to choose from and the conversion of
 * the submitted data (score input parsed by {@see GameInputParser}; errors are added to the form).
 */
final readonly class MatchReportMapper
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
    public function selectablePlayers(TeamMatch $match): array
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

        return $choices + [$this->translator->trans('match.unknown_player') => MatchReportData::UNKNOWN_PLAYER];
    }

    /**
     * Converts the submitted data of the form; game and lineup errors are added to the form.
     *
     * @param array<string, array<string, array{player: Player, label: string}>> $players
     */
    public function toReport(TeamMatch $match, MatchReportData $data, FormInterface $form, array $players): ?MatchReport
    {
        $format = $match->competition->format;
        $player = static fn(Side $side, ?string $id): ?Player => $players[$side->value][(string) $id]['player'] ?? null;
        $lineup = [];
        $doubles = [];

        foreach ([Side::Home, Side::Away] as $side) {
            $chosen = [];

            foreach ($format->positions($side) as $position) {
                $chosen[$position] = $data->lineup[$position] ?? null;
                $lineup[$position] = $player($side, $chosen[$position]);
            }

            $pair = [$data->doubles[$side->value . '1'] ?? null, $data->doubles[$side->value . '2'] ?? null];
            $doubles[$side->value] = array_map(static fn(?string $id): ?Player => $player($side, $id), $pair);
            $this->rejectDuplicates($form->get('lineup'), array_values($chosen));

            if (MatchFormat::League3v3 === $format) {
                $this->rejectDuplicates($form->get('doubles'), $pair);
            }
        }

        $games = $this->parseGames($format, $data, $form->get('games'));

        return 0 === $form->getErrors(deep: true)->count()
            ? new MatchReport($lineup, $doubles, $games, $data->startedAt, $data->endedAt, $data->remarks)
            : null;
    }

    /**
     * @return array<int, GameResult> game number => result (games with invalid input are missing)
     */
    private function parseGames(MatchFormat $format, MatchReportData $data, FormInterface $form): array
    {
        $games = [];

        foreach ($format->games() as $definition) {
            $input = $data->games[$definition->number];

            try {
                $games[$definition->number] = GameInputParser::parse(
                    $input->sets(),
                    $input->setScore,
                    $input->outcome,
                    MatchFormat::SETS_TO_WIN,
                );
            } catch (InvalidScore $exception) {
                $form->get((string) $definition->number)->addError(new FormError($this->translator->trans(
                    $exception->messageKey,
                    $exception->parameters,
                    'validators',
                )));
            }
        }

        return $games;
    }

    /**
     * @param list<string|null> $choices
     */
    private function rejectDuplicates(FormInterface $form, array $choices): void
    {
        if (self::hasDuplicates($choices)) {
            $form->addError(new FormError($this->translator->trans('match.player_twice', [], 'validators')));
        }
    }

    /**
     * @param list<string|null> $choices player ids; unknown players may appear several times
     */
    private static function hasDuplicates(array $choices): bool
    {
        $known = array_filter(
            $choices,
            static fn(?string $id): bool => null !== $id && MatchReportData::UNKNOWN_PLAYER !== $id,
        );

        return count($known) !== count(array_unique($known));
    }
}
