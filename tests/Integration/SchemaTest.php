<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The test database is built by the migrations (Foundry reset mode "auto"); it must match the entity mapping.
 */
final class SchemaTest extends KernelTestCase
{
    use ResetDatabase;

    #[Test]
    public function migrationsMatchEntityMapping(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $validator = new SchemaValidator($entityManager);

        self::assertSame([], $validator->validateMapping());
        // The migrations bookkeeping table is not mapped (the console commands filter it out the same way).
        $differences = array_values(array_filter(
            $validator->getUpdateSchemaList(),
            static fn(string $sql): bool => !str_contains($sql, 'doctrine_migration_versions'),
        ));

        self::assertSame([], $differences, 'Migrations are out of sync with the entity mapping.');
    }
}
