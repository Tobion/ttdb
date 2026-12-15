<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Region;
use App\Factory\RegionFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CreateRegionCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function createsARegionOnce(): void
    {
        $tester = self::tester();

        $tester->execute(['slug' => 'be', 'name' => 'SFFS Tischtennis Region Bern', 'short-name' => 'Bern']);
        $tester->assertCommandIsSuccessful();
        $region = RegionFactory::repository()->findOneBy(['slug' => 'be']);
        self::assertInstanceOf(Region::class, $region);
        self::assertSame(['SFFS Tischtennis Region Bern', 'Bern'], [$region->name, $region->shortName]);

        // Again: left as it is.
        $tester->execute(['slug' => 'be', 'name' => 'Anders', 'short-name' => 'Anders']);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('exists already', $tester->getDisplay());
        self::assertSame(1, RegionFactory::repository()->count(['slug' => 'be']));
    }

    #[Test]
    public function rejectsAnInvalidSlug(): void
    {
        $tester = self::tester();

        self::assertSame(Command::FAILURE, $tester->execute([
            'slug' => 'Bern',
            'name' => 'Region Bern',
            'short-name' => 'Bern',
        ]));
        self::assertSame(0, RegionFactory::repository()->count(['slug' => 'Bern']));
    }

    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:region:create'));
    }
}
