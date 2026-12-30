<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Domain\Match\MatchFormat;

/**
 * One case of the evaluation set (PLAN M13): a photo, the match context with the registered players'
 * names, and the correct reading. Case file (JSON, next to the photo):
 *
 *     {"image": "sheet.jpeg",
 *      "match": {"home_team": "Swiss Life 2", "away_team": "ZKB 2", "category": "Kategorie B",
 *                "date": "2026-12-03", "format": "league_3v3"},
 *      "home_players": ["Torsten Steiger", ...], "away_players": [...],
 *      "expected": {"lineup": {"A": "Torsten Steiger", ..., "Z": "absent"},
 *                   "doubles": {"home": ["A", "B"], "away": ["X", "Y"]},
 *                   "games": {"1": "11:9 11:9 11:3", "3": "walkover_home", "5": "set 3:1", ...},
 *                   "totals": {"sets": "25:13", "points": "7:3"}}}
 *
 * Lineup values: a player name from the lists, "absent" or "unknown".
 */
final readonly class ScoresheetEvaluation
{
    /**
     * @param array<string, string> $playerNames roster id => name
     * @param array<array-key, mixed> $expected
     */
    private function __construct(
        public string $name,
        public string $image,
        public string $mediaType,
        public ScoresheetContext $context,
        private array $playerNames,
        private array $expected,
    ) {}

    /**
     * @throws \InvalidArgumentException for an unusable case file
     */
    public static function fromFile(string $path): self
    {
        // The decoded case file is untyped by nature; it is checked right below.
        // @mago-expect analysis:mixed-assignment
        $data = json_decode((string) file_get_contents($path), associative: true);

        if (
            !is_array($data)
            || !is_string($data['image'] ?? null)
            || !is_array($data['match'] ?? null)
            || !is_array($data['expected'] ?? null)
        ) {
            throw new \InvalidArgumentException(sprintf('%s: needs "image", "match" and "expected".', $path));
        }

        $image = dirname($path) . '/' . $data['image'];

        if (!is_file($image)) {
            throw new \InvalidArgumentException(sprintf('%s: image "%s" not found.', $path, $data['image']));
        }

        $match = $data['match'];
        $names = [];
        /** @return list<RosterPlayer> */
        $roster = static function (mixed $list, string $prefix) use (&$names): array {
            $players = [];

            foreach (AnswerValues::strings($list) as $index => $name) {
                $id = $prefix . ($index + 1);
                $names[$id] = $name;
                $players[] = new RosterPlayer($id, $name);
            }

            return $players;
        };
        $date = is_string($match['date'] ?? null) ? new \DateTimeImmutable($match['date']) : null;

        return new self(
            basename($path, suffix: '.json'),
            (string) file_get_contents($image),
            self::mediaType($image),
            new ScoresheetContext(
                MatchFormat::from(
                    is_string($match['format'] ?? null) ? $match['format'] : MatchFormat::League3v3->value,
                ),
                is_string($match['home_team'] ?? null) ? $match['home_team'] : '',
                is_string($match['away_team'] ?? null) ? $match['away_team'] : '',
                is_string($match['category'] ?? null) ? $match['category'] : null,
                $date,
                $roster($data['home_players'] ?? null, prefix: 'h'),
                $roster($data['away_players'] ?? null, prefix: 'a'),
            ),
            $names,
            $data['expected'],
        );
    }

    private static function mediaType(string $image): string
    {
        $type = mime_content_type($image);

        return false === $type ? 'image/jpeg' : $type;
    }

    /**
     * @return list<array{type: string, field: string, expected: string, actual: string}>
     */
    public function compare(ScoresheetReading $reading): array
    {
        return new ScoresheetComparison($this->playerNames)->compare($this->expected, $reading);
    }
}
