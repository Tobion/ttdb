<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Cup\CupDraw;
use App\Domain\Match\MatchStatus;
use App\Entity\Person;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Repository\TeamMatchRepository;
use App\Tests\Support\CupFixture;
use App\Tests\Support\ResultMail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * The teams are told who plays whom (SPEC §2.4): once per pairing, not for semi-finals and final.
 */
#[ResetDatabase]
final class CupPairingMailTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private CupFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-10-01 12:00');
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function publishingTheBracketTellsTheTeamsOfTheKnownPairings(): void
    {
        $this->draw([20, 18, 16, 14, 12, 10, 8, 6, 4]);
        $this->fixture->category->changeRoundDeadline(1, new \DateTimeImmutable('2027-10-29'));
        save($this->fixture->category);
        $this->publish();

        // 9 teams, 4 rounds: one first-round match, three quarter-finals between teams with a bye.
        self::assertEmailCount(4);
        $first = $this->match(1, null);
        $email = $this->assertAnnounced($first, 0);
        $url = sprintf('/match/%s/dates', $first->id);

        foreach ([
            'Team9 1 – Team8 1',
            'Mannschaftscup, Kategorie A, Achtelfinal',
            'Zu spielen bis Freitag, 29.10.2027',
            'Team9 1 spielt zu Hause und schlägt Team8 1 möglichst bald mehrere Termine vor.',
            $url,
        ] as $expected) {
            self::assertEmailTextBodyContains($email, $expected);
            self::assertEmailHtmlBodyContains($email, $expected);
        }

        self::assertEmailTextBodyNotContains($this->mail(1), 'Zu spielen bis');
        self::assertNotNull(refresh($first)->pairingAnnouncedAt);
    }

    #[Test]
    public function aWinnerMovingOnIsToldTheNextOpponentOnce(): void
    {
        $this->draw([20, 18, 16, 14, 12, 10, 8, 6, 4]);
        $this->publish();
        $first = $this->match(1, null);

        $this->changeStatus($first, 'forfeit_home');
        self::assertEmailCount(5, message: 'the 4 of the publication and a new one');
        $next = $this->nextOf($first);
        self::assertSame(['Team8 1', 'Team1 1'], [$next->homeTeam?->name, $next->awayTeam?->name]);
        $this->assertAnnounced($next, 4);

        // Saved again without another winner: nothing new
        $this->changeStatus($first, 'forfeit_home');
        self::assertEmailCount(5);

        // Another winner: another pairing
        $this->changeStatus($first, 'forfeit_away');
        self::assertEmailCount(6);
        self::assertSame('Team9 1', $this->nextOf($first)->homeTeam?->name);
        $this->assertAnnounced($this->nextOf($first), 5);
    }

    #[Test]
    public function whoeverEntersTheDecidingResultGetsTheEmailToo(): void
    {
        $this->draw([20, 18, 16, 14, 12, 10, 8, 6, 4]);
        $this->publish();
        $first = $this->match(1, null);
        $winner = $first->homeTeam;
        self::assertInstanceOf(Team::class, $winner);
        $this->client->loginUser(AppUserFactory::createOne(['person' => $winner->players()[0]->person]));
        $this->client->request('GET', sprintf('/match/%s/edit', $first->id));
        $this->client->submitForm('Spielbericht speichern', [
            'match_report[noShow]' => 'away',
            'match_report[playedAt]' => '2027-09-30T19:30',
        ]);
        self::assertResponseRedirects();

        self::assertEmailCount(6, message: 'the 4 of the publication, the result, then the pairing');
        $this->assertAnnounced($this->nextOf($first), 5);
    }

    #[Test]
    public function semiFinalsAndFinalAreLeftToTheTk(): void
    {
        // 4 teams: only semi-finals and final
        $this->draw([20, 18, 16, 14]);
        $this->publish();
        self::assertEmailCount(0);

        foreach ([0, 1] as $slot) {
            $this->changeStatus($this->match(1, $slot), 'forfeit_home');
            self::assertEmailCount(0);
        }

        $final = $this->match(2, 0);
        self::assertNotNull($final->homeTeam);
        self::assertNotNull($final->awayTeam);
        self::assertNull($final->pairingAnnouncedAt);
    }

    #[Test]
    public function aDateSetByTheTkIsAnnouncedWithThePairing(): void
    {
        $this->draw([20, 18, 16, 14, 12, 10, 8, 6, 4]);
        $first = $this->match(1, null);
        $first->reschedule(new \DateTimeImmutable('2027-10-20 19:30'), null);
        save($first);
        $this->publish();

        $email = $this->assertAnnounced($first, 0);
        self::assertEmailTextBodyContains($email, 'Mittwoch, 20.10.2027, 19:30 Uhr');
        self::assertEmailTextBodyContains($email, 'Die TK hat den Termin bereits festgelegt.');
        self::assertEmailHtmlBodyContains($email, 'Die TK hat den Termin bereits festgelegt.');
        self::assertEmailTextBodyNotContains($email, 'schlägt');
    }

    #[Test]
    public function nothingIsSentOnceTheSeasonIsOver(): void
    {
        $this->draw([20, 18, 16, 14, 12, 10, 8, 6, 4]);
        self::mockTime($this->fixture->season->endsOn->modify('+1 day 12:00'));
        $this->publish();

        self::assertEmailCount(0);
    }

    /**
     * @param list<int> $points
     */
    private function draw(array $points): void
    {
        $this->fixture = new CupFixture($points);
        $draw = self::getContainer()->get(CupDraw::class);
        self::assertInstanceOf(CupDraw::class, $draw);
        $draw->seedByPoints($this->fixture->category);
        $draw->build($this->fixture->category);
    }

    private function publish(): void
    {
        $this->client->request('GET', sprintf('/admin/category/%s/cup-draw', $this->fixture->category->id));
        $this->client->submitForm('Veröffentlichen');
        self::assertResponseRedirects();
    }

    private function changeStatus(TeamMatch $match, string $status): void
    {
        $this->client->request('GET', sprintf('/match/%s/manage', $match->id));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[status]' => $status]);
        self::assertResponseRedirects();
    }

    private function assertAnnounced(TeamMatch $match, int $index): Email
    {
        $persons = [];

        foreach ([$match->homeTeam, $match->awayTeam] as $team) {
            self::assertInstanceOf(Team::class, $team);
            $persons = [...$persons, ...array_map(static fn($player): Person => $player->person, $team->players())];
        }

        self::assertSame(MatchStatus::Scheduled, $match->status);

        return ResultMail::assertSentTo(
            $persons,
            sprintf('Nächstes Cupspiel: %s – %s', $match->homeTeam?->name, $match->awayTeam?->name),
            self::getMailerEvent($index),
        );
    }

    private function mail(int $index): Email
    {
        $email = self::getMailerMessage($index);
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function nextOf(TeamMatch $match): TeamMatch
    {
        return $this->match(2, intdiv((int) $match->bracketSlot, 2));
    }

    private function match(int $round, ?int $slot): TeamMatch
    {
        $matches = self::getContainer()->get(TeamMatchRepository::class);
        self::assertInstanceOf(TeamMatchRepository::class, $matches);
        $match = $matches->findOneBy([
            'category' => $this->fixture->category->id,
            'cupRound' => $round,
            ...(null === $slot ? [] : ['bracketSlot' => $slot]),
        ]);
        self::assertInstanceOf(TeamMatch::class, $match);

        return refresh($match);
    }
}
