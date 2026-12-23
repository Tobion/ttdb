<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\MatchStatus;
use App\Domain\Scoresheet\PlayerReading;
use App\Domain\Scoresheet\ScoresheetStatus;
use App\Entity\MatchScoresheet;
use App\Entity\ScoresheetRecognition;
use App\Factory\AppUserFactory;
use App\Tests\Support\FakeScoresheetReader;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\ScoresheetReadings;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * Scoresheet photo upload on the match page (SPEC §2.2.4), with a fake reader instead of Claude. The
 * photo stays pending until the report is saved.
 */
#[ResetDatabase]
final class MatchScoresheetTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private KernelBrowser $client;
    private MatchFixture $fixture;
    private string $storage;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-07 23:00');
        FakeScoresheetReader::reset();
        $this->client = static::createClient();
        $storage = self::getContainer()->getParameter('app.scoresheet_dir');
        \assert(is_string($storage), description: 'scoresheet directory parameter');
        $this->storage = $storage;
        new Filesystem()->remove($this->storage);
        $this->fixture = new MatchFixture();
        FakeScoresheetReader::$reading = ScoresheetReadings::example($this->fixture->home, $this->fixture->away);
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storage);
        FakeScoresheetReader::reset();
        parent::tearDown();
    }

    #[Test]
    public function prefillsTheReportAndKeepsThePhotoOnlyWhenSaved(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        $this->upload();

        // Post/redirect/get (Turbo ignores a 200 answer to a form submission)
        self::assertResponseRedirects($this->matchUrl() . '/edit?photo=1');
        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.scoresheet-result', 'Aus dem Foto erkannt.');
        self::assertSelectorExists(sprintf(
            'select[name="match_report[lineup][A]"] option[value="%s"][selected]',
            $this->fixture->home[0]->id->toRfc4122(),
        ));
        self::assertSelectorExists('select[name="match_report[lineup][Z]"] option[value="none"][selected]');
        self::assertInputValueSame('match_report[games][2][set1]', '15:17');
        self::assertSelectorExists(
            'select[name="match_report[games][3][outcome]"] option[value="walkover_home"][selected]',
        );
        self::assertSelectorCount(1, '.is-uncertain', 'C was uncertain');
        self::assertSelectorExists(sprintf(
            'form[name="match_report"][action="/match/%s/edit"]',
            $this->fixture->match->id->toRfc4122(),
        ));
        self::assertSelectorExists(sprintf(
            '.scoresheet-result img[src="/match/%s/scoresheet/pending"]',
            $this->fixture->match->id->toRfc4122(),
        ));
        self::assertSame(
            ['Heim1 Spieler', 'Heim2 Spieler', 'Heim3 Spieler'],
            array_map(
                static fn($player): string => $player->name,
                FakeScoresheetReader::$lastContext->homePlayers ?? [],
            ),
            'Claude gets the registered players of the club',
        );

        // Recognised and logged, but nothing saved or linked yet.
        self::assertSame(MatchStatus::Scheduled, refresh($this->fixture->match)->status);
        self::assertSame(0, repository(MatchScoresheet::class)->count());
        $recognition = repository(ScoresheetRecognition::class)->findOneBy([]);
        self::assertInstanceOf(ScoresheetRecognition::class, $recognition);
        self::assertSame(ScoresheetStatus::Recognized, $recognition->status);
        self::assertSame([2100, 1300], [$recognition->inputTokens, $recognition->outputTokens]);
        self::assertCount(1, $this->temporaryPhotos());
        $this->client->request('GET', $this->matchUrl() . '/scoresheet/pending');
        self::assertResponseHeaderSame('Content-Type', 'image/png');

        // A reload shows the same prefilled form without uploading again.
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        self::assertSelectorTextContains('.scoresheet-result', 'Aus dem Foto erkannt.');
        self::assertSame(1, repository(ScoresheetRecognition::class)->count());

        // Saving the report attaches the photo to the match.
        $this->client->submitForm('Spielbericht speichern');
        self::assertResponseRedirects();
        self::assertSame([7, 3], [
            refresh($this->fixture->match)->homeGames,
            refresh($this->fixture->match)->awayGames,
        ]);
        $scoresheet = repository(MatchScoresheet::class)->findOneBy([]);
        self::assertInstanceOf(MatchScoresheet::class, $scoresheet);
        self::assertFileExists($this->storage . '/' . $scoresheet->fileName);
        self::assertSame([], $this->temporaryPhotos());

        // Once saved, the photo's prefill is gone (the TK may still open the edit page).
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        self::assertSelectorNotExists('.scoresheet-result');
    }

    #[Test]
    public function savesTheReportRightAwayWhenNothingNeedsACheck(): void
    {
        FakeScoresheetReader::$reading = ScoresheetReadings::example(
            $this->fixture->home,
            $this->fixture->away,
            lineup: [
                'C' => $this->certain(2),
            ],
        );
        $user = AppUserFactory::createOne();
        $this->client->loginUser($user);

        $this->upload();

        self::assertResponseRedirects($this->matchUrl());
        self::assertEmailCount(1, message: 'The players are told, the teams have no captain');
        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Played, $match->status);
        self::assertSame([7, 3], [$match->homeGames, $match->awayGames]);
        self::assertSame($user->id->toRfc4122(), $match->enteredBy?->id->toRfc4122());
        $scoresheet = repository(MatchScoresheet::class)->findOneBy([]);
        self::assertInstanceOf(MatchScoresheet::class, $scoresheet, 'The photo is kept with the match');
        self::assertFileExists($this->storage . '/' . $scoresheet->fileName);
        self::assertSame([], $this->temporaryPhotos());

        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains(
            '.alert--success',
            'Der Spielbericht wurde aus dem Foto erkannt und gespeichert. Bitte prüfe ihn – du kannst ihn bis 23:30 Uhr noch ändern.',
        );

        // Changing it within 30 minutes: next to the photo it was saved with, no prefill any more.
        $this->client->clickLink('Bearbeiten (bis 23:30)');
        self::assertSelectorNotExists('.is-uncertain');
        self::assertSelectorExists(sprintf(
            '.scoresheet-result img[src="%s/scoresheet/%s"]',
            $this->matchUrl(),
            $scoresheet->id->toRfc4122(),
        ));

        // Another photo within the window is only prefilled, never saved over the entered result.
        $this->upload();
        self::assertResponseRedirects($this->matchUrl() . '/edit?photo=1');
        $this->client->followRedirect();
        $this->client->submitForm('Spielbericht speichern');
        self::assertResponseRedirects($this->matchUrl());
        self::assertSame(2, repository(MatchScoresheet::class)->count());
        self::assertNull(refresh($this->fixture->match)->adminChangedAt);
    }

    #[Test]
    public function aCertainReadingWithAWarningOrAnUnknownPlayerIsNotSaved(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        FakeScoresheetReader::$reading = ScoresheetReadings::example(
            $this->fixture->home,
            $this->fixture->away,
            lineup: ['C' => $this->certain(2)],
            sheet: ['sheet' => ['homeTeam' => 'Heim 1', 'awayTeam' => 'Gast 1', 'category' => 'A', 'date' => '1.9.27']],
        );
        $this->upload();
        self::assertResponseRedirects($this->matchUrl() . '/edit?photo=1', message: 'Another date on the sheet');

        FakeScoresheetReader::$reading = ScoresheetReadings::example(
            $this->fixture->home,
            $this->fixture->away,
            lineup: [
                'C' => new PlayerReading(PlayerReading::UNKNOWN, null, 'Fremder', true),
            ],
        );
        $this->upload();
        self::assertResponseRedirects($this->matchUrl() . '/edit?photo=1', message: 'Unbekannter Spieler');

        self::assertSame(MatchStatus::Scheduled, refresh($this->fixture->match)->status);
        self::assertSame(0, repository(MatchScoresheet::class)->count());
    }

    #[Test]
    public function anotherPhotoReplacesThePendingOne(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->upload();
        $first = $this->temporaryPhotos();

        $this->upload();

        self::assertCount(1, $this->temporaryPhotos());
        self::assertNotSame($first, $this->temporaryPhotos(), 'The wrong photo is deleted');
        self::assertSame(0, repository(MatchScoresheet::class)->count());
        self::assertSame(2, repository(ScoresheetRecognition::class)->count(), 'Both recognitions cost money');

        // The pending photo is only for the user who uploaded it (also on a shared device: same session).
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->matchUrl() . '/scoresheet/pending');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        self::assertSelectorNotExists('.scoresheet-result', 'Nor is the prefilled form');
    }

    #[Test]
    public function savedPhotosAreForLoggedInUsersAndTheTkCanDeleteThem(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->upload();
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        $this->client->submitForm('Spielbericht speichern');
        $scoresheet = repository(MatchScoresheet::class)->findOneBy([]);
        \assert($scoresheet instanceof MatchScoresheet, description: 'attached');
        $url = sprintf('/match/%s/scoresheet/%s', $this->fixture->match->id->toRfc4122(), $scoresheet->id->toRfc4122());

        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorExists(sprintf('.scoresheet-photos a[href="%s"]', $url));
        self::assertSelectorNotExists('.scoresheet-photos button', 'Only the TK deletes photos');
        $this->client->request('GET', $url);
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $this->client->request('POST', $url . '/delete');
        self::assertResponseStatusCodeSame(403);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorNotExists('.scoresheet-photos');
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/login');

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->matchUrl());
        $this->client->submitForm('Löschen');
        self::assertResponseRedirects($this->matchUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Das Foto wurde gelöscht.');
        self::assertSelectorNotExists('.scoresheet-photos');
        self::assertFileDoesNotExist($this->storage . '/' . $scoresheet->fileName);
    }

    #[Test]
    public function failedRecognitionDiscardsThePhoto(): void
    {
        FakeScoresheetReader::$reading = null;
        $this->client->loginUser(AppUserFactory::createOne());

        $this->upload();

        self::assertResponseRedirects($this->matchUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Das Foto konnte nicht gelesen werden.');
        self::assertSame(0, repository(MatchScoresheet::class)->count());
        self::assertSame([], $this->temporaryPhotos());
        $recognition = repository(ScoresheetRecognition::class)->findOneBy([]);
        self::assertInstanceOf(ScoresheetRecognition::class, $recognition);
        self::assertSame(ScoresheetStatus::Failed, $recognition->status);
    }

    #[Test]
    public function rejectsOtherFiles(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $text = sys_get_temp_dir() . '/scoresheet-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($text, data: 'kein Bild');

        $this->upload($text);

        self::assertResponseRedirects($this->matchUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Das Foto muss ein JPEG-, PNG- oder WebP-Bild sein.');
        self::assertSame(0, repository(ScoresheetRecognition::class)->count());
        unlink($text);
    }

    #[Test]
    public function limitsUploadsPerUser(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        for ($i = 0; $i < 10; ++$i) {
            $this->upload();
            self::assertResponseRedirects($this->matchUrl() . '/edit?photo=1');
        }

        $this->upload();
        self::assertResponseRedirects($this->matchUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Zu viele Fotos in kurzer Zeit.');
    }

    #[Test]
    public function dashboardShowsTheUsageIncludingUnsavedPhotos(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', '/admin');
        self::assertSelectorTextContains('body', 'Noch keine Fotos erkannt.');

        $this->upload();
        $this->client->request('GET', '/admin');

        self::assertSelectorTextContains(
            'body',
            'Letzte 30 Tage: 1 Foto(s), davon 1 erkannt – 2’100 / 1’300 Tokens, ca. USD 0.02',
        );
        self::assertSelectorTextContains('body', 'Gesamt: 1 Foto(s), davon 1 erkannt');
    }

    #[Test]
    public function notOfferedWithoutApiKeyOrPermission(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorExists('.actions .scoresheet-upload', 'Next to "Resultat erfassen"');
        self::assertSelectorExists(
            '.scoresheet-upload button[popovertarget="scoresheet-help"]',
            'The explanation behind "?"',
        );
        self::assertSelectorTextContains('#scoresheet-help[popover]', 'an Anthropic (Claude) übermittelt');
        self::assertSelectorExists('#scoresheet-help a[href="/privacy"]');
        $this->client->request('GET', $this->matchUrl() . '/edit');
        self::assertSelectorNotExists('.scoresheet-upload', 'Not on the edit page');

        FakeScoresheetReader::$available = false;
        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorNotExists('.scoresheet-upload');
        $this->client->request('POST', $this->matchUrl() . '/scoresheet');
        self::assertResponseStatusCodeSame(404);

        FakeScoresheetReader::$available = true;
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorNotExists('.scoresheet-upload', 'Not for anonymous visitors');
        $this->client->request('POST', $this->matchUrl() . '/scoresheet');
        self::assertResponseRedirects('/login');
    }

    private function upload(?string $path = null): void
    {
        $crawler = $this->client->request('GET', $this->matchUrl());
        $form = $crawler->selectButton('Foto erkennen')->form();
        $photo = $form['scoresheet[photo]'];
        \assert($photo instanceof FileFormField, description: 'file input');
        $photo->upload($path ?? self::png());
        $this->client->enableProfiler();
        $this->client->submit($form);
    }

    private function certain(int $home): PlayerReading
    {
        $player = $this->fixture->home[$home];

        return new PlayerReading(PlayerReading::PLAYER, $player->id->toRfc4122(), $player->person->fullName, true);
    }

    /**
     * @return list<string>
     */
    private function temporaryPhotos(): array
    {
        $files = glob($this->storage . '/tmp/*');

        return false === $files ? [] : $files;
    }

    private function matchUrl(): string
    {
        return '/match/' . $this->fixture->match->id->toRfc4122();
    }

    private static function png(): string
    {
        $path = sys_get_temp_dir() . '/scoresheet-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($path, base64_decode(self::PNG, strict: true));

        return $path;
    }
}
