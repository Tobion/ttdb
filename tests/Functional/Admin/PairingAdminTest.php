<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Match\Forfeit;
use App\Domain\Match\GameResult;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Entity\MatchScheduleChange;
use App\Entity\MatchScoresheet;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\MatchGroupFactory;
use App\Tests\Functional\Match\MatchFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

final class PairingAdminTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private MatchFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->fixture = new MatchFixture();
    }

    #[Test]
    public function createsPairingAtTheHomeVenue(): void
    {
        $match = $this->fixture->match;

        $this->client->request('GET', '/admin/team-match/new');
        $this->client->submitForm('Speichern', [
            'pairing[group]' => $match->group?->id->toRfc4122(),
            'pairing[homeTeam]' => $match->awayTeam?->id->toRfc4122(),
            'pairing[awayTeam]' => $match->homeTeam?->id->toRfc4122(),
            'pairing[scheduledAt]' => '2028-02-08T20:00',
        ]);

        self::assertResponseRedirects();
        $created = repository(TeamMatch::class)->findOneBy(['homeTeam' => $match->awayTeam]);
        self::assertInstanceOf(TeamMatch::class, $created);
        self::assertSame('Halle Gast', $created->venue?->name);
        self::assertTrue($match->group?->id->equals($created->group?->id));
    }

    #[Test]
    public function rejectsTeamOutsideTheGroup(): void
    {
        $match = $this->fixture->match;
        $otherGroup = MatchGroupFactory::createOne(['category' => $match->group?->category, 'name' => 'Gruppe A2']);

        $this->client->request('GET', '/admin/team-match/new');
        $this->client->submitForm('Speichern', [
            'pairing[group]' => $otherGroup->id->toRfc4122(),
            'pairing[homeTeam]' => $match->homeTeam?->id->toRfc4122(),
            'pairing[awayTeam]' => $match->homeTeam?->id->toRfc4122(),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Eine Mannschaft kann nicht gegen sich selbst spielen.');
        self::assertSelectorTextContains('body', 'Heim 1 spielt nicht in dieser Gruppe.');
    }

    #[Test]
    public function rescheduleIsRecorded(): void
    {
        $this->client->request('GET', sprintf('/admin/team-match/%s/edit', $this->fixture->match->id));
        $this->client->submitForm('Speichern', ['pairing[scheduledAt]' => '2027-09-21T20:00']);

        self::assertResponseRedirects();
        self::assertSame('2027-09-21 20:00', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d H:i'));
        $change = repository(MatchScheduleChange::class)->findOneBy([]);
        self::assertInstanceOf(MatchScheduleChange::class, $change);
        self::assertSame('2027-09-07 20:00', $change->oldScheduledAt?->format('Y-m-d H:i'));
    }

    #[Test]
    public function onlyMatchesWithoutResultCanBeDeletedAndUnknownPlayersAreListed(): void
    {
        $open = $this->fixture->match;
        $played = new MatchFixture(cup: true, season: $open->competition->season)->match;
        $this->enterWithUnknownPlayer($played);

        $crawler = $this->client->request('GET', '/admin/team-match');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter(sprintf('tr[data-id="%s"] .action-delete', $open->id)));
        self::assertCount(0, $crawler->filter(sprintf('tr[data-id="%s"] .action-delete', $played->id)));
        self::assertSame(
            '/match/' . $open->id->toRfc4122(),
            $crawler->filter(sprintf('tr[data-id="%s"] .action-report', $open->id))->attr('href'),
            'The match page is a public page, not a page inside the admin.',
        );

        self::assertSame([$played->id->toRfc4122()], $this->listed('unknownPlayers', '1'));
        self::assertSame([$open->id->toRfc4122()], $this->listed('unknownPlayers', '0'));
    }

    #[Test]
    public function filtersMatchesAwaitingTheResult(): void
    {
        self::mockTime('2027-09-08 12:00');
        $past = $this->fixture->match;
        $forfeit = $this->otherMatch('2027-09-01 20:00');
        $forfeit->forfeit(Forfeit::Home);
        $cancelled = $this->otherMatch('2027-09-02 20:00');
        $cancelled->cancel();
        $postponed = $this->otherMatch('2027-09-03 20:00');
        $postponed->postpone();
        $this->otherMatch('2027-09-20 20:00');
        flush_after(static fn() => null);

        $listed = $this->listed('awaitingResult', '1');
        sort($listed);
        $expected = [$past->id->toRfc4122(), $postponed->id->toRfc4122()];
        sort($expected);
        self::assertSame($expected, $listed);
    }

    #[Test]
    public function filtersMatchesWithScoresheetPhoto(): void
    {
        $match = $this->fixture->match;
        $other = $this->otherMatch('2027-09-14 20:00');
        save(new MatchScoresheet($other, 'photo.jpg', null, new \DateTimeImmutable()));

        self::assertSame([$other->id->toRfc4122()], $this->listed('scoresheet', '1'));
        self::assertSame([$match->id->toRfc4122()], $this->listed('scoresheet', '0'));
    }

    #[Test]
    public function filtersMatchesByTeamAtHomeOrAway(): void
    {
        $match = $this->fixture->match;
        $return = $this->otherMatch('2027-09-14 20:00');
        // A match without the away team, one without any team yet (e.g. a later cup round)
        $withoutAway = save(new TeamMatch($match->competition, $match->homeTeam, null));
        $empty = save(new TeamMatch($match->competition, null, null));
        $team = $match->awayTeam?->id->toRfc4122();
        self::assertIsString($team);

        $plays = $this->listedBy(['team' => ['comparison' => '=', 'value' => $team]]);
        sort($plays);
        $expected = [$match->id->toRfc4122(), $return->id->toRfc4122()];
        sort($expected);
        self::assertSame($expected, $plays, 'home and away matches of the team');

        $others = $this->listedBy(['team' => ['comparison' => '!=', 'value' => $team]]);
        sort($others);
        $expected = [$withoutAway->id->toRfc4122(), $empty->id->toRfc4122()];
        sort($expected);
        self::assertSame($expected, $others, 'matches without teams are kept');

        $this->client->request('GET', '/admin/team-match/render-filters');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists(sprintf('select[name="filters[team][value]"] option[value="%s"]', $team));
    }

    private function otherMatch(string $date): TeamMatch
    {
        $match = $this->fixture->match;

        return save(
            new TeamMatch(
                $match->competition,
                $match->awayTeam,
                $match->homeTeam,
                new \DateTimeImmutable($date),
                $match->venue,
            ),
        );
    }

    /**
     * @return list<string> ids of the matches listed with the filter
     */
    private function listed(string $filter, string $value): array
    {
        $crawler = $this->client->request('GET', sprintf('/admin/team-match?filters[%s]=%s', $filter, $value));
        self::assertResponseIsSuccessful();

        return $crawler->filter('tbody tr[data-id]')->each(static fn($row): string => (string) $row->attr('data-id'));
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<string> ids of the matches listed with the filters
     */
    private function listedBy(array $filters): array
    {
        $crawler = $this->client->request('GET', '/admin/team-match?' . http_build_query(['filters' => $filters]));
        self::assertResponseIsSuccessful();

        return $crawler->filter('tbody tr[data-id]')->each(static fn($row): string => (string) $row->attr('data-id'));
    }

    private function enterWithUnknownPlayer(TeamMatch $match): void
    {
        $won = GameResult::fromSetCount(3, 0, 3);
        $games = [];

        foreach ($match->competition->format->games() as $definition) {
            $games[$definition->number] = $won;
        }

        $reporter = self::getContainer()->get(MatchReporter::class);
        \assert($reporter instanceof MatchReporter, description: 'match reporter service');
        flush_after(static fn() => $reporter->enter(
            $match,
            new MatchReport(['A' => null, 'B' => null, 'Y' => null, 'Z' => null], ['home' => [], 'away' => []], $games),
            null,
        ));
    }
}
