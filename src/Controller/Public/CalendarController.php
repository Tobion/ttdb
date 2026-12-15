<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Calendar\MatchCalendar;
use App\Entity\Club;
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
use Symfony\Component\Routing\Requirement\Requirement;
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

    #[Route(
        '/calendar/team/{id}.ics',
        name: 'app_calendar_team',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function team(string $id): Response
    {
        $team = $this->teams->findLeagueTeam($id) ?? throw $this->createNotFoundException('No such league team.');

        return $this->ics($this->translator->trans('calendar.name', [
            '%name%' => $team->name . ' ' . $team->competition->season->name,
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
