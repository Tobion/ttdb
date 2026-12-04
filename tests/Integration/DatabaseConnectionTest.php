<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

final class DatabaseConnectionTest extends KernelTestCase
{
    use ResetDatabase;

    #[Test]
    public function connectsToPostgresql(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $version = $connection->fetchOne('SELECT version()');

        self::assertIsString($version);
        self::assertStringStartsWith('PostgreSQL', $version);
    }
}
