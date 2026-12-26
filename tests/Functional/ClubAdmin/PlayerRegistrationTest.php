<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Domain\Player\CurrentClassification;
use App\Entity\Classification;
use App\Entity\Club;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class PlayerRegistrationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private Club $club;
    private Season $previous;
    private Season $season;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-07-15 10:00');
        $this->client = static::createClient();
        $this->previous = SeasonFactory::new()->forYear(2026)->create();
        $this->season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->season->changeRegistrationDeadlines(
            new \DateTimeImmutable('2027-06-30'),
            new \DateTimeImmutable('2028-01-31'),
        );
        $this->club = ClubFactory::createOne(['slug' => 'muster']);
        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());
    }

    #[Test]
    public function carriesOverLastSeasonsPlayersWhoKeepTheirClassification(): void
    {
        $anna = $this->previousPlayer('Anna', 5);
        $ben = $this->previousPlayer('Ben', 8);
        $already = $this->previousPlayer('Cleo', 3);
        PlayerRegistrationFactory::createOne(['player' => $already, 'club' => $this->club, 'season' => $this->season]);

        $crawler = $this->client->request('GET', '/club-admin/muster/players/carry-over');
        self::assertCount(
            2,
            $crawler->filter('.choice-list input[type="checkbox"]'),
            'Already registered players are not offered.',
        );
        $this->client->submitForm('Anmelden', [
            'player_choice[players]' => [$anna->id->toRfc4122(), $ben->id->toRfc4122()],
        ]);

        self::assertResponseRedirects('/club-admin/muster/players?season=zh-2027-28');
        $registration = $this->registration($anna);
        self::assertFalse($registration->confirmed);
        self::assertSame(5, $this->classification($anna)->value);
        self::assertFalse($this->classification($anna)->provisional);
        self::assertSame(1, ClassificationFactory::repository()->count(['player' => $anna]), 'nothing carried over');
        self::assertSame(8, $this->classification($ben)->value);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', '2 Spieler angemeldet.');
        self::assertSelectorTextContains('table', $anna->person->sortName);
    }

    #[Test]
    public function registersNewPlayerWithProvisionalClassification(): void
    {
        $this->client->request('GET', '/club-admin/muster/players/new');
        $this->client->submitForm('Anmelden', [
            'new_player[firstName]' => 'Dora',
            'new_player[lastName]' => 'Neu',
            'new_player[email]' => 'dora@example.com',
            'new_player[classification]' => '4',
        ]);

        self::assertResponseRedirects();
        $registration = PlayerRegistrationFactory::repository()->findOneBy(['club' => $this->club]);
        self::assertInstanceOf(PlayerRegistration::class, $registration);
        self::assertSame('Dora Neu', $registration->player->person->fullName);
        self::assertNull($registration->player->licenceNumber, 'The TK assigns the licence number.');
        $classification = $this->classification($registration->player);
        self::assertSame(4, $classification->value);
        self::assertTrue($classification->provisional);
        self::assertNotNull($registration->registeredBy);
    }

    #[Test]
    public function aNewPlayerCannotHaveTheEmailOfAnotherPerson(): void
    {
        PersonFactory::new()->withEmail('dora@example.com')->create();

        $this->client->request('GET', '/club-admin/muster/players/new');
        $this->client->submitForm('Anmelden', [
            'new_player[firstName]' => 'Dora',
            'new_player[lastName]' => 'Neu',
            'new_player[email]' => 'Dora@Example.com',
            'new_player[classification]' => '4',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form.form', 'melde ihn über «Bestehenden Spieler anmelden» an');
        self::assertNull(PlayerRegistrationFactory::repository()->findOneBy(['club' => $this->club]));
    }

    #[Test]
    public function registersPlayerFromAnotherClub(): void
    {
        $player = PlayerFactory::new()->withLicenceNumber(4279)->create();
        PlayerRegistrationFactory::createOne(['player' => $player, 'season' => $this->previous]);
        ClassificationFactory::createOne(['player' => $player, 'season' => $this->previous, 'value' => 10]);
        $taken = PlayerFactory::createOne();
        PlayerRegistrationFactory::createOne(['player' => $taken, 'season' => $this->season]);

        $crawler = $this->client->request('GET', '/club-admin/muster/players/register');
        self::assertStringNotContainsString($taken->person->sortName, $crawler->filter('select')->text());
        // Autocomplete, also by licence number.
        $select = $crawler->filter('select[name="player_choice[players]"]');
        self::assertStringContainsString(
            'symfony--ux-autocomplete--autocomplete',
            (string) $select->attr('data-controller'),
        );
        self::assertStringContainsString(
            '"searchField":["text","licence"]',
            (string) $select->attr('data-symfony--ux-autocomplete--autocomplete-tom-select-options-value'),
        );
        self::assertSame('4279', $select->filter('option[data-licence]')->attr('data-licence'));
        $this->client->submitForm('Anmelden', ['player_choice[players]' => $player->id->toRfc4122()]);

        self::assertResponseRedirects();
        self::assertTrue($this->registration($player)->club->id->equals($this->club->id));
        self::assertSame(10, $this->classification($player)->value);
    }

    #[Test]
    public function playersPageShowsTheDeadlines(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/club-admin/muster/players');
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains(
            '.deadline-info',
            'Der Meldeschluss (30.06.2027) ist vorbei. Nachmeldungen sind noch bis 31.01.2028 möglich.',
        );
        self::assertSelectorTextContains('.deadline-info', 'Die TK bestätigt jede Anmeldung');

        self::mockTime('2027-06-01 10:00');
        $this->client->request('GET', '/club-admin/muster/players');
        self::assertSelectorTextContains(
            '.deadline-info',
            'Meldeschluss: 30.06.2027. Danach sind bis 31.01.2028 noch Nachmeldungen möglich.',
        );
    }

    #[Test]
    public function registrationClosesAfterLateDeadlineExceptForTk(): void
    {
        self::mockTime('2028-02-01 10:00');

        $this->client->request('GET', '/club-admin/muster/players');
        self::assertSelectorTextContains(
            '.deadline-info',
            'Die Anmeldefrist ist abgelaufen (Nachmeldungen bis 31.01.2028).',
        );
        $this->client->request('GET', '/club-admin/muster/players/new?season=zh-2027-28');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', '/club-admin/muster/players/new?season=zh-2027-28');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function withdrawsOnlyPendingRegistrations(): void
    {
        $pending = PlayerRegistrationFactory::createOne(['club' => $this->club, 'season' => $this->season]);
        $confirmed = PlayerRegistrationFactory::createOne([
            'club' => $this->club,
            'season' => $this->season,
            'player' => PlayerFactory::new()->withLicenceNumber(4000),
        ]);
        $confirmed->markConfirmed(new \DateTimeImmutable(), null);
        save($confirmed);

        $crawler = $this->client->request('GET', '/club-admin/muster/players');
        self::assertCount(1, $crawler->filter('form[action$="/withdraw"]'));
        $this->client->submit($crawler->filter('form[action$="/withdraw"]')->form());

        self::assertResponseRedirects();
        self::assertNull(PlayerRegistrationFactory::repository()->find($pending->id));

        $this->client->request('POST', sprintf('/club-admin/muster/players/%s/withdraw', $confirmed->id));
        self::assertResponseStatusCodeSame(403);
    }

    private function previousPlayer(string $firstName, int $classification): Player
    {
        $player = PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => $firstName, 'lastName' => 'Muster']),
        ]);
        PlayerRegistrationFactory::createOne(['player' => $player, 'club' => $this->club, 'season' => $this->previous]);
        ClassificationFactory::createOne([
            'player' => $player,
            'season' => $this->previous,
            'value' => $classification,
            'validFrom' => $this->previous->startsOn,
        ]);

        return $player;
    }

    private function registration(Player $player): PlayerRegistration
    {
        $registration = PlayerRegistrationFactory::repository()->findOneBy([
            'player' => $player,
            'season' => $this->season,
        ]);
        self::assertInstanceOf(PlayerRegistration::class, $registration);

        return refresh($registration);
    }

    /**
     * The classification in effect in the season (global history, SPEC §2.9).
     */
    private function classification(Player $player): Classification
    {
        $current = self::getContainer()->get(CurrentClassification::class);
        self::assertInstanceOf(CurrentClassification::class, $current);
        $classification = $current->of($player, $this->season);
        self::assertInstanceOf(Classification::class, $classification);

        return $classification;
    }
}
