<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameInputParser;
use App\Domain\Match\GameStatus;
use App\Domain\Match\Side;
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
     * @return list<string|null>
     */
    public function sets(): array
    {
        return [$this->set1, $this->set2, $this->set3, $this->set4, $this->set5];
    }
}
