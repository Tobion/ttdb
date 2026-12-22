<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Classification;
use App\Entity\RatingDay;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class PlayerAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function changesClassificationAndKeepsHistory(): void
    {
        $season = SeasonFactory::new()->current()->create();
        $player = PlayerFactory::new()->withLicenceNumber(4279)->create();
        ClassificationFactory::createOne([
            'player' => $player,
            'season' => $season,
            'value' => 5,
            'provisional' => true,
            'validFrom' => new \DateTimeImmutable('-1 month'),
        ]);

        $this->client->request('GET', sprintf('/admin/player/%s/classification', $player->id));
        self::assertInputValueSame('classification[value]', '5');
        $this->client->submitForm('Speichern', ['classification[value]' => '7']);

        self::assertResponseRedirects();
        $history = ClassificationFactory::repository()->findBy(['player' => $player], ['validFrom' => 'ASC']);
        self::assertCount(2, $history);
        self::assertInstanceOf(Classification::class, $history[1]);
        self::assertSame(7, $history[1]->value);
        self::assertFalse($history[1]->provisional);

        $this->client->request('GET', sprintf('/admin/player/%s', $player->id));
        self::assertSelectorTextContains('body', '5 (provisorisch)');
    }

    #[Test]
    public function changesClassificationWithRatingReset(): void
    {
        $player = PlayerFactory::new()->create();

        $this->client->request('GET', sprintf('/admin/player/%s/classification', $player->id));
        self::assertSelectorTextContains('body', 'Elo-Wert zurücksetzen');
        // Global (SPEC §2.9): no season to choose, only from when it is valid.
        self::assertSelectorNotExists('[name="classification[season]"]');
        $this->client->submitForm('Speichern', [
            'classification[value]' => '8',
            'classification[resetsRating]' => '1',
        ]);

        self::assertResponseRedirects();
        $classification = ClassificationFactory::repository()->findOneBy(['player' => $player]);
        self::assertInstanceOf(Classification::class, $classification);
        self::assertTrue($classification->resetsRating);
    }

    #[Test]
    public function rejectsClassificationOutOfRange(): void
    {
        SeasonFactory::new()->current()->create();
        $player = PlayerFactory::createOne();

        $this->client->request('GET', sprintf('/admin/player/%s/classification', $player->id));
        $this->client->submitForm('Speichern', ['classification[value]' => '25']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, ClassificationFactory::repository()->count(['player' => $player]));
    }

    #[Test]
    public function showsLatestRatingWithItsClassification(): void
    {
        $previous = SeasonFactory::new()->forYear(2025)->create();
        $current = SeasonFactory::new()->forYear(2026)->current()->create();
        $player = PlayerFactory::createOne();
        save(new RatingDay($player, $previous, new \DateTimeImmutable('2026-03-10'), 3, 1, 1200, 1210, false));
        save(new RatingDay($player, $current, new \DateTimeImmutable('2026-10-06'), 3, 3, 1270, 1290, false));
        save(new RatingDay($player, $previous, new \DateTimeImmutable('2025-11-04'), 3, 2, 1190, 1200, false));

        $this->client->request('GET', sprintf('/admin/player/%s', $player->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Letzter Elo-Wert');
        // STT 2026/27 ranges: classification 13 from 1280, 14 from 1320.
        self::assertSelectorTextContains('body', sprintf(
            '1290 (Stand 06.10.2026, Saison %s) → Klassierung 13 (Elo 1280–1319)',
            $current->name,
        ));
    }

    #[Test]
    public function filtersPlayersOfTheCurrentSeason(): void
    {
        $previous = SeasonFactory::new()->forYear(2025)->create();
        $current = SeasonFactory::new()->forYear(2026)->current()->create();
        PlayerRegistrationFactory::createOne([
            'player' => PlayerFactory::new()->withLicenceNumber(5101),
            'season' => $current,
        ]);
        PlayerRegistrationFactory::createOne([
            'player' => PlayerFactory::new()->withLicenceNumber(5102),
            'season' => $previous,
        ]);
        PlayerFactory::new()->withLicenceNumber(5103)->create();

        $this->client->request('GET', '/admin/player?filters[inCurrentSeason]=1');
        self::assertResponseIsSuccessful();
        self::assertSame(['5101'], $this->licenceNumbers());

        $this->client->request('GET', '/admin/player?filters[inCurrentSeason]=0');
        self::assertResponseIsSuccessful();
        self::assertSame(['5102', '5103'], $this->licenceNumbers());
    }

    /**
     * @return list<string> the licence numbers of the list, in order
     */
    private function licenceNumbers(): array
    {
        return array_values(array_map(trim(...), $this->client
            ->getCrawler()
            ->filter('td[data-column="licenceNumber"]')
            ->each(static fn($cell): string => $cell->text())));
    }
}
