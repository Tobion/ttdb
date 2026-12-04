<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Parses the text entered for a set (SPEC §2.2.1):
 * - "11:5", also with "-", " ", "." or "," as separator (mobile number keyboards have no ":"), and
 * - the shorthand with only the loser's points and a sign: "5" → 11:5 (home won), "-5" → 5:11 (away won),
 *   from 10 on deuce applies ("10" → 12:10, "-13" → 13:15).
 */
final class SetScoreParser
{
    /**
     * @throws InvalidScore
     */
    public static function parse(string $input): SetScore
    {
        $input = trim($input);
        $matches = [];

        if (1 === preg_match('/^(\d{1,2})\s*[:\-., ]\s*(\d{1,2})$/', $input, $matches)) {
            return new SetScore((int) $matches[1], (int) $matches[2]);
        }

        if (1 === preg_match('/^([+-]?)\s*(\d{1,2})$/', $input, $matches)) {
            return SetScore::wonBy('-' === $matches[1] ? Side::Away : Side::Home, (int) $matches[2]);
        }

        throw new InvalidScore('score.set.unparsable', ['%input%' => $input]);
    }
}
