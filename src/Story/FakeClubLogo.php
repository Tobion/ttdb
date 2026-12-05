<?php

declare(strict_types=1);

namespace App\Story;

/**
 * Generates simple club logos for the development data without an image extension: a coloured rounded
 * square with up to two initials in a 5×7 pixel font, encoded as PNG with zlib.
 */
final class FakeClubLogo
{
    private const int SIZE = 128;
    private const int RADIUS = 24;

    /** 5×7 pixel letters, one string per row */
    private const array FONT = [
        'A' => ['.###.', '#...#', '#...#', '#####', '#...#', '#...#', '#...#'],
        'B' => ['####.', '#...#', '#...#', '####.', '#...#', '#...#', '####.'],
        'C' => ['.####', '#....', '#....', '#....', '#....', '#....', '.####'],
        'D' => ['####.', '#...#', '#...#', '#...#', '#...#', '#...#', '####.'],
        'E' => ['#####', '#....', '#....', '####.', '#....', '#....', '#####'],
        'F' => ['#####', '#....', '#....', '####.', '#....', '#....', '#....'],
        'G' => ['.####', '#....', '#....', '#..##', '#...#', '#...#', '.###.'],
        'H' => ['#...#', '#...#', '#...#', '#####', '#...#', '#...#', '#...#'],
        'I' => ['#####', '..#..', '..#..', '..#..', '..#..', '..#..', '#####'],
        'J' => ['..###', '...#.', '...#.', '...#.', '...#.', '#..#.', '.##..'],
        'K' => ['#...#', '#..#.', '#.#..', '##...', '#.#..', '#..#.', '#...#'],
        'L' => ['#....', '#....', '#....', '#....', '#....', '#....', '#####'],
        'M' => ['#...#', '##.##', '#.#.#', '#.#.#', '#...#', '#...#', '#...#'],
        'N' => ['#...#', '##..#', '#.#.#', '#..##', '#...#', '#...#', '#...#'],
        'O' => ['.###.', '#...#', '#...#', '#...#', '#...#', '#...#', '.###.'],
        'P' => ['####.', '#...#', '#...#', '####.', '#....', '#....', '#....'],
        'Q' => ['.###.', '#...#', '#...#', '#...#', '#.#.#', '#..#.', '.##.#'],
        'R' => ['####.', '#...#', '#...#', '####.', '#.#..', '#..#.', '#...#'],
        'S' => ['.####', '#....', '#....', '.###.', '....#', '....#', '####.'],
        'T' => ['#####', '..#..', '..#..', '..#..', '..#..', '..#..', '..#..'],
        'U' => ['#...#', '#...#', '#...#', '#...#', '#...#', '#...#', '.###.'],
        'V' => ['#...#', '#...#', '#...#', '#...#', '#...#', '.#.#.', '..#..'],
        'W' => ['#...#', '#...#', '#...#', '#.#.#', '#.#.#', '##.##', '#...#'],
        'X' => ['#...#', '#...#', '.#.#.', '..#..', '.#.#.', '#...#', '#...#'],
        'Y' => ['#...#', '#...#', '.#.#.', '..#..', '..#..', '..#..', '..#..'],
        'Z' => ['#####', '....#', '...#.', '..#..', '.#...', '#....', '#####'],
    ];

    /**
     * @param string $name club short name ("Swiss Life" → "SL")
     * @param int $hue 0–359
     *
     * @return string PNG data
     */
    public static function png(string $name, int $hue): string
    {
        $initials = self::initials($name);
        [$r, $g, $b] = self::rgb($hue);
        $scale = 1 === strlen($initials) ? 12 : 9;
        $textWidth = ((strlen($initials) * 6) - 1) * $scale;
        // Top left corner of the text, centred
        $origin = [(self::SIZE - $textWidth) >> 1, (self::SIZE - (7 * $scale)) >> 1];
        $rows = '';

        for ($y = 0; $y < self::SIZE; ++$y) {
            $rows .= "\0";

            for ($x = 0; $x < self::SIZE; ++$x) {
                $rows .= match (true) {
                    !self::insideRoundedSquare($x, $y) => "\0\0\0\0",
                    self::isLetterPixel($initials, $x - $origin[0], $y - $origin[1], $scale) => "\xff\xff\xff\xff",
                    default => chr($r) . chr($g) . chr($b) . "\xff",
                };
            }
        }

        return (
            "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', self::SIZE, self::SIZE, 8, 6, 0, 0, 0))
            . self::chunk('IDAT', (string) gzcompress($rows, level: 9))
            . self::chunk('IEND', data: '')
        );
    }

    private static function initials(string $name): string
    {
        $plain = strtoupper(strtr($name, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U']));
        $words = preg_split('/[\s-]+/', $plain, limit: -1, flags: PREG_SPLIT_NO_EMPTY);
        $initials = '';

        foreach (array_slice(false === $words ? [] : $words, offset: 0, length: 2) as $word) {
            $initials .= preg_replace('/[^A-Z]/', replacement: '', subject: $word)[0] ?? '';
        }

        return '' === $initials ? 'X' : $initials;
    }

    /**
     * @param int $x pixel relative to the text origin (negative = left of the text)
     * @param int $y pixel relative to the text origin
     */
    private static function isLetterPixel(string $initials, int $x, int $y, int $scale): bool
    {
        if ($x < 0 || $y < 0) {
            return false;
        }

        // Each letter is 5 font columns wide plus 1 column spacing
        $column = intdiv($x, $scale);
        $row = intdiv($y, $scale);
        $letter = $initials[intdiv($column, num2: 6)] ?? null;
        $letterColumn = $column % 6;

        return (
            null !== $letter
            && $row < 7
            && $letterColumn < 5
            && '#' === (self::FONT[$letter][$row][$letterColumn] ?? '.')
        );
    }

    private static function insideRoundedSquare(int $x, int $y): bool
    {
        $max = self::SIZE - 1 - self::RADIUS;
        $dx = max(self::RADIUS - $x, 0, $x - $max);
        $dy = max(self::RADIUS - $y, 0, $y - $max);

        return (($dx * $dx) + ($dy * $dy)) <= (self::RADIUS * self::RADIUS);
    }

    /**
     * @return array{int, int, int} a saturated, medium-dark colour (white text stays readable)
     */
    private static function rgb(int $hue): array
    {
        $channel = static function (int $offset) use ($hue): int {
            $k = fmod($offset + ($hue / 30), num2: 12);

            return (int) round(255 * (0.32 - (0.32 * max(-1, min($k - 3, 9 - $k, 1)))));
        };

        return [$channel(0), $channel(8), $channel(4)];
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
