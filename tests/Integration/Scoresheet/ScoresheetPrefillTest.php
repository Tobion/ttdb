<?php

declare(strict_types=1);

namespace App\Tests\Integration\Scoresheet;

use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\PlayerReading;
use App\Form\Match\MatchPlayerChoices;
use App\Form\Match\MatchReportData;
use App\Form\Match\ScoresheetPrefill;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\ScoresheetReadings;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatableMessage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ScoresheetPrefillTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private MatchFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        $this->fixture = new MatchFixture();
    }

    #[Test]
    public function mapsTheExampleSheetOntoTheReportForm(): void
    {
        $result = $this->map(ScoresheetReadings::example($this->fixture->home, $this->fixture->away));
        $data = $result->data;

        self::assertSame($this->fixture->home[0]->id->toRfc4122(), $data->lineup['A']);
        self::assertSame(MatchReportData::NO_PLAYER, $data->lineup['Z']);
        self::assertSame(
            [$this->fixture->home[0]->id->toRfc4122(), $this->fixture->home[1]->id->toRfc4122()],
            $data->doublesPair(\App\Domain\Match\Side::Home),
        );
        self::assertSame(['11:9', '11:9', '11:3', null, null], $data->games[1]->sets());
        self::assertSame('walkover_home', $data->games[3]->outcome);
        self::assertSame(['lineup.C'], $result->uncertain, 'Only what Claude was unsure about');
        self::assertSame([], $result->warnings, 'Totals 25:13 / 7:3 and the header match');
    }

    #[Test]
    public function neverTrustsUnknownIdsOrInvalidScores(): void
    {
        $result = $this->map(ScoresheetReadings::example(
            $this->fixture->home,
            $this->fixture->away,
            games: [
                2 => new GameReading(['11:9', '11:9'], '', GameReading::PLAYED, true),
                4 => new GameReading(['11:9'], '', GameReading::WALKOVER_AWAY, true),
            ],
            lineup: [
                'A' => new PlayerReading(
                    PlayerReading::PLAYER,
                    '01999999-0000-7000-8000-000000000000',
                    'Fremder',
                    true,
                ),
                'X' => new PlayerReading(
                    PlayerReading::PLAYER,
                    $this->fixture->home[2]->id->toRfc4122(),
                    'Heim3',
                    true,
                ),
                'Y' => new PlayerReading(PlayerReading::UNKNOWN, null, 'Gastspieler', true),
            ],
        ));

        self::assertSame(MatchReportData::UNKNOWN_PLAYER, $result->data->lineup['A'], 'An id from no roster');
        self::assertSame(
            MatchReportData::UNKNOWN_PLAYER,
            $result->data->lineup['X'],
            'A home player for the away team',
        );
        self::assertSame(MatchReportData::UNKNOWN_PLAYER, $result->data->lineup['Y']);
        self::assertContains('lineup.A', $result->uncertain);
        self::assertContains('lineup.X', $result->uncertain);
        self::assertContains('lineup.Y', $result->uncertain, 'An unknown player always needs a look');
        self::assertContains('games.2', $result->uncertain, 'Unfinished game');
        self::assertSame([null, null, null, null, null], $result->data->games[4]->sets(), 'No sets with a walkover');
        self::assertSame('walkover_away', $result->data->games[4]->outcome);
    }

    #[Test]
    public function checksTheWrittenTotalsAndTheHeader(): void
    {
        $result = $this->map(ScoresheetReadings::example($this->fixture->home, $this->fixture->away, sheet: [
            'totals' => ['sets' => '24:13', 'points' => '7:3'],
            'sheet' => ['homeTeam' => 'Heim1', 'awayTeam' => 'Andere Bank 3', 'category' => 'A', 'date' => '14.9.27'],
        ]));

        self::assertSame(
            [
                'Auf dem Blatt steht «Andere Bank 3», erwartet war «Gast 1». Gehört das Foto zu diesem Spiel?',
                'Das Datum auf dem Blatt (14.09.2027) passt nicht zum Spieldatum (07.09.2027).',
                'Das Endresultat auf dem Blatt (24:13 / 7:3) stimmt nicht mit den erkannten Spielen (25:13 / 7:3) überein – bitte alle Spiele prüfen.',
            ],
            array_map(static fn(TranslatableMessage $warning): string => $warning->trans(
                self::translator(),
            ), $result->warnings),
            '"Heim1" is accepted for "Heim 1"',
        );
        self::assertCount(11, $result->uncertain, 'All ten games plus C');
    }

    private function map(\App\Domain\Scoresheet\ScoresheetReading $reading): \App\Form\Match\ScoresheetPrefillResult
    {
        $choices = self::getContainer()->get(MatchPlayerChoices::class);
        \assert($choices instanceof MatchPlayerChoices, description: 'player choices service');

        return ScoresheetPrefill::map($this->fixture->match, $reading, $choices->forMatch($this->fixture->match));
    }

    private static function translator(): \Symfony\Contracts\Translation\TranslatorInterface
    {
        $translator = self::getContainer()->get('translator');
        \assert($translator instanceof \Symfony\Contracts\Translation\TranslatorInterface, description: 'translator');

        return $translator;
    }
}
