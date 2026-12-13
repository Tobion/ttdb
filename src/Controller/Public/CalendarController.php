<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Calendar\MatchCalendar;
use App\Entity\Club;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Form\Schedule\ScheduleFilter;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * iCalendar feeds to subscribe to (M11): the matches of a league team, or of all teams of a club in
 * the current season (league and cup).
 */
final class CalendarController extends AbstractController
{
    public function __construct(
        private readonly MatchCalendar $calendar,
        private readonly TeamRepository $teams,
        private readonly TeamMatchRepository $matches,
        private readonly SeasonRepository $seasons,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('/calendar/team/{season}/{slug}.ics', name: 'app_calendar_team', methods: ['GET'])]
    public function team(#[MapEntity(mapping: ['season' => 'slug'])] Season $season, string $slug): Response
    {
        $team = $this->teams->findLeagueTeam($season, $slug) ?? throw $this->createNotFoundException(sprintf(
            'No league team "%s" in season %s.',
            $slug,
            $season->name,
        ));

        return $this->ics($this->translator->trans('calendar.name', [
            '%name%' => $team->name . ' ' . $season->name,
        ]), $this->matches->findByTeam($team));
    }

    #[Route('/calendar/club/{slug}.ics', name: 'app_calendar_club', methods: ['GET'])]
    public function club(#[MapEntity(mapping: ['slug' => 'slug'])] Club $club): Response
    {
        $season = $this->seasons->findCurrentOf($club->region);
        $filter = new ScheduleFilter();
        $filter->club = $club;

        return $this->ics(
            $this->translator->trans('calendar.name', ['%name%' => $club->shortName]),
            null === $season ? [] : $this->matches->findForSchedule($season, $filter),
        );
    }

    /**
     * @param list<TeamMatch> $matches
     */
    private function ics(string $name, array $matches): Response
    {
        $response = new Response($this->calendar->feed($name, $matches, $this->clock->now()), headers: [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="kalender.ics"',
        ]);
        // Calendar apps poll the feed; an hour of caching keeps them off the database.
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
