<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Rating\Elo;
use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\EloRangeTables;
use App\Repository\SeasonRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * How the Elo rating works (SPEC §2.5), linked from the career page and the ranking: what counts, the formula
 * with examples, starting values and the classification by the current season's Elo ranges.
 */
final class EloHelpController extends AbstractController
{
    private const array DIFFERENCES = [0, 50, 100, 200, 300];

    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly EloRangeTables $rangeTables,
    ) {}

    #[Route('/help/elo', name: 'app_elo_help', methods: ['GET'])]
    public function __invoke(): Response
    {
        $season = $this->seasons->findNewestCurrent();
        $ranges = null === $season ? EloRangeTable::stt() : $this->rangeTables->forSeason($season);
        $classes = [];

        foreach (array_keys($ranges->rows) as $classification) {
            [$min, $max] = $ranges->range($classification);
            $classes[] = [
                'classification' => $classification,
                'stt' => self::sttClass($classification),
                'min' => $min,
                'max' => $max,
                'starting' => $ranges->startingElo($classification),
            ];
        }

        return $this->render('help/elo.html.twig', [
            'season' => $season,
            'classes' => $classes,
            'examples' => array_map(static fn(int $difference): array => [
                'difference' => $difference,
                'chance' => Elo::expected($difference, 0),
                'favouriteWins' => Elo::gain($difference, 0),
                'underdogWins' => Elo::gain(0, $difference),
            ], self::DIFFERENCES),
        ]);
    }

    /**
     * The STT name of a classification: 1–5 = D1–D5, 6–10 = C6–C10, 11–15 = B11–B15, from 16 = A16…
     */
    private static function sttClass(int $classification): string
    {
        $letter = match (true) {
            $classification <= 5 => 'D',
            $classification <= 10 => 'C',
            $classification <= 15 => 'B',
            default => 'A',
        };

        return $letter . $classification;
    }
}
