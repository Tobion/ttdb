<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Turns the raw input of one game in the match report form into a validated {@see GameResult}:
 * either set inputs ("11:5" or shorthand), or only the set score ("3:1") when ball points are unknown,
 * or an outcome without play (walkover for one side, not played).
 */
final class GameInputParser
{
    public const string OUTCOME_PLAYED = '';
    public const string OUTCOME_WALKOVER_HOME = 'walkover_home';
    public const string OUTCOME_WALKOVER_AWAY = 'walkover_away';
    public const string OUTCOME_NOT_PLAYED = 'not_played';

    /**
     * @param list<string|null> $sets set inputs in order; empty ones are ignored
     *
     * @throws InvalidScore
     */
    public static function parse(array $sets, ?string $setScore, string $outcome, int $setsToWin): GameResult
    {
        $sets = array_values(array_filter(
            array_map(static fn(?string $set): string => trim((string) $set), $sets),
            static fn(string $set): bool => '' !== $set,
        ));
        $setScore = trim((string) $setScore);

        if (self::OUTCOME_PLAYED !== $outcome) {
            if ([] !== $sets || '' !== $setScore) {
                throw new InvalidScore('score.game.outcome_with_sets');
            }

            return match ($outcome) {
                self::OUTCOME_WALKOVER_HOME => GameResult::walkover(Side::Home, $setsToWin),
                self::OUTCOME_WALKOVER_AWAY => GameResult::walkover(Side::Away, $setsToWin),
                self::OUTCOME_NOT_PLAYED => GameResult::notPlayed(),
                default => throw new InvalidScore('score.game.unknown_outcome'),
            };
        }

        if ([] !== $sets) {
            if ('' !== $setScore) {
                throw new InvalidScore('score.game.sets_and_set_score');
            }

            return GameResult::fromSets(array_map(SetScoreParser::parse(...), $sets), $setsToWin);
        }

        if ('' === $setScore) {
            throw new InvalidScore('score.game.missing');
        }

        $matches = [];

        if (1 !== preg_match('/^(\d)\s*[:\-., ]\s*(\d)$/', $setScore, $matches)) {
            throw new InvalidScore('score.game.invalid_set_count', ['%score%' => $setScore]);
        }

        return GameResult::fromSetCount((int) $matches[1], (int) $matches[2], $setsToWin);
    }
}
