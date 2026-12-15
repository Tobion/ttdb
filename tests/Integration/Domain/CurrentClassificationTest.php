<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Player\CurrentClassification;
use App\Entity\Player;
use App\Entity\Season;
use App\Factory\ClassificationFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The newest decision applies from its "valid from" day on (SPEC §2.5).
 */
final class CurrentClassificationTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function laterDecisionReplacesSeasonClassificationEvenIfValidEarlier(): void
    {
        // Reported case: season 2027/28 has not started yet; the TK changed 2 → 12 "valid from 01.12.2026".
        self::mockTime('2026-12-04 15:30');
        [$player, $season] = self::playerAndSeason(2027);
        self::classify($player, $season, 2, validFrom: '2027-08-01', setAt: '2026-12-04 14:48');
        self::classify($player, $season, 12, validFrom: '2026-12-01', setAt: '2026-12-04 15:10');

        self::assertSame(12, self::current($player, $season));

        self::mockTime('2027-09-01');
        self::assertSame(12, self::current($player, $season), 'The older decision must not come back.');
    }

    #[Test]
    public function plannedChangeAppliesOnlyFromItsDate(): void
    {
        [$player, $season] = self::playerAndSeason(2027);
        self::classify($player, $season, 5, validFrom: '2027-08-01', setAt: '2027-07-01');
        self::classify($player, $season, 7, validFrom: '2028-01-01', setAt: '2027-10-01');

        self::mockTime('2027-12-31 20:00');
        self::assertSame(5, self::current($player, $season));

        self::mockTime('2028-01-01 08:00');
        self::assertSame(7, self::current($player, $season));
    }

    #[Test]
    public function pastSeasonShowsFinalClassification(): void
    {
        [$player, $season] = self::playerAndSeason(2026);
        self::classify($player, $season, 5, validFrom: '2026-08-01', setAt: '2026-07-01');
        self::classify($player, $season, 6, validFrom: '2027-02-01', setAt: '2027-01-20');

        self::mockTime('2028-03-01');

        self::assertSame(6, self::current($player, $season));
    }

    #[Test]
    public function nothingAppliesBeforeFirstValidDay(): void
    {
        [$player, $season] = self::playerAndSeason(2027);
        self::classify($player, $season, 5, validFrom: '2027-10-01', setAt: '2027-07-01');

        self::mockTime('2027-09-01');

        self::assertNull(self::service()->of($player, $season));
    }

    #[Test]
    public function theHistoryIsGlobalAcrossSeasonsAndRegions(): void
    {
        // Classified in Zürich 2026/27, registered in Bern 2027/28 without a new entry: the Zürich one applies.
        [$player, $zurich] = self::playerAndSeason(2026);
        $bern = SeasonFactory::new(['region' => RegionFactory::createOne(['slug' => 'be'])])->forYear(2027)->create();
        PlayerRegistrationFactory::createOne(['player' => $player, 'season' => $bern]);
        self::classify($player, $zurich, 9, validFrom: '2026-08-01', setAt: '2026-07-01');

        self::mockTime('2027-10-01');

        self::assertSame(9, self::current($player, $bern));
        self::assertSame(9, self::service()->ofSeason($bern)[$player->id->toRfc4122()]->value ?? null);
        self::assertSame(9, self::service()->ofPlayers([$player], $bern)[$player->id->toRfc4122()]->value ?? null);
    }

    /**
     * @return array{Player, Season}
     */
    private static function playerAndSeason(int $startYear): array
    {
        return [PlayerFactory::createOne(), SeasonFactory::new()->forYear($startYear)->create()];
    }

    private static function classify(Player $player, Season $season, int $value, string $validFrom, string $setAt): void
    {
        ClassificationFactory::createOne([
            'player' => $player,
            'season' => $season,
            'value' => $value,
            'validFrom' => new \DateTimeImmutable($validFrom),
            'setAt' => new \DateTimeImmutable($setAt),
        ]);
    }

    private static function current(Player $player, Season $season): ?int
    {
        return self::service()->of($player, $season)?->value;
    }

    private static function service(): CurrentClassification
    {
        $service = self::getContainer()->get(CurrentClassification::class);
        self::assertInstanceOf(CurrentClassification::class, $service);

        return $service;
    }
}
