<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Classification;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\PlayerFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PlayerAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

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
}
