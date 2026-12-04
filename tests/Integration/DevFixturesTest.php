<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Player\RegistrationStatus;
use App\Factory\ClubFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Story\AppStory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Keeps the development fixtures (`bin/console foundry:load-fixtures main`) working.
 */
final class DevFixturesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function loadsDevelopmentData(): void
    {
        AppStory::load();

        self::assertSame(10, ClubFactory::repository()->count());
        self::assertSame(140, PlayerFactory::repository()->count());
        self::assertSame(280, PlayerRegistrationFactory::repository()->count([
            'status' => RegistrationStatus::Confirmed,
        ]));
        self::assertSame(0, PlayerFactory::repository()->count(['licenceNumber' => null]));
        self::assertSame('2027-28', SeasonFactory::repository()->findOneBy(['current' => true])?->slug);
    }
}
