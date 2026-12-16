<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * One game as written on the sheet; scores from the home team's view.
 */
final readonly class GameReading
{
    public const string PLAYED = 'played';
    public const string WALKOVER_HOME = 'walkover_home';
    public const string WALKOVER_AWAY = 'walkover_away';
    public const string NOT_PLAYED = 'not_played';

    private const array OUTCOMES = [self::PLAYED, self::WALKOVER_HOME, self::WALKOVER_AWAY, self::NOT_PLAYED];

    /**
     * @param array<array-key, mixed> $entry one "games" entry of the answer
     */
    public static function fromAnswer(array $entry): self
    {
        $outcome = AnswerValues::string($entry['outcome'] ?? null);

        return new self(
            AnswerValues::strings($entry['sets'] ?? null),
            AnswerValues::string($entry['set_score'] ?? null),
            in_array($outcome, self::OUTCOMES, strict: true) ? $outcome : self::PLAYED,
            true === ($entry['certain'] ?? null),
            AnswerValues::string($entry['doubt'] ?? null),
        );
    }

    /**
     * @param list<string> $sets e.g. ["11:9", "8:11"]
     */
    public function __construct(
        public array $sets,
        /** only the set result ("3:1") when the set scores are not written */
        public string $setScore,
        /** one of the constants */
        public string $outcome,
        public bool $certain,
        /** why it is not certain, in German for the user; empty if not told */
        public string $doubt = '',
    ) {}
}
