<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameDefinition;
use App\Domain\Match\GameInputParser;
use App\Domain\Match\GameResult;
use App\Domain\Match\GameStatus;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\Side;
use App\Entity\Player;
use App\Entity\TeamMatch;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Converts the submitted data of {@see MatchReportType} to a {@see MatchReport} (score input parsed by
 * {@see GameInputParser}; errors are added to the form).
 */
final readonly class MatchReportMapper
{
    public function __construct(
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    /**
     * Game and lineup errors are added to the form.
     *
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players
     */
    public function toReport(TeamMatch $match, MatchReportData $data, FormInterface $form, array $players): ?MatchReport
    {
        $noShow = $data->noShow;

        if (null !== $noShow) {
            $this->rejectFutureDate($data, $form);

            return 0 === $form->getErrors(deep: true)->count()
                ? MatchReport::noShow($noShow, $data->remarks, $data->playedAt)
                : null;
        }

        return $this->playedReport($match, $data, $form, $players);
    }

    /**
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players
     */
    private function playedReport(
        TeamMatch $match,
        MatchReportData $data,
        FormInterface $form,
        array $players,
    ): ?MatchReport {
        $format = $match->competition->format;
        $player = static fn(Side $side, ?string $id): ?Player => $players[$side->value][(string) $id]['player'] ?? null;
        $lineup = [];
        $doubles = [];

        foreach ([Side::Home, Side::Away] as $side) {
            $chosen = [];

            foreach ($format->positions($side) as $position) {
                $chosen[$position] = $data->lineup[$position] ?? null;

                if (MatchReportData::NO_PLAYER !== $chosen[$position]) {
                    $lineup[$position] = $player($side, $chosen[$position]);
                }
            }

            $pair = $data->doublesPair($side);
            $doubles[$side->value] = array_values(array_map(
                static fn(?string $id): ?Player => $player($side, $id),
                array_filter($pair, static fn(?string $id): bool => MatchReportData::NO_PLAYER !== $id),
            ));
            $this->rejectDuplicates($form->get('lineup'), $chosen);

            if (MatchFormat::League3v3 === $format) {
                $this->rejectDuplicates($form->get('doubles'), [
                    $side->value . '1' => $pair[0],
                    $side->value . '2' => $pair[1],
                ]);
            }
        }

        $games = $this->parseGames($format, $data, $form->get('games'));
        $this->rejectGamesWithoutPlayer($format, $data, $games, $form->get('games'));

        $this->rejectFutureDate($data, $form);

        return 0 === $form->getErrors(deep: true)->count()
            ? new MatchReport($lineup, $doubles, $games, $data->remarks, $data->playedAt)
            : null;
    }

    private function rejectFutureDate(MatchReportData $data, FormInterface $form): void
    {
        if (null !== $data->playedAt && $data->playedAt > $this->clock->now()) {
            $form->get('playedAt')->addError(new FormError($this->translator->trans(
                'match.played_in_future',
                [],
                'validators',
            )));
        }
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
     * A game where a player did not appear ("nicht angetreten") is a walkover for the opponent or not
     * played (WR 14.2).
     *
     * @param array<int, GameResult> $games
     */
    private function rejectGamesWithoutPlayer(
        MatchFormat $format,
        MatchReportData $data,
        array $games,
        FormInterface $form,
    ): void {
        foreach ($format->games() as $definition) {
            $result = $games[$definition->number] ?? null;

            if (null === $result || GameStatus::NotPlayed === $result->status) {
                continue;
            }

            $without = array_values(array_filter([Side::Home, Side::Away], static fn(Side $side): bool => in_array(
                MatchReportData::NO_PLAYER,
                self::choicesOf($definition, $side, $data),
                strict: true,
            )));
            if ([] === $without) {
                continue;
            }

            if (
                count($without) === 1
                && GameStatus::Walkover === $result->status
                && $without[0] !== $result->winner()
            ) {
                continue;
            }

            $form->get((string) $definition->number)->addError(
                new FormError(
                    count($without) === 2
                        ? $this->translator->trans('match.game_without_players', [], 'validators')
                        : $this->translator->trans(
                            'match.game_without_player',
                            ['%side%' => $this->translator->trans('match.side.' . $without[0]->opponent()->value)],
                            'validators',
                        ),
                ),
            );
        }
    }

    /**
     * @return list<string|null> the choices of the players of a side in a game
     */
    private static function choicesOf(GameDefinition $definition, Side $side, MatchReportData $data): array
    {
        if ($definition->hasFreePlayerChoice()) {
            return $data->doublesPair($side);
        }

        return array_map(
            static fn(string $position): ?string => $data->lineup[$position] ?? null,
            Side::Home === $side ? $definition->homePositions : $definition->awayPositions,
        );
    }

    /**
     * The error is added to every field with the player; the form shows it once per team.
     *
     * @param array<string, string|null> $choices field => player id; "unknown" and "no player" may appear several times
     */
    private function rejectDuplicates(FormInterface $form, array $choices): void
    {
        $known = array_filter(
            $choices,
            static fn(?string $id): bool => (
                null !== $id
                && MatchReportData::UNKNOWN_PLAYER !== $id
                && MatchReportData::NO_PLAYER !== $id
            ),
        );

        foreach ($known as $field => $id) {
            if (count(array_keys($known, $id, strict: true)) <= 1) {
                continue;
            }

            $form->get($field)->addError(new FormError($this->translator->trans(
                'match.player_twice',
                [],
                'validators',
            )));
        }
    }
}
