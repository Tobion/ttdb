<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Query\SearchQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Search for clubs and players (SPEC §4.2): the results page and the suggestion list of the search field
 * in the navigation.
 */
#[Route('/search')]
final class SearchController extends AbstractController
{
    private const int PAGE_LIMIT = 50;
    private const int SUGGESTED_CLUBS = 5;
    private const int SUGGESTED_PLAYERS = 8;

    public function __construct(
        private readonly SearchQuery $search,
    ) {}

    #[Route('', name: 'app_search', methods: ['GET'])]
    public function results(#[MapQueryString] SearchRequest $request = new SearchRequest()): Response
    {
        $response = $this->render('search/results.html.twig', [
            'query' => $request->q,
            'results' => $this->search->search($request->q, self::PAGE_LIMIT, self::PAGE_LIMIT),
            'min_length' => SearchQuery::MIN_LENGTH,
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /**
     * HTML fragment for the dropdown of the search field.
     */
    #[Route('/suggest', name: 'app_search_suggest', methods: ['GET'])]
    public function suggest(#[MapQueryString] SearchRequest $request = new SearchRequest()): Response
    {
        $response = $this->render('search/_suggestions.html.twig', [
            'query' => $request->q,
            'results' => $this->search->search($request->q, self::SUGGESTED_CLUBS, self::SUGGESTED_PLAYERS),
        ]);
        $response->setPublic();
        $response->setMaxAge(60);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
