<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Print;

use App\Domain\Print\PdfRenderer;
use App\Domain\Print\QrCodeImage;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\EntryStatus;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Query\TournamentView;
use App\Tests\Support\TournamentFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class TournamentGroupSheetTest extends KernelTestCase
{
    private TournamentFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->fixture = new TournamentFixture(['Alpha' => [9, 8, 7, 6], 'Beta' => [8, 7, 5]]);
    }

    #[Test]
    public function theSheetListsThePlayersAndTheirGamesWithBlankResults(): void
    {
        $group = $this->group(4);
        $group->schedule(new \DateTimeImmutable('2027-09-21 19:30'), null, $group->atPosition(2));
        $sheet = new Crawler($this->html($group));

        self::assertSame('Ranglistenturnier Zürich 2027/28', $sheet->filter('h1')->text());
        self::assertStringContainsString('Kategorie 1 · 1. Runde · Gruppe A', $sheet->filter('.group')->text());
        self::assertStringContainsString('Dienstag, 21. September 2027, 19:30 Uhr', $sheet->filter('.facts')->text());
        self::assertStringContainsString('Gruppenchef 2 Alpha', $sheet->filter('.facts')->text());
        self::assertStringStartsWith('data:image/svg+xml;base64,', (string) $sheet->filter('.qr img')->attr('src'));

        self::assertSame('Resultate online erfassen auf example.com', $sheet->filter('.qr')->text());

        $players = $sheet->filter('table.grid')->first()->filter('tbody tr');
        self::assertCount(4, $players);
        self::assertSame(
            ['1', 'Alpha, 1', '9', 'Alpha', '', ':'],
            $players
                ->first()
                ->filter('td')
                ->each(static fn(Crawler $cell): string => $cell->text()),
        );

        $games = $sheet->filter('table.grid')->last();
        self::assertSame(
            ['1. Durchgang', '1', '2', '2. Durchgang', '3', '4', '3. Durchgang', '5', '6'],
            $games->filter('tbody tr td:first-child')->each(static fn(Crawler $cell): string => $cell->text()),
            'the games numbered by pass, everyone once per pass',
        );
        self::assertSame(
            ['', 'Spieler A', 'Spieler B', '1. Satz', '2. Satz', '3. Satz', '4. Satz', '5. Satz', 'Sieger'],
            $games->filter('th')->each(static fn(Crawler $cell): string => $cell->text()),
        );
    }

    #[Test]
    public function playersWhoDontPlayAndTheirGamesAreStruckThrough(): void
    {
        $group = $this->group(4);
        $group->changeStatus($group->atPosition(2), EntryStatus::Excused);
        $sheet = new Crawler($this->html($group));

        self::assertSame(
            [false, true, false, false],
            $sheet
                ->filter('table.grid')
                ->first()
                ->filter('tbody tr')
                ->each(static fn(Crawler $row): bool => 'annulled' === $row->attr('class')),
        );
        self::assertCount(3, $sheet->filter('table.games tr.annulled'), 'the three games of player 2');
    }

    #[Test]
    #[DataProvider('sizes')]
    public function aGroupFitsOnOnePage(int $players): void
    {
        $group = $this->group($players, longNames: true);
        $pdf = $this->service(PdfRenderer::class)->render($this->html($group));

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(1, preg_match_all('~/Type /Page\b~', $pdf));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function sizes(): iterable
    {
        yield '4 players' => [4];
        yield '6 players' => [6];
        yield '7 players (exception in the tournament rules)' => [7];
    }

    private function group(int $players, bool $longNames = false): TournamentGroup
    {
        $category = $this->fixture->categories[1];
        $group = new TournamentGroup($this->fixture->rounds[1], $category, 'Gruppe A');
        $entityManager = $this->service(EntityManagerInterface::class);

        foreach (array_slice(array_values($this->fixture->players), 0, $players) as $player) {
            if ($longNames) {
                $player = PlayerFactory::createOne(['person' => PersonFactory::new([
                    'firstName' => 'Maximilian-Alexander',
                    'lastName' => 'Müller-Zimmermann',
                ])]);
            }

            $entry = new TournamentEntry($this->fixture->tournament, $player, new \DateTimeImmutable(), null);
            $entry->assignCategory($category, CategoryAssignment::Manual);
            $entityManager->persist($entry);
            $group->add($entry);
        }

        $entityManager->persist($group);
        $entityManager->flush();

        return $group;
    }

    private function html(TournamentGroup $group): string
    {
        $url = 'https://example.com/tournament-group/' . $group->id->toRfc4122();

        return $this->service(Environment::class)->render('print/tournament_group.html.twig', [
            'group' => $group,
            'domain' => 'example.com',
            'qr_code' => QrCodeImage::dataUri($url),
            ...$this->service(TournamentView::class)->group($group),
        ]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
