<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Form\Ranking\RankingFilter;
use App\Form\Ranking\RankingFilterType;
use App\Query\PlayerRankingQuery;
use App\Query\PlayerRankingRow;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Elo ranking across seasons (SPEC §2.5): active players by their latest rating, filterable by club and name,
 * optionally with the inactive ones; sortable by Elo, trend or singles.
 */
final class PlayerRankingController extends AbstractController
{
    public function __construct(
        private readonly PlayerRankingQuery $ranking,
        private readonly FormFactoryInterface $formFactory,
    ) {}

    #[Route('/players', name: 'app_player_ranking', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $filter = new RankingFilter();
        // Unnamed so the query string stays short: ?club=…&name=…
        $form = $this->formFactory->createNamed('', RankingFilterType::class, $filter);
        $form->handleRequest($request);
        $valid = !$form->isSubmitted() || $form->isValid();

        return $this->render(
            'player/ranking.html.twig',
            [
                'form' => $form,
                'filter' => $filter,
                'rows' => $valid ? self::filtered($this->ranking->all(), $filter) : [],
            ],
            new Response(status: $valid ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY),
        );
    }

    /**
     * @param list<PlayerRankingRow> $rows by rating
     *
     * @return list<PlayerRankingRow>
     */
    private static function filtered(array $rows, RankingFilter $filter): array
    {
        $name = mb_strtolower(trim((string) $filter->name));
        $rows = array_values(array_filter(
            $rows,
            static fn(PlayerRankingRow $row): bool => (
                ($filter->inactive || $row->active())
                && (null === $filter->club || $row->clubSlug === $filter->club->slug)
                && ('' === $name || str_contains(mb_strtolower($row->name), $name))
            ),
        ));

        if ('elo' !== $filter->sort) {
            $key = 'trend' === $filter->sort
                ? static fn(PlayerRankingRow $row): int => $row->trend
                : static fn(PlayerRankingRow $row): int => $row->singles;
            usort(
                $rows,
                static fn(PlayerRankingRow $a, PlayerRankingRow $b): int => (
                    [$key($b), $b->rating] <=> [$key($a), $a->rating]
                ),
            );
        }

        return $rows;
    }
}
