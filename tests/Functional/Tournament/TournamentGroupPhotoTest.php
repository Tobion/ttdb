<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\GroupSheetReading;
use App\Domain\Scoresheet\ScoresheetStatus;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\GroupGameOrder;
use App\Entity\ScoresheetRecognition;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupScoresheet;
use App\Factory\AppUserFactory;
use App\Tests\Support\FakeScoresheetReader;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\TournamentFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Photo of a tournament group's sheet (SPEC §2.3), with a fake reader instead of Claude. A group of three:
 * Alpha 1, Beta 1 and Alpha 2 (the two of the same club play first, which is not the game number 1).
 */
#[ResetDatabase]
final class TournamentGroupPhotoTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    private const array HEADER = [
        'category' => 'Kategorie 1',
        'round' => '1. Runde',
        'group' => 'Gruppe 1',
        'date' => '20.09.2027',
    ];

    private KernelBrowser $client;
    private TournamentFixture $fixture;
    private TournamentGroup $group;
    private string $storage;

    /** @var list<array{int, TournamentEntry, TournamentEntry}> */
    private array $order;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-20 23:00');
        FakeScoresheetReader::reset();
        $this->client = static::createClient();
        $storage = self::getContainer()->getParameter('app.scoresheet_dir');
        \assert(is_string($storage), description: 'scoresheet directory parameter');
        $this->storage = $storage;
        new Filesystem()->remove($this->storage);

        $this->fixture = new TournamentFixture(['Alpha' => [9, 8], 'Beta' => [7]]);
        $group = new TournamentGroup($this->fixture->rounds[1], $this->fixture->categories[1], 'Gruppe 1');

        foreach (['Alpha 1', 'Beta 1', 'Alpha 2'] as $name) {
            $entry = new TournamentEntry(
                $this->fixture->tournament,
                $this->fixture->players[$name],
                new \DateTimeImmutable('2027-09-01'),
                null,
            );
            $entry->assignCategory($this->fixture->categories[1], CategoryAssignment::Automatic);
            $group->add(save($entry));
        }

        $group->schedule(new \DateTimeImmutable('2027-09-20 19:30'), null, null);
        $group->publish(new \DateTimeImmutable('2027-09-10'));
        $this->group = save($group);
        $order = self::getContainer()->get(GroupGameOrder::class);
        \assert($order instanceof GroupGameOrder, description: 'service');
        $this->order = $order->of($this->group);
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storage);
        FakeScoresheetReader::reset();
        parent::tearDown();
    }

    #[Test]
    public function savesTheResultsRightAwayWhenNothingNeedsACheck(): void
    {
        self::assertNotSame([1, 2, 3], array_column($this->order, 0), 'The sheet is not in the order of the numbers');
        FakeScoresheetReader::$groupReading = self::reading([
            1 => self::played('11:9', '11:7', '11:3'),
            2 => self::played('11:9', '8:11', '11:4', '9:11', '11:6'),
            3 => new GameReading([], '', GameReading::WALKOVER_AWAY, true),
        ]);
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();

        // Certain, no warnings and complete: saved, the user can still change it for 30 minutes.
        self::assertResponseRedirects($this->groupUrl());
        self::assertEmailCount(1, message: 'The players are told');
        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains(
            '.alert--success',
            'Die Resultate wurden aus dem Foto erkannt und gespeichert. Bitte prüfe sie – Änderungen sind bis 23:30 Uhr möglich.',
        );
        self::assertSelectorTextContains('table.games tr[data-tournament-group-target="game"]', '11:9, 11:7, 11:3');
        // The cells are named for the phone layout (a block per game, app.css: .games--list).
        $game = 'table.games--list tr[data-tournament-group-target="game"]';
        self::assertSelectorTextSame($game . ' .games__result', '3:0');
        self::assertSelectorTextSame($game . ' .games__sets', '11:9, 11:7, 11:3');
        self::assertSelectorExists($game . ' .games__home + .games__away');
        // The winner (3:0 for the home player) in bold.
        $first = $this->client->getCrawler()->filter($game)->first();
        self::assertCount(1, $first->filter('.games__home.game-winner'));
        self::assertCount(0, $first->filter('.games__away.game-winner'));
        self::assertSelectorTextContains('main', 'Erfasst von');
        $context = FakeScoresheetReader::$lastGroupContext;
        self::assertSame([1 => '1 Alpha', 2 => '1 Beta', 3 => '2 Alpha'], $context?->players);
        self::assertSame([1, 3], self::sorted($context->games[0]), 'The players of the same club play first');
        $recognition = repository(ScoresheetRecognition::class)->findOneBy([]);
        self::assertInstanceOf(ScoresheetRecognition::class, $recognition);
        self::assertSame(ScoresheetStatus::Recognized, $recognition->status);
        self::assertTrue($recognition->tournamentGroup?->id->equals($this->group->id));
        self::assertNull($recognition->match);
        $scoresheet = repository(TournamentGroupScoresheet::class)->findOneBy([]);
        self::assertInstanceOf(TournamentGroupScoresheet::class, $scoresheet);
        self::assertFileExists($this->storage . '/' . $scoresheet->fileName);
        self::assertSelectorExists(sprintf('.scoresheet-photos a[href="%s"]', $this->photoUrl($scoresheet)));

        // The games by row, as read from the photo.
        $this->client->clickLink('Bearbeiten (bis 20.09. 23:30)');
        [$first, $second, $third] = array_column($this->order, 0);
        self::assertInputValueSame(sprintf('group_result[games][%d][set2]', $first), '11:7');
        self::assertInputValueSame(sprintf('group_result[games][%d][set4]', $second), '9:11');
        self::assertSelectorExists(sprintf(
            'select[name="group_result[games][%d][outcome]"] option[value="walkover_away"][selected]',
            $third,
        ));

        // After the 30 minutes: nothing to enter or upload any more.
        self::mockTime('2027-09-20 23:30');
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->groupUrl());
        self::assertSelectorNotExists('.scoresheet-upload', 'Everything is entered');
        self::assertSelectorNotExists('main .actions a[href$="/edit"]');
    }

    #[Test]
    public function marksWhatDoesNotAddUp(): void
    {
        FakeScoresheetReader::$groupReading = self::reading(
            [
                1 => self::played('11:9', '11:7', '11:3'),
                // Two sets only: not a result
                2 => new GameReading(['11:9', '11:8'], '', GameReading::PLAYED, false, '2. Satz schwer lesbar'),
            ],
            winners: [1 => Side::Away],
            sheet: ['category' => '1', 'round' => '1. Runde', 'group' => 'Gruppe 2', 'date' => '21.9.27'],
        );
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();
        $crawler = $this->client->followRedirect();

        self::assertCount(3, $crawler->filter('tr.is-uncertain'));
        self::assertSame(
            [
                sprintf(
                    'Als Sieger ist %s eingetragen, das passt nicht zu den Sätzen.',
                    $this->order[0][2]->player->person->fullName,
                ),
                'Nicht sicher gelesen: 2. Satz schwer lesbar',
                'Das Spiel ist nicht beendet: Eine Seite braucht 3 gewonnene Sätze.',
                'Auf dem Foto ist bei diesem Spiel nichts eingetragen.',
            ],
            $crawler->filter('.row-doubt li')->each(static fn($item): string => $item->text()),
        );
        self::assertSame(
            [
                'Auf dem Blatt steht «Gruppe 2», erwartet war «Gruppe 1». Gehört das Foto zu dieser Gruppe?',
                'Das Datum auf dem Blatt (21.09.2027) passt nicht zum Spieldatum (20.09.2027).',
            ],
            $crawler->filter('.scoresheet-result li')->each(static fn($item): string => $item->text()),
        );

        // Errors keep the photo and the marks on the page.
        $crawler = $this->client->submitForm('Resultate speichern');
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('.row-error'));
        self::assertSelectorExists('.scoresheet-result img');
        self::assertSame(0, repository(TournamentGroupScoresheet::class)->count());
    }

    #[Test]
    public function theWrittenWinnerOnlyMarksAGameItDoesNotFit(): void
    {
        $sets = ['11:9', '11:7', '11:3'];
        FakeScoresheetReader::$groupReading = self::reading(
            [1 => self::played(...$sets), 2 => self::played(...$sets), 3 => self::played(...$sets)],
            // Row 1 fits, nothing is written in row 2, row 3 names somebody else
            winners: [1 => Side::Home, 3 => null],
        );
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('tr.is-uncertain'));
        self::assertSelectorTextContains('.row-doubt', 'nicht lesbar oder keiner der beiden Spieler');
        self::assertSelectorExists(sprintf(
            'tr.is-uncertain input[name="group_result[games][%d][set1]"]',
            $this->order[2][0],
        ));
    }

    #[Test]
    public function aWinnerWithoutSetsWonByWalkover(): void
    {
        FakeScoresheetReader::$groupReading = self::reading(
            [
                1 => self::played(),
                2 => new GameReading([], '', GameReading::NOT_PLAYED, true),
                3 => new GameReading([], '3:1', GameReading::PLAYED, true),
            ],
            winners: [1 => Side::Away, 2 => Side::Home, 3 => Side::Home],
            sheet: [
                ...self::HEADER,
                'date' => '21.09.2027',
            ],
        );
        $this->client->loginUser($this->fixture->reporter());

        // Another date on the sheet: not saved right away, the prefilled form.
        $this->upload();
        self::assertResponseRedirects($this->groupUrl() . '/edit?photo=1');
        $this->client->followRedirect();

        self::assertSelectorNotExists('.is-uncertain');

        foreach (['walkover_away', 'walkover_home', ''] as $index => $outcome) {
            self::assertSelectorExists(sprintf(
                'select[name="group_result[games][%d][outcome]"] option[value="%s"]%s',
                $this->order[$index][0],
                $outcome,
                '' === $outcome ? '' : '[selected]',
            ));
        }

        self::assertInputValueSame(sprintf('group_result[games][%d][setScore]', $this->order[2][0]), '3:1');

        // Saving keeps the photo and completes the group: the 30 minutes start.
        self::assertSame(0, repository(TournamentGroupScoresheet::class)->count(), 'Nothing saved yet');
        $this->client->submitForm('Resultate speichern');
        self::assertResponseRedirects($this->groupUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Änderungen sind bis 20.09.2027 23:30 Uhr möglich.');
        self::assertSame(1, repository(TournamentGroupScoresheet::class)->count());
        $this->client->request('GET', $this->groupUrl() . '/edit?photo=1');
        self::assertSelectorNotExists('.scoresheet-result', 'The prefill is gone');
    }

    #[Test]
    public function aStruckThroughGameWasNotPlayed(): void
    {
        $notPlayed = new GameReading([], '', GameReading::NOT_PLAYED, true);
        FakeScoresheetReader::$groupReading = self::reading([
            1 => $notPlayed,
            2 => self::played('11:9', '11:7', '11:3'),
            3 => self::played('11:9', '11:7', '11:3'),
        ]);
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();

        self::assertResponseRedirects($this->groupUrl(), message: 'Nothing to check: saved right away');
        $this->client->followRedirect();
        self::assertSelectorTextContains('table.games tr[data-tournament-group-target="game"]', 'nicht gespielt');
    }

    #[Test]
    public function comparesThePlayersWrittenTotals(): void
    {
        $winner = $this->group->membership($this->order[0][1])->position ?? 0;
        FakeScoresheetReader::$groupReading = self::reading([
            1 => self::played('11:9', '11:7', '11:3'),
            2 => self::played('11:9', '11:7', '11:3'),
            3 => self::played('11:9', '11:7', '11:3'),
        ], totals: [$winner => ['wins' => '0', 'sets' => '']]);
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.scoresheet-result li', 'Siege und Sätze von');
        self::assertCount(2, $crawler->filter('tr.is-uncertain'), 'The games of this player');
        self::assertSelectorTextContains('.row-doubt', 'Die eingetragenen Siege oder Sätze von');
    }

    #[Test]
    public function keepsTheGamesAlreadyEntered(): void
    {
        [$number, $home, $away] = $this->order[0];
        $this->group->recordGame(
            $number,
            $this->group->membership($home)->position ?? 0,
            $this->group->membership($away)->position ?? 0,
            GameResult::fromSetCount(1, 3, 3),
        );
        save($this->group);
        FakeScoresheetReader::$groupReading = self::reading([1 => self::played('11:9', '11:7', '11:3')]);
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();
        $crawler = $this->client->followRedirect();

        self::assertInputValueSame(sprintf('group_result[games][%d][setScore]', $number), '1:3');
        self::assertCount(2, $crawler->filter('tr.is-uncertain'), 'Only the open games');

        // The TK corrects: the photo counts.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->upload();
        $this->client->followRedirect();
        self::assertInputValueSame(sprintf('group_result[games][%d][set1]', $number), '11:9');
    }

    #[Test]
    public function aPhotoThatAgreesWithTheEnteredGamesIsSavedRightAway(): void
    {
        [$number, $home, $away] = $this->order[0];
        $this->group->recordGame(
            $number,
            $this->group->membership($home)->position ?? 0,
            $this->group->membership($away)->position ?? 0,
            GameResult::fromSetCount(3, 0, 3),
        );
        save($this->group);
        $sameAsEntered = new GameReading([], '3:0', GameReading::PLAYED, true);
        FakeScoresheetReader::$groupReading = self::reading([
            1 => $sameAsEntered,
            2 => self::played('11:9', '11:7', '11:3'),
            3 => self::played('11:9', '11:7', '11:3'),
        ]);
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();

        self::assertResponseRedirects($this->groupUrl(), message: 'Only adds games');
        self::assertCount(3, refresh($this->group)->games);
    }

    #[Test]
    public function savedPhotosAreForLoggedInUsersAndTheTkCanDeleteThem(): void
    {
        new Filesystem()->dumpFile($this->storage . '/sheet.png', (string) base64_decode(self::PNG, strict: true));
        $scoresheet = save(
            new TournamentGroupScoresheet($this->group, 'sheet.png', null, new \DateTimeImmutable('2027-09-20 22:00')),
        );
        $url = $this->photoUrl($scoresheet);

        $this->client->request('GET', $this->groupUrl());
        self::assertSelectorNotExists('.scoresheet-photos');
        self::assertSelectorNotExists('.scoresheet-upload', 'Not for anonymous visitors');
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/login');
        $this->client->request('POST', $this->groupUrl() . '/scoresheet');
        self::assertResponseRedirects('/login');

        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $url);
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $this->client->request('GET', $this->groupUrl());
        self::assertSelectorNotExists('.scoresheet-photos button', 'Only the TK deletes photos');
        $this->client->request('POST', $url . '/delete');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->groupUrl());
        $this->client->submitForm('Löschen');
        self::assertResponseRedirects($this->groupUrl());
        self::assertSame(0, repository(TournamentGroupScoresheet::class)->count());
        self::assertFileDoesNotExist($this->storage . '/sheet.png');
    }

    #[Test]
    public function failedRecognitionDiscardsThePhoto(): void
    {
        $this->client->loginUser($this->fixture->reporter());

        $this->upload();

        self::assertResponseRedirects($this->groupUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Bitte die Resultate von Hand erfassen.');
        self::assertSame([], glob($this->storage . '/tmp/*'));
        self::assertSame(1, repository(ScoresheetRecognition::class)->count());
    }

    #[Test]
    public function notOfferedWithoutApiKeyOrAfterTheSeason(): void
    {
        FakeScoresheetReader::$available = false;
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->groupUrl());
        self::assertSelectorNotExists('.scoresheet-upload');
        $this->client->request('POST', $this->groupUrl() . '/scoresheet');
        self::assertResponseStatusCodeSame(404);

        FakeScoresheetReader::$available = true;
        self::mockTime('2028-09-20 23:00');
        $this->client->request('POST', $this->groupUrl() . '/scoresheet');
        self::assertResponseStatusCodeSame(403);
    }

    private function upload(): void
    {
        $crawler = $this->client->request('GET', $this->groupUrl());
        self::assertSelectorTextContains('#scoresheet-help[popover]', 'Matchblatt der Gruppe');
        $form = $crawler->selectButton('Foto erkennen')->form();
        $photo = $form['scoresheet[photo]'];
        \assert($photo instanceof FileFormField, description: 'file input');
        $path = sys_get_temp_dir() . '/scoresheet-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($path, base64_decode(self::PNG, strict: true));
        $photo->upload($path);
        $this->client->submit($form);
    }

    private function groupUrl(): string
    {
        return '/tournament-group/' . $this->group->id->toRfc4122();
    }

    private function photoUrl(TournamentGroupScoresheet $scoresheet): string
    {
        return $this->groupUrl() . '/scoresheet/' . $scoresheet->id->toRfc4122();
    }

    private static function played(string ...$sets): GameReading
    {
        return new GameReading(array_values($sets), '', GameReading::PLAYED, true);
    }

    /**
     * @param array{int, int} $pair
     *
     * @return list<int>
     */
    private static function sorted(array $pair): array
    {
        sort($pair);

        return $pair;
    }

    /**
     * @param array<int, GameReading> $games by row
     * @param array<int, ?Side> $winners by row
     * @param array<int, array{wins: string, sets: string}> $totals by position
     * @param array{category: string, round: string, group: string, date: string} $sheet
     */
    private static function reading(
        array $games,
        array $winners = [],
        array $totals = [],
        array $sheet = self::HEADER,
    ): GroupSheetReading {
        return new GroupSheetReading($games, $winners, $totals, $sheet, 'claude-sonnet-5-5', 1500, 900);
    }
}
