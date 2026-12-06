<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Season;
use App\Entity\Team;
use App\Factory\CategoryFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;

use function Zenstruck\Foundry\Persistence\save;

/**
 * A cup category "Kategorie A" with teams "Team1 1", "Team2 1", … whose two players have the given
 * classification sums – for the cup draw tests.
 */
final class CupFixture
{
    public Season $season;
    public Competition $cup;
    public Category $category;

    /** @var list<Team> in creation order */
    public array $teams = [];

    /**
     * @param list<int> $points classification sum per team (split over its two players)
     */
    public function __construct(array $points)
    {
        $this->season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->cup = CompetitionFactory::new()->cup()->create(['season' => $this->season]);
        $this->category = CategoryFactory::createOne(['competition' => $this->cup, 'name' => 'Kategorie A']);

        foreach ($points as $index => $sum) {
            $this->teams[] = $this->team($index + 1, $sum);
        }
    }

    public function team(int $number, int $sum): Team
    {
        $name = 'Team' . $number;
        $club = ClubFactory::createOne(['shortName' => $name, 'slug' => strtolower($name)]);
        $players = [];

        foreach ([intdiv($sum, 2), $sum - intdiv($sum, 2)] as $index => $value) {
            $player = PlayerFactory::createOne(['person' => PersonFactory::new([
                'firstName' => $name . 'Spieler',
                'lastName' => (string) ($index + 1),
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
            'competition' => $this->cup,
            'club' => $club,
            'number' => 1,
            'slug' => strtolower($name) . '-1',
        ]);
        $team->replacePlayers($players);
        $team->assignTo($this->category, null);
        save($team);

        return $team;
    }
}
