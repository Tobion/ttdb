<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\MatchStatus;
use App\Domain\Scoresheet\ScoresheetStatus;
use App\Entity\MatchScoresheet;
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
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * Scoresheet photo upload on the match edit page (SPEC §2.2.4), with a fake reader instead of Claude.
 */
final class MatchScoresheetTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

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
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storage);
        FakeScoresheetReader::reset();
        parent::tearDown();
    }

    #[Test]
    public function prefillsTheReportFromThePhotoWithoutSaving(): void
    {
        FakeScoresheetReader::$reading = ScoresheetReadings::example($this->fixture->home, $this->fixture->away);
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
        self::assertSelectorExists('.is-uncertain select[name="match_report[lineup][C]"]');
        self::assertSelectorExists(sprintf(
            'form[name="match_report"][action="/match/%s/edit"]',
            $this->fixture->match->id->toRfc4122(),
        ));

        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Scheduled, $match->status, 'Nothing is saved by the recognition');
        $scoresheet = repository(MatchScoresheet::class)->findOneBy([]);
        self::assertInstanceOf(MatchScoresheet::class, $scoresheet);
        self::assertSame(ScoresheetStatus::Recognized, $scoresheet->status);
        self::assertSame([2100, 1300], [$scoresheet->inputTokens, $scoresheet->outputTokens]);
        self::assertFileExists($this->storage . '/' . $scoresheet->fileName);
        self::assertSame('image/png', FakeScoresheetReader::$lastMediaType);
        self::assertSame(
            ['Heim1 Spieler', 'Heim2 Spieler', 'Heim3 Spieler'],
            array_map(
                static fn($player): string => $player->name,
                FakeScoresheetReader::$lastContext->homePlayers ?? [],
            ),
            'Claude gets the registered players of the club',
        );

        // A reload shows the same prefilled form without uploading again.
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        self::assertSelectorTextContains('.scoresheet-result', 'Aus dem Foto erkannt.');
        self::assertSame(1, repository(MatchScoresheet::class)->count());

        // The user checks and saves the prefilled form.
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        $this->client->submitForm('Spielbericht speichern');
        self::assertResponseRedirects();
        $match = refresh($this->fixture->match);
        self::assertSame([7, 3], [$match->homeGames, $match->awayGames]);

        // Once saved, the photo's prefill is gone (the TK may still open the edit page).
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->matchUrl() . '/edit?photo=1');
        self::assertSelectorNotExists('.scoresheet-result');

        // The TK sees the usage on the admin dashboard.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', '/admin');
        self::assertSelectorTextContains(
            'body',
            'Fotoerkennung seit Saisonbeginn: 1 Foto (1 erkannt), 2’100 / 1’300 Tokens, ca. USD 0.02.',
        );
    }

    #[Test]
    public function photosAreForLoggedInUsersOnly(): void
    {
        FakeScoresheetReader::$reading = ScoresheetReadings::example($this->fixture->home, $this->fixture->away);
        $this->client->loginUser(AppUserFactory::createOne());
        $this->upload();
        $scoresheet = repository(MatchScoresheet::class)->findOneBy([]);
        \assert($scoresheet instanceof MatchScoresheet, description: 'stored');
        $url = sprintf('/match/%s/scoresheet/%s', $this->fixture->match->id->toRfc4122(), $scoresheet->id->toRfc4122());

        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorExists(sprintf('.scoresheet-photos a[href="%s"]', $url));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');

        $this->client->request('GET', '/logout');
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorNotExists('.scoresheet-photos');
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function failedRecognitionKeepsThePhotoAndAsksForManualEntry(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        $this->upload();

        self::assertResponseRedirects($this->matchUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Das Foto konnte nicht gelesen werden.');
        $scoresheet = repository(MatchScoresheet::class)->findOneBy([]);
        self::assertInstanceOf(MatchScoresheet::class, $scoresheet);
        self::assertSame(ScoresheetStatus::Failed, $scoresheet->status);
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
        self::assertSame(0, repository(MatchScoresheet::class)->count());
        unlink($text);
    }

    #[Test]
    public function limitsUploadsPerUser(): void
    {
        FakeScoresheetReader::$reading = ScoresheetReadings::example($this->fixture->home, $this->fixture->away);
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
    public function notOfferedWithoutApiKeyOrPermission(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->matchUrl());
        self::assertSelectorExists('.actions .scoresheet-upload', 'Next to "Resultat erfassen"');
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
