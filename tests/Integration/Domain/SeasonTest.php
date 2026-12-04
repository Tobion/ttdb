<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Season\CurrentSeason;
use App\Domain\Season\NoCurrentSeason;
use App\Domain\Season\SeasonResolver;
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
    public function resolvesCurrentOrRequestedSeason(): void
    {
        $previous = SeasonFactory::new()->forYear(2026)->create();
        $current = SeasonFactory::new()->forYear(2027)->current()->create();
        $resolver = self::resolver();

        self::assertSame($current, $resolver->current());
        self::assertSame($current, $resolver->resolve(null));
        self::assertSame($previous, $resolver->resolve('2026-27'));
        self::assertNull($resolver->resolve('1999-00'));
    }

    #[Test]
    public function failsWithoutCurrentSeason(): void
    {
        SeasonFactory::createOne();

        $this->expectException(NoCurrentSeason::class);

        self::resolver()->resolve(null);
    }

    #[Test]
    public function switchesCurrentSeason(): void
    {
        $previous = SeasonFactory::new()->forYear(2026)->current()->create();
        $next = SeasonFactory::new()->forYear(2027)->create();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        new CurrentSeason(self::repository(), $entityManager)->switchTo($next);

        self::assertFalse($previous->current);
        self::assertTrue($next->current);
        self::assertSame($next, self::resolver()->current());
    }

    #[Test]
    public function databaseAllowsOnlyOneCurrentSeason(): void
    {
        SeasonFactory::new()->current()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        SeasonFactory::new()->current()->create();
    }

    private static function resolver(): SeasonResolver
    {
        return new SeasonResolver(self::repository());
    }

    private static function repository(): SeasonRepository
    {
        $repository = self::getContainer()->get(SeasonRepository::class);
        self::assertInstanceOf(SeasonRepository::class, $repository);

        return $repository;
    }
}
