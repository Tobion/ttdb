<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Match\Forfeit;
use App\Domain\Tournament\CategoryAssignment;
use App\Entity\TeamMatch;
use App\Entity\TournamentEntry;
use App\Entity\TournamentRound;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The season overview: key figures and one card per competition with its figures.
 */
final class SeasonOverviewTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    #[Test]
    public function showsTheSeasonsFiguresPerCompetition(): void
    {
        $client = static::createClient();
        $season = SeasonFactory::new()->forYear(2026)->current()->create();
        $alpha = ClubFactory::createOne(['shortName' => 'Alpha', 'slug' => 'alpha']);
        $beta = ClubFactory::createOne(['shortName' => 'Beta', 'slug' => 'beta']);
        foreach ([[$alpha, 4001], [$alpha, 4002], [$beta, 4003]] as [$club, $licence]) {
            PlayerRegistrationFactory::createOne([
                'season' => $season,
                'club' => $club,
                'player' => PlayerFactory::new()->withLicenceNumber($licence),
            ])->markConfirmed($season->startsOn, null);
        }

        PlayerRegistrationFactory::createOne(['season' => $season, 'club' => $beta]); // not confirmed

        // League: one group with two teams, one of two matches decided.
        $league = CompetitionFactory::createOne(['season' => $season]);
        $category = CategoryFactory::createOne(['competition' => $league, 'name' => 'Kategorie A']);
        $group = MatchGroupFactory::createOne(['category' => $category, 'name' => 'Gruppe A1']);
        $home = TeamFactory::createOne([
            'competition' => $league,
            'club' => $alpha,
            'number' => 1,
            'slug' => 'alpha-1',
        ]);
        $away = TeamFactory::createOne(['competition' => $league, 'club' => $beta, 'number' => 1, 'slug' => 'beta-1']);
        $home->assignTo($category, $group);
        $away->assignTo($category, $group);
        $played = new TeamMatch($league, $home, $away, $season->startsOn->modify('+2 months'));
        $played->forfeit(Forfeit::Away);
        $open = new TeamMatch($league, $away, $home, $season->startsOn->modify('+4 months'));
        $played->placeInGroup($group);
        $open->placeInGroup($group);

        // Cup: a final won by Beta 2.
        $cup = CompetitionFactory::new()->cup()->create(['season' => $season]);
        $cupCategory = CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie A']);
        $cupCategory->publishBracket($season->startsOn);
        $alpha2 = TeamFactory::createOne(['competition' => $cup, 'club' => $alpha, 'number' => 2, 'slug' => 'alpha-2']);
        $beta2 = TeamFactory::createOne(['competition' => $cup, 'club' => $beta, 'number' => 2, 'slug' => 'beta-2']);
        $alpha2->assignTo($cupCategory, null);
        $beta2->assignTo($cupCategory, null);
        $final = new TeamMatch($cup, $alpha2, $beta2);
        $final->placeInBracket($cupCategory, 1, 0);
        $final->forfeit(Forfeit::Home);

        // Tournament: two rounds, one player in its category.
        $tournament = CompetitionFactory::new()->tournament()->create(['season' => $season]);
        $tournamentCategory = CategoryFactory::createOne(['competition' => $tournament, 'name' => 'Kategorie 1']);
        $entry = new TournamentEntry($tournament, PlayerFactory::createOne(), $season->startsOn, null);
        $entry->assignCategory($tournamentCategory, CategoryAssignment::Manual);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        foreach ([$played, $open, $final, $entry] as $entity) {
            $entityManager->persist($entity);
        }

        foreach ([1, 2] as $number) {
            $entityManager->persist(
                new TournamentRound(
                    $tournament,
                    $number,
                    $number . '. Runde',
                    $season->startsOn->modify(sprintf('+%d months', $number)),
                    $season->startsOn->modify(sprintf('+%d months +3 days', $number)),
                ),
            );
        }

        $entityManager->flush();

        $client->enableProfiler();
        $client->request('GET', '/season/zh-2026-27');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
        self::assertSelectorTextContains('.stat-cards div:nth-child(1)', '3');
        self::assertSelectorTextContains('.stat-cards div:nth-child(1)', 'aus 2 Vereinen');
        self::assertSelectorTextNotContains('.stat-cards', 'Einzel/Doppel gespielt', 'only forfeits: no games');
        self::assertSelectorTextContains('.season-cards', '2 Mannschaften · 1 von 2 Spielen gespielt');
        self::assertSelectorTextContains('.season-cards', 'Kategorie A – Gruppe A1 (2)');
        self::assertSelectorTextContains('.season-cards', 'Sieger: Beta 2');
        self::assertSelectorTextContains('.season-cards', '1 Spieler · 2 Runden');
        self::assertSelectorTextContains('.season-cards', 'Kategorie 1 (1)');

        // Once all matches of the group are finished, its winner (Beta 1 forfeits both)
        $open->forfeit(Forfeit::Home);
        $entityManager->flush();
        $client->request('GET', '/season/zh-2026-27');
        self::assertSelectorTextContains('.season-cards', 'Kategorie A – Gruppe A1 · Sieger: Alpha 1');
    }
}
