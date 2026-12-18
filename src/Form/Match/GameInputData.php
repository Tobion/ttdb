<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameInputParser;
use App\Domain\Match\GameResult;
use App\Domain\Match\GameStatus;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\GameReading;
use App\Entity\Game;

/**
 * Raw input of one game; turned into a result by {@see GameInputParser}.
 */
final class GameInputData
{
    public ?string $set1 = null;
    public ?string $set2 = null;
    public ?string $set3 = null;
    public ?string $set4 = null;
    public ?string $set5 = null;

    /** Only the set score ("3:1") when the ball points are not known. */
    public ?string $setScore = null;

    public string $outcome = GameInputParser::OUTCOME_PLAYED;

    public static function fromGame(Game $game): self
    {
        $data = new self();
        [$data->set1, $data->set2, $data->set3, $data->set4, $data->set5] = [
            ...array_map('strval', $game->setScores()),
            null,
            null,
            null,
            null,
            null,
        ];

        if (GameStatus::Played === $game->status && $game->sets->isEmpty()) {
            $data->setScore = $game->homeSets . ':' . $game->awaySets;
        }

        $data->outcome = match ($game->status) {
            GameStatus::Played => GameInputParser::OUTCOME_PLAYED,
            GameStatus::NotPlayed => GameInputParser::OUTCOME_NOT_PLAYED,
            GameStatus::Walkover => Side::Home === $game->winner()
                ? GameInputParser::OUTCOME_WALKOVER_HOME
                : GameInputParser::OUTCOME_WALKOVER_AWAY,
        };

        return $data;
    }

    /**
     * As read from a scoresheet photo; empty if the game was not found.
     */
    public static function fromReading(?GameReading $game): self
    {
        $input = new self();

        if (null === $game) {
            return $input;
        }

        $input->outcome = match ($game->outcome) {
            GameReading::WALKOVER_HOME => GameInputParser::OUTCOME_WALKOVER_HOME,
            GameReading::WALKOVER_AWAY => GameInputParser::OUTCOME_WALKOVER_AWAY,
            GameReading::NOT_PLAYED => GameInputParser::OUTCOME_NOT_PLAYED,
            default => GameInputParser::OUTCOME_PLAYED,
        };

        if (GameInputParser::OUTCOME_PLAYED !== $input->outcome) {
            return $input;
        }

        [$input->set1, $input->set2, $input->set3, $input->set4, $input->set5] = [
            ...array_slice($game->sets, offset: 0, length: 5),
            null,
            null,
            null,
            null,
            null,
        ];
        $input->setScore = [] === $game->sets && '' !== $game->setScore ? $game->setScore : null;

        return $input;
    }

    /**
     * Nothing entered: no sets, no set score, outcome "played".
     */
    public function isEmpty(): bool
    {
        return (
            GameInputParser::OUTCOME_PLAYED === $this->outcome
            && '' === trim((string) $this->setScore)
            && [] === array_filter($this->sets(), static fn(?string $set): bool => '' !== trim((string) $set))
        );
    }

    /**
     * The result as a comparable string ('' when empty): the same for "5" and "11:5"; invalid input by its text.
     */
    public function key(): string
    {
        if ($this->isEmpty()) {
            return '';
        }

        $result = $this->result();

        return (string) json_encode(
            null === $result
                ? ['invalid', $this->sets(), $this->setScore, $this->outcome]
                : [$result->status->value, $result->homeSets, $result->awaySets, array_map('strval', $result->sets)],
        );
    }

    /**
     * @return list<string|null>
     */
    public function sets(): array
    {
        return [$this->set1, $this->set2, $this->set3, $this->set4, $this->set5];
    }

    /**
     * @throws InvalidScore
     */
    public function parse(): GameResult
    {
        return GameInputParser::parse($this->sets(), $this->setScore, $this->outcome, MatchFormat::SETS_TO_WIN);
    }

    /**
     * @return GameResult|null null while the input is incomplete or invalid
     */
    public function result(): ?GameResult
    {
        try {
            return $this->parse();
        } catch (InvalidScore) {
            return null;
        }
    }
}
