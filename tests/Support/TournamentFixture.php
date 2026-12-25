<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Competition\CompetitionType;
use App\Entity\AppUser;
use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\TournamentRound;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * A ranking tournament 2027/28 with categories 1 (from 5), 2 (3–4) and 3 (1–2), four rounds (the last
 * is the final) and clubs whose registered players have the given classifications – for the tournament
 * tests. Players are named "<club> <n>".
 */
final class TournamentFixture
{
    public Season $season;
    public Competition $tournament;

    /** @var array<int, Category> by name suffix 1, 2, 3 */
    public array $categories = [];

    /** @var array<int, TournamentRound> by number */
    public array $rounds = [];

    /** @var array<string, Club> */
    public array $clubs = [];

    /** @var array<string, Player> by name */
    public array $players = [];

    /** @var array<string, AppUser> club admins by club */
    public array $admins = [];

    /**
     * @param array<string, list<?int>> $clubs club short name => classifications of its players (null: none)
     */
    public function __construct(array $clubs)
    {
        $this->season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->tournament = CompetitionFactory::createOne([
            'season' => $this->season,
            'type' => CompetitionType::Tournament,
            'name' => 'Ranglistenturnier',
        ]);

        foreach ([1 => [5, null], 2 => [3, 4], 3 => [1, 2]] as $number => [$min, $max]) {
            $category = CategoryFactory::createOne([
                'competition' => $this->tournament,
                'name' => 'Kategorie ' . $number,
                'sort' => $number,
            ]);
            $category->changeClassificationRange($min, $max);
            $this->categories[$number] = save($category);
        }

        foreach (['1. Runde', '2. Runde', '3. Runde', 'Finalrunde'] as $index => $name) {
            $monday = new \DateTimeImmutable('2027-09-20')->modify(sprintf('+%d weeks', $index * 8));
            $this->rounds[$index + 1] = save(
                new TournamentRound($this->tournament, $index + 1, $name, $monday, $monday->modify('+3 days')),
            );
        }

        foreach ($clubs as $clubName => $classifications) {
            $club = ClubFactory::createOne(['shortName' => $clubName, 'slug' => strtolower($clubName)]);
            $this->clubs[$clubName] = $club;
            $this->admins[$clubName] = AppUserFactory::new()->adminOf($club)->create();

            foreach ($classifications as $index => $value) {
                $name = $clubName . ' ' . ($index + 1);
                $player = PlayerFactory::createOne(['person' => PersonFactory::new([
                    'firstName' => (string) ($index + 1),
                    'lastName' => $clubName,
                ])]);
                PlayerRegistrationFactory::createOne(['player' => $player, 'season' => $this->season, 'club' => $club]);

                if (null !== $value) {
                    ClassificationFactory::createOne([
                        'player' => $player,
                        'season' => $this->season,
                        'value' => $value,
                        'validFrom' => $this->season->startsOn,
                    ]);
                }

                $this->players[$name] = $player;
            }
        }
    }

    /**
     * A new user who may enter the results of every group without playing: an admin of all clubs.
     */
    public function reporter(): AppUser
    {
        $user = AppUserFactory::createOne();

        foreach ($this->clubs as $club) {
            $user->makeAdminOf(refresh($club));
        }

        return save($user);
    }
}
