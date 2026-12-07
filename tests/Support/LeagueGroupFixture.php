<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Venue\Weekday;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\Venue;
use App\Factory\CategoryFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Factory\VenueFactory;

use function Zenstruck\Foundry\Persistence\save;

/**
 * A league group "Gruppe A1" without schedule (draft) whose teams have the given classification sums
 * (3 regular players each) – for the schedule generator tests. Teams of the same club share its venue.
 */
final class LeagueGroupFixture
{
    public Season $season;
    public Competition $league;
    public MatchGroup $group;

    /** @var array<string, Team> by team slug */
    public array $teams = [];

    /** @var array<string, Club> */
    private array $clubs = [];

    /** @var array<string, Venue> by club short name */
    private array $venues = [];

    /**
     * @param array<string, array{string, int, Weekday}> $teams slug => [club short name, classification sum, venue weekday]
     */
    public function __construct(array $teams)
    {
        $this->season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->league = CompetitionFactory::createOne(['season' => $this->season]);
        $this->league->changeHalves(
            new \DateTimeImmutable('2027-08-16'),
            new \DateTimeImmutable('2027-12-18'),
            new \DateTimeImmutable('2028-01-10'),
            new \DateTimeImmutable('2028-05-20'),
        );
        save($this->league);
        $category = CategoryFactory::createOne(['competition' => $this->league, 'name' => 'Kategorie A']);
        $this->group = MatchGroupFactory::new()->draft()->create(['category' => $category, 'name' => 'Gruppe A1']);

        foreach ($teams as $slug => [$clubName, $sum, $weekday]) {
            $this->teams[$slug] = $this->team($slug, $clubName, $sum, $weekday);
        }
    }

    private function team(string $slug, string $clubName, int $sum, Weekday $weekday): Team
    {
        $this->clubs[$clubName] ??= ClubFactory::createOne(['shortName' => $clubName, 'slug' => strtolower($clubName)]);
        $club = $this->clubs[$clubName];
        $this->venues[$clubName] ??= VenueFactory::createOne([
            'club' => $club,
            'weekday' => $weekday,
            'defaultStartTime' => new \DateTimeImmutable('20:00'),
        ]);
        $venue = $this->venues[$clubName];
        $players = [];

        foreach ([intdiv($sum, 3), intdiv($sum, 3), $sum - (2 * intdiv($sum, 3))] as $index => $value) {
            $player = PlayerFactory::createOne(['person' => PersonFactory::new([
                'firstName' => $slug,
                'lastName' => 'Spieler' . ($index + 1),
            ])]);
            ClassificationFactory::createOne([
                'player' => $player,
                'season' => $this->season,
                'value' => $value,
                'validFrom' => $this->season->startsOn,
            ]);
            $players[] = $player;
        }

        $team = TeamFactory::createOne([
            'competition' => $this->league,
            'club' => $club,
            'number' => (int) substr($slug, -1),
            'slug' => $slug,
        ]);
        $team->replacePlayers($players);
        $team->changeContact(null, $venue);
        $team->assignTo($this->group->category, $this->group);
        save($team);

        return $team;
    }
}
