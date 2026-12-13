<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Cup\CupDraw;
use App\Entity\TeamMatch;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\CupFixture;
use App\Tests\Support\LeagueTeamTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

final class CalendarTest extends WebTestCase
{
    use LeagueTeamTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[Test]
    public function teamFeedHasTheTeamsMatches(): void
    {
        $fixture = new MatchFixture();
        $fixture->match->cancel();
        save($fixture->match);

        $this->client->request('GET', sprintf('/calendar/team/%s.ics', self::leagueTeamId('Heim', 1)));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/calendar; charset=utf-8');
        self::assertStringContainsString(
            'public',
            (string) $this->client->getResponse()->headers->get('Cache-Control'),
        );
        $ics = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('X-WR-CALNAME:Heim 1 2027/28 – Firmensport Tischtennis', $ics);
        self::assertStringContainsString('UID:' . $fixture->match->id->toRfc4122(), $ics);
        self::assertStringContainsString("DTSTART:20270907T180000Z\r\n", $ics);
        self::assertStringContainsString("DTEND:20270907T203000Z\r\n", $ics);
        self::assertStringContainsString('SUMMARY:Heim 1 – Gast 1', $ics);
        self::assertStringContainsString('LOCATION:Halle Heim', $ics);
        self::assertStringContainsString('DESCRIPTION:Mannschaftsmeisterschaft\, Kategorie A – Gruppe A1', $ics);
        self::assertStringContainsString('URL:http://localhost/match/' . $fixture->match->id->toRfc4122(), $ics);
        self::assertStringContainsString('STATUS:CANCELLED', $ics);

        $this->client->request('GET', '/team/' . self::leagueTeamId('Heim', 1));
        $feed = sprintf('localhost/calendar/team/%s.ics', self::leagueTeamId('Heim', 1));
        self::assertSelectorExists(sprintf('.calendar-links a[href="webcal://%s"]', $feed));
        self::assertSelectorExists(sprintf('.calendar-links a[href="http://%s"]', $feed));

        $this->client->request('GET', '/calendar/team/01a00000-0000-7000-8000-000000000000.ics');
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function clubFeedHasLeagueAndPublishedCupMatchesOnly(): void
    {
        $cup = new CupFixture([10, 8]);
        $draw = self::getContainer()->get(CupDraw::class);
        \assert($draw instanceof CupDraw, description: 'cup draw service');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface, description: 'entity manager');
        $draw->seedByPoints($cup->category);
        $entityManager->flush();
        $draw->build($cup->category);
        $final = $cup->teams[0]->club;
        $match = $entityManager->getRepository(TeamMatch::class)->findOneBy(['category' => $cup->category]);
        \assert($match instanceof TeamMatch, description: 'final of two teams');
        $match->reschedule(new \DateTimeImmutable('2027-10-05 19:30', new \DateTimeZone('Europe/Zurich')), null);
        $entityManager->flush();

        $this->client->request('GET', sprintf('/calendar/club/%s.ics', $final->slug));
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString(
            'BEGIN:VEVENT',
            (string) $this->client->getResponse()->getContent(),
            'draft',
        );

        $draw->publish($cup->category);
        $entityManager->flush();
        $this->client->request('GET', sprintf('/calendar/club/%s.ics', $final->slug));
        $ics = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString("DTSTART:20271005T173000Z\r\n", $ics);
        self::assertStringContainsString('SUMMARY:Team2 1 – Team1 1', $ics);
        self::assertStringContainsString('DESCRIPTION:Mannschaftscup\, Kategorie A\, 1. Runde', $ics);

        $this->client->request('GET', '/club/' . $final->slug);
        self::assertSelectorExists(sprintf(
            '.calendar-links a[href="webcal://localhost/calendar/club/%s.ics"]',
            $final->slug,
        ));
    }
}
