<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\LegacyImport;

use App\Domain\LegacyImport\LegacyNames;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LegacyNamesTest extends TestCase
{
    #[Test]
    public function variantsOfANameAreTheSamePerson(): void
    {
        self::assertTrue(LegacyNames::samePerson('Anna', 'Muster', 'Anna', 'Muster-Beispiel'), 'married name');
        self::assertTrue(LegacyNames::samePerson('Jürg', 'Müller', 'Juerg', 'Mueller'), 'umlauts');
        self::assertTrue(LegacyNames::samePerson('Jurg', 'Muller', 'Jürg', 'Müller'), 'umlauts without e');
        self::assertTrue(LegacyNames::samePerson('Anna', 'Muster', 'Muster', 'Anna'), 'swapped');
        self::assertTrue(LegacyNames::samePerson('Hans-Peter', 'Muster', 'Hanspeter', 'Muster'));
    }

    #[Test]
    public function aReusedNumberIsAnotherPerson(): void
    {
        self::assertFalse(LegacyNames::samePerson('Anna', 'Muster', 'Bruno', 'Beispiel'));
    }
}
