<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Season\CurrentSeason;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Repository\SeasonRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class SeasonTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function slugContainsTheRegion(): void
    {
        $season = SeasonFactory::new()->forYear(2027)->create();

        self::assertSame('zh-2027-28', $season->slug);
        self::assertSame('2027/28', $season->name);
        self::assertSame('Zürich 2027/28', $season->label);
    }

    #[Test]
    public function findsTheCurrentSeasonOfEachRegion(): void
    {
        $bern = RegionFactory::createOne(['name' => 'Region Bern', 'shortName' => 'Bern', 'slug' => 'be']);
        SeasonFactory::new()->forYear(2026)->create();
        $zurich = SeasonFactory::new()->forYear(2027)->current()->create();
        $bernSeason = SeasonFactory::new(['region' => $bern])->forYear(2027)->current()->create();
        $bernOld = SeasonFactory::new(['region' => $bern])->forYear(2026)->create();
        $repository = self::repository();

        self::assertSame($zurich, $repository->findCurrentOf(RegionFactory::zurich()));
        self::assertSame($bernSeason, $repository->findCurrentOf($bern));
        self::assertSame([$bernSeason, $zurich], $repository->findAllCurrent(), 'by region name');
        self::assertNull($repository->findSoleCurrent(), 'several current seasons');
        self::assertSame([$bernSeason, $bernOld], $repository->findOfRegion($bern));
        self::assertSame($bernOld, $repository->findPrevious($bernSeason), 'previous of the same region');
        self::assertNull($repository->findNext($bernSeason));
    }

    #[Test]
    public function soleCurrentSeasonWithOneRegion(): void
    {
        $current = SeasonFactory::new()->forYear(2027)->current()->create();

        self::assertSame($current, self::repository()->findSoleCurrent());
        self::assertSame($current, self::repository()->findNewestCurrent());
    }

    #[Test]
    public function switchesTheCurrentSeasonOfItsRegionOnly(): void
    {
        $bern = RegionFactory::createOne(['slug' => 'be']);
        $previous = SeasonFactory::new()->forYear(2026)->current()->create();
        $next = SeasonFactory::new()->forYear(2027)->create();
        $bernSeason = SeasonFactory::new(['region' => $bern])->forYear(2026)->current()->create();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        new CurrentSeason(self::repository(), $entityManager)->switchTo($next);

        self::assertFalse($previous->current);
        self::assertTrue($next->current);
        self::assertTrue($bernSeason->current, 'the other region keeps its current season');
    }

    #[Test]
    public function databaseAllowsOnlyOneCurrentSeasonPerRegion(): void
    {
        SeasonFactory::new()->current()->create();
        SeasonFactory::new(['region' => RegionFactory::createOne()])->current()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        SeasonFactory::new()->current()->create();
    }

    #[Test]
    public function seasonNameIsUniquePerRegion(): void
    {
        SeasonFactory::new()->forYear(2027)->create();
        $other = SeasonFactory::new(['region' => RegionFactory::createOne(['slug' => 'be'])])->forYear(2027)->create();

        self::assertSame('be-2027-28', $other->slug);

        $this->expectException(UniqueConstraintViolationException::class);

        SeasonFactory::new()->forYear(2027)->create();
    }

    private static function repository(): SeasonRepository
    {
        $repository = self::getContainer()->get(SeasonRepository::class);
        self::assertInstanceOf(SeasonRepository::class, $repository);

        return $repository;
    }
}
