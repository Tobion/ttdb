<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class DatabaseConnectionTest extends KernelTestCase
{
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
