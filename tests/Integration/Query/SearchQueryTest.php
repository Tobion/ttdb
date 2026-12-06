<?php

declare(strict_types=1);

namespace App\Tests\Integration\Query;

use App\Entity\Club;
use App\Entity\Player;
use App\Entity\Season;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Query\PlayerSearchHit;
use App\Query\SearchQuery;
use App\Query\SearchResults;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class SearchQueryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Season $current;
    private Season $previous;
    private Club $club;

    #[\Override]
    protected function setUp(): void
    {
        $this->previous = SeasonFactory::new()->forYear(2026)->create();
        $this->current = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->club = ClubFactory::createOne([
            'name' => 'TTC Zürich-Nord Versicherungen',
            'shortName' => 'Zürich-Nord',
            'slug' => 'zuerich-nord',
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function matchingQueries(): iterable
    {
        yield 'last name prefix' => ['mül'];
        yield 'without accent' => ['muller'];
        yield 'upper case' => ['MÜLLER'];
        yield 'first and last name' => ['erika mü'];
        yield 'reversed order' => ['muller er'];
        yield 'second part of a double name' => ['meier'];
        yield 'double name with hyphen' => ['müller-mei'];
        yield 'surrounding spaces' => ['  erika  '];
    }

    #[Test]
    #[DataProvider('matchingQueries')]
    public function findsPlayersByWordPrefixes(string $query): void
    {
        $this->player('Erika', 'Müller-Meier', $this->current);

        self::assertSame(['Erika Müller-Meier'], $this->playerNames($query));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonMatchingQueries(): iterable
    {
        yield 'inside a word' => ['ller'];
        yield 'one word does not match' => ['erika hans'];
        yield 'too short' => ['e'];
        yield 'like wildcard' => ['%'];
        yield 'like wildcard after a letter' => ['e%a'];
        yield 'underscore wildcard' => ['er_ka'];
    }

    #[Test]
    #[DataProvider('nonMatchingQueries')]
    public function ignoresOtherMatches(string $query): void
    {
        $this->player('Erika', 'Müller-Meier', $this->current);

        self::assertSame([], $this->playerNames($query));
    }

    #[Test]
    public function findsPastPlayersAfterCurrentOnesWithTheirLatestRegistration(): void
    {
        $this->player('Anna', 'Muster', $this->previous);
        $both = $this->player('Zora', 'Muster', $this->previous);
        PlayerRegistrationFactory::createOne([
            'player' => $both,
            'season' => $this->current,
            'club' => ClubFactory::createOne(['shortName' => 'Neuer Club', 'slug' => 'neuer-club']),
        ]);

        $players = $this->search('muster')->players;

        self::assertSame(
            ['Zora Muster', 'Anna Muster'],
            array_map(static fn(PlayerSearchHit $hit): string => $hit->name, $players),
        );
        self::assertSame(['Neuer Club', '2027/28', true], [
            $players[0]->club,
            $players[0]->season,
            $players[0]->current,
        ]);
        self::assertSame(['Zürich-Nord', '2026/27', false], [
            $players[1]->club,
            $players[1]->season,
            $players[1]->current,
        ]);
    }

    #[Test]
    public function findsNoPersonsWithoutPlayerOrRegistration(): void
    {
        PersonFactory::createOne(['firstName' => 'Theo', 'lastName' => 'Muster']);
        PlayerFactory::createOne(['person' => PersonFactory::new(['firstName' => 'Rita', 'lastName' => 'Muster'])]);

        self::assertSame([], $this->playerNames('muster'));
    }

    #[Test]
    public function findsClubsByNameAndShortName(): void
    {
        ClubFactory::createOne(['name' => 'TTC Basel', 'shortName' => 'Basel', 'slug' => 'basel']);

        foreach (['zurich', 'nord', 'versich', 'ttc zur'] as $query) {
            $clubs = $this->search($query)->clubs;
            self::assertCount(1, $clubs, $query);
            self::assertSame('zuerich-nord', $clubs[0]->slug);
        }

        self::assertCount(2, $this->search('ttc')->clubs);
    }

    #[Test]
    public function limitsTheResultsAndTellsWhenThereAreMore(): void
    {
        foreach (['Anna', 'Berta', 'Carla'] as $firstName) {
            $this->player($firstName, 'Muster', $this->current);
        }

        $search = self::getContainer()->get(SearchQuery::class);
        \assert($search instanceof SearchQuery, description: 'search query service');
        $results = $search->search('muster', 5, 2);

        self::assertCount(2, $results->players);
        self::assertTrue($results->morePlayers);
        self::assertFalse($results->moreClubs);
        self::assertSame(['muster'], $results->words);
    }

    private function player(string $firstName, string $lastName, Season $season): Player
    {
        $player = PlayerFactory::createOne(['person' => PersonFactory::new([
            'firstName' => $firstName,
            'lastName' => $lastName,
        ])]);
        PlayerRegistrationFactory::createOne(['player' => $player, 'season' => $season, 'club' => $this->club]);

        return $player;
    }

    /**
     * @return list<string>
     */
    private function playerNames(string $query): array
    {
        return array_map(static fn(PlayerSearchHit $hit): string => $hit->name, $this->search($query)->players);
    }

    private function search(string $query): SearchResults
    {
        $search = self::getContainer()->get(SearchQuery::class);
        \assert($search instanceof SearchQuery, description: 'search query service');

        return $search->search($query, 50, 50);
    }
}
