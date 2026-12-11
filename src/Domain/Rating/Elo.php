<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * The STT Elo formula (SPEC §2.5): expected score E_A = 1 / (1 + 10^((R_B − R_A) / 200)), change
 * K × (S_A − E_A) with a fixed K = 15. The loser loses what the winner gains.
 */
final class Elo
{
    public const int K = 15;
    private const int SCALE = 200;

    public static function expected(float $rating, float $opponent): float
    {
        return 1 / (1 + 10 ** (($opponent - $rating) / self::SCALE));
    }

    /**
     * What the winner gains (and the loser loses): K × (1 − E_winner).
     */
    public static function gain(float $winner, float $loser): float
    {
        return self::K * (1 - self::expected($winner, $loser));
    }
}
