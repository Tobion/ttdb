<?php

declare(strict_types=1);

namespace App\Domain\Cup;

use App\Domain\Match\Side;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\Translation\t;

/**
 * Names for a cup match outside its bracket (match page, admin list): its round – "Final", "Spiel um Platz 3" – and
 * where a team not decided yet comes from – "Sieger Halbfinal 1", numbered from the top of the bracket.
 */
final class CupMatchNames implements ResetInterface
{
    /** @var ?array<string, int> category id => number of rounds, loaded once per request */
    private ?array $roundCounts = null;

    /** @var array<string, array<int, array<int, list<BracketOrigin>>>> category id => round => slot => origins */
    private array $origins = [];

    public function __construct(
        private readonly TeamMatchRepository $matches,
        private readonly CupBracket $bracket,
    ) {}

    /**
     * Null for a match which is not in the bracket of a category.
     */
    public function round(TeamMatch $match): ?TranslatableMessage
    {
        if (null === $match->category || null === $match->cupRound) {
            return null;
        }

        $this->roundCounts ??= $this->matches->countCupRounds();
        $total = $this->roundCounts[$match->category->id->toRfc4122()] ?? $match->cupRound;

        return $total === $match->cupRound && 1 === $match->bracketSlot
            ? t('cup.third_place')
            : CupBracket::roundName($match->cupRound, $total);
    }

    /**
     * Null if the team is known or doesn't come from an earlier match.
     */
    public function openTeam(TeamMatch $match, Side $side): ?TranslatableMessage
    {
        $team = Side::Home === $side ? $match->homeTeam : $match->awayTeam;

        $round = $match->cupRound;
        $slot = $match->bracketSlot;

        if (null !== $team || null === $match->category || null === $round || null === $slot) {
            return null;
        }

        $key = $match->category->id->toRfc4122();
        $this->origins[$key] ??= $this->originsOf($match);
        $origins = $this->origins[$key][$round][$slot] ?? [];
        // They fill the empty sides in order, as in the bracket.
        $origin = $origins[Side::Away === $side && null === $match->homeTeam ? 1 : 0] ?? null;

        return (
            null === $origin
                ? null
                : t('cup.origin_numbered', ['%origin%' => $origin->label, '%number%' => $origin->number])
        );
    }

    public function reset(): void
    {
        $this->roundCounts = null;
        $this->origins = [];
    }

    /**
     * @return array<int, array<int, list<BracketOrigin>>> round => slot => origins
     */
    private function originsOf(TeamMatch $match): array
    {
        $origins = [];

        foreach (null === $match->category ? [] : $this->bracket->rounds($match->category) as $round) {
            foreach ($round['slots'] as $slot => $entry) {
                $origins[$round['number']][$slot] = $entry['from'];
            }

            if (null !== $round['third_place']) {
                $origins[$round['number']][1] = $round['third_place']['from'];
            }
        }

        return $origins;
    }
}
