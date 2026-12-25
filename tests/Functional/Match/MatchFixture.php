<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\Side;
use App\Entity\AppUser;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Factory\VenueFactory;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * A league (or cup) match between "Heim 1" and "Gast 1" whose clubs each have three registered regular
 * players (classification 5) – for the match page tests.
 */
final class MatchFixture
{
    public TeamMatch $match;

    /** @var list<Player> */
    public array $home = [];

    /** @var list<Player> */
    public array $away = [];

    public function __construct(bool $cup = false, ?Season $season = null)
    {
        $season ??= SeasonFactory::new()->forYear(2027)->current()->create();
        $prefix = $cup ? 'Cup' : '';
        $competition = $cup
            ? CompetitionFactory::new()->cup()->create(['season' => $season])
            : CompetitionFactory::createOne(['season' => $season]);
        $category = CategoryFactory::createOne(['competition' => $competition, 'name' => 'Kategorie A']);
        $group = $cup ? null : MatchGroupFactory::createOne(['category' => $category, 'name' => 'Gruppe A1']);
        $homeTeam = $this->team($competition, $prefix . 'Heim', $this->home, $season);
        $awayTeam = $this->team($competition, $prefix . 'Gast', $this->away, $season);

        foreach ([$homeTeam, $awayTeam] as $team) {
            $team->assignTo($category, $group);
            save($team);
        }

        $this->match = new TeamMatch(
            $competition,
            $homeTeam,
            $awayTeam,
            new \DateTimeImmutable('2027-09-07 20:00'),
            $homeTeam->venue,
        );

        if (null !== $group) {
            $this->match->placeInGroup($group);
        }

        save($this->match);
    }

    /**
     * A new user who may enter the report without being one of the players: an admin of the home club.
     *
     * @param array<string, mixed> $attributes
     */
    public function reporter(array $attributes = []): AppUser
    {
        $team = $this->match->homeTeam;
        \assert($team instanceof Team, description: 'the fixture has two teams');

        $club = $team->club;

        return AppUserFactory::new()->adminOf(refresh($club))->create($attributes);
    }

    /**
     * @param list<Player> $players
     */
    private function team(Competition $competition, string $name, array &$players, Season $season): Team
    {
        $club = ClubFactory::createOne(['shortName' => $name, 'slug' => strtolower($name)]);
        $count = count($competition->format->positions(Side::Home));

        for ($i = 1; $i <= $count; ++$i) {
            $player = PlayerRegistrationFactory::createOne([
                'club' => $club,
                'season' => $season,
                'player' => PlayerFactory::new(['person' => PersonFactory::new([
                    'firstName' => $name . $i,
                    'lastName' => 'Spieler',
                ])]),
            ])->player;
            ClassificationFactory::createOne([
                'player' => $player,
                'season' => $season,
                'value' => 5,
                'validFrom' => new \DateTimeImmutable('2027-08-01'),
            ]);
            $players[] = $player;
        }

        $team = TeamFactory::createOne([
            'competition' => $competition,
            'club' => $club,
            'number' => 1,
        ]);
        $team->replacePlayers($players);
        $team->changeContact(null, VenueFactory::createOne(['club' => $club, 'name' => 'Halle ' . $name]));

        return $team;
    }
}
