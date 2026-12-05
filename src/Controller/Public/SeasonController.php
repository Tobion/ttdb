<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Season;
use App\Form\Schedule\ScheduleFilter;
use App\Form\Schedule\ScheduleFilterType;
use App\Repository\CompetitionRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
    ) {}

    #[Route('', name: 'app_season_show', methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['season' => 'slug'])] Season $season): Response
    {
        return $this->render('season/show.html.twig', [
            'season' => $season,
            'competitions' => $this->competitions->findBySeason($season),
            'seasons' => $this->seasons->findBy([], ['startsOn' => 'DESC']),
        ]);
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
