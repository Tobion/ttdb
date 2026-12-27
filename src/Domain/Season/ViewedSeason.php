<?php

declare(strict_types=1);

namespace App\Domain\Season;

use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The season the requested page belongs to, taken from the entity the controller shows (season, competition,
 * group, team, match, …): the navigation follows it, and a page of another than the current season says so.
 * Null on pages without a season (home, clubs, search, …). Region and club pages have at least a region.
 */
final class ViewedSeason implements ResetInterface
{
    /** The controller argument the season is taken from – resolved only when asked (see {@see get()}). */
    private ?object $source = null;

    /** The region or club the controller shows. */
    private Region|Club|null $regional = null;

    #[AsEventListener(KernelEvents::CONTROLLER_ARGUMENTS)]
    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $arguments = $event->getArguments();

        foreach (array_keys($arguments) as $index) {
            if ($arguments[$index] instanceof Region || $arguments[$index] instanceof Club) {
                $this->regional ??= $arguments[$index];
            }

            $argument = self::withSeason($arguments[$index]);

            if (null !== $argument) {
                $this->source = $argument;

                return;
            }
        }
    }

    /**
     * Resolved when the layout renders, after the controller loaded its data: following the associations
     * earlier would load each of them on its own instead of with the page's queries.
     */
    public function get(): ?Season
    {
        if ($this->source instanceof Season) {
            return $this->source;
        }

        return $this->competition()?->season;
    }

    /**
     * The competition of the page (not loaded if it isn't yet: its id is enough to query its season's
     * competitions, which loads it too), null on a season page or a page without a season.
     */
    public function competition(): ?Competition
    {
        return match (true) {
            $this->source instanceof Competition => $this->source,
            $this->source instanceof Category,
            $this->source instanceof Team,
            $this->source instanceof TeamMatch,
            $this->source instanceof TournamentRound,
                => $this->source->competition,
            $this->source instanceof MatchGroup => $this->source->category->competition,
            $this->source instanceof TournamentGroup => $this->source->round->competition,
            default => null,
        };
    }

    /**
     * The region of a region or club page (they belong to no season), null on other pages.
     */
    public function region(): ?Region
    {
        return $this->regional instanceof Club ? $this->regional->region : $this->regional;
    }

    public function reset(): void
    {
        $this->source = null;
        $this->regional = null;
    }

    private static function withSeason(mixed $argument): ?object
    {
        return match (true) {
            $argument instanceof Season,
            $argument instanceof Competition,
            $argument instanceof Category,
            $argument instanceof Team,
            $argument instanceof TeamMatch,
            $argument instanceof TournamentRound,
            $argument instanceof MatchGroup,
            $argument instanceof TournamentGroup,
                => $argument,
            default => null,
        };
    }
}
