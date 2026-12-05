<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Who stands at a lineup position on the sheet.
 */
final readonly class PlayerReading
{
    public const string PLAYER = 'player';
    public const string UNKNOWN = 'unknown';
    public const string ABSENT = 'absent';

    private const array KINDS = [self::PLAYER, self::UNKNOWN, self::ABSENT];

    /**
     * @param array<array-key, mixed> $entry one "lineup" entry of the answer
     */
    public static function fromAnswer(array $entry): self
    {
        $kind = AnswerValues::string($entry['kind'] ?? null);
        $playerId = AnswerValues::string($entry['player_id'] ?? null);

        return new self(
            in_array($kind, self::KINDS, strict: true) ? $kind : self::UNKNOWN,
            '' === $playerId ? null : $playerId,
            AnswerValues::string($entry['written_name'] ?? null),
            true === ($entry['certain'] ?? null),
        );
    }

    public function __construct(
        /** one of the constants */
        public string $kind,
        /** id of a {@see RosterPlayer} when $kind is PLAYER */
        public ?string $playerId,
        /** the name as written on the sheet (for display) */
        public string $writtenName,
        public bool $certain,
    ) {}
}
