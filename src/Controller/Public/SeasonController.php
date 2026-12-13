<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Season\SeasonSwitch;
use App\Entity\Season;
use App\Form\Schedule\ScheduleFilter;
use App\Form\Schedule\ScheduleFilterType;
use App\Query\SeasonOverviewQuery;
use App\Query\SeasonWinners;
use App\Repository\CompetitionRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Season overview (competitions, groups, archive of past seasons) and the season schedule.
 */
#[Route('/season/{season}')]
final class SeasonController extends AbstractController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly CompetitionRepository $competitions,
        private readonly TeamMatchRepository $matches,
        private readonly FormFactoryInterface $formFactory,
        private readonly SeasonSwitch $switch,
        private readonly SeasonOverviewQuery $overview,
        private readonly SeasonWinners $winners,
    ) {}

    #[Route('', name: 'app_season_show', methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['season' => 'slug'])] Season $season): Response
    {
        $competitions = $this->competitions->findBySeasonWithCategories($season);

        return $this->render('season/show.html.twig', [
            'season' => $season,
            'competitions' => $competitions,
            'seasons' => $this->seasons->findOfRegion($season->region),
            'overview' => $this->overview->forSeason($season),
            'winners' => $this->winners->of($competitions),
        ]);
    }

    /**
     * The season switcher (breadcrumb): the same kind of page in this season, see {@see SeasonSwitch}.
     */
    #[Route(
        '/go/{target}',
        name: 'app_season_go',
        requirements: ['target' => 'season|schedule|league|cup|tournament'],
        methods: ['GET'],
    )]
    public function go(
        #[MapEntity(mapping: ['season' => 'slug'])]
        Season $season,
        string $target,
        #[MapQueryParameter]
        ?string $team = null,
        #[MapQueryParameter]
        ?string $category = null,
    ): Response {
        [$route, $parameters] = $this->switch->target($season, $target, $team, $category);

        return $this->redirectToRoute($route, $parameters);
    }

    #[Route('/schedule', name: 'app_season_schedule', methods: ['GET'])]
    public function schedule(#[MapEntity(mapping: ['season' => 'slug'])] Season $season, Request $request): Response
    {
        $filter = new ScheduleFilter();
        // Unnamed so the query string stays short: ?club=…&from=…
        $form = $this->formFactory->createNamed('', ScheduleFilterType::class, $filter, ['season' => $season]);
        $form->handleRequest($request);
        $valid = !$form->isSubmitted() || $form->isValid();

        return $this->render(
            'season/schedule.html.twig',
            [
                'season' => $season,
                'form' => $form,
                'matches' => $valid ? $this->matches->findForSchedule($season, $filter) : [],
            ],
            new Response(status: $valid ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY),
        );
    }
}
