<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Person;

use App\Domain\Person\PersonMerger;
use App\Entity\Person;
use App\Factory\PersonFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * An e-mail address belongs to one person only (SPEC §2.1).
 */
#[ResetDatabase]
final class PersonEmailTest extends KernelTestCase
{
    #[Test]
    public function anAddressBelongsToOnePerson(): void
    {
        PersonFactory::new()->withEmail('anna@example.com')->create();

        $this->expectException(UniqueConstraintViolationException::class);
        PersonFactory::new()->withEmail('Anna@Example.com')->create();
    }

    #[Test]
    public function severalPersonsCanHaveNone(): void
    {
        PersonFactory::new()->withEmail(null)->many(2)->create();

        self::assertCount(2, repository(Person::class)->findBy(['email' => null]));
    }

    #[Test]
    public function mergingTakesOverTheAddressOfTheDeletedRecord(): void
    {
        $kept = PersonFactory::new()->withEmail(null)->create();
        $removed = PersonFactory::new()->withEmail('anna@example.com')->create();
        $removedId = $removed->id;

        $merger = self::getContainer()->get(PersonMerger::class);
        self::assertInstanceOf(PersonMerger::class, $merger);
        $merger->merge($kept, $removed);

        self::assertSame('anna@example.com', refresh($kept)->email);
        self::assertNull(repository(Person::class)->find($removedId));
    }
}
