<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\AppUser;
use App\Entity\Person;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonAndUserTest extends TestCase
{
    #[Test]
    public function providesDisplayNames(): void
    {
        $person = new Person(' Anna ', 'Muster');

        self::assertSame('Anna Muster', $person->fullName);
        self::assertSame('Muster, Anna', $person->sortName);
    }

    #[Test]
    public function normalizesContactData(): void
    {
        $person = new Person('Anna', 'Muster');
        $person->changeContact(email: ' Anna.Muster@Example.COM ', phoneMobile: '  ', phoneBusiness: '044 123 45 67');

        self::assertSame('anna.muster@example.com', $person->email);
        self::assertNull($person->phoneMobile);
        self::assertSame('044 123 45 67', $person->phoneBusiness);
    }

    #[Test]
    public function requiresNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Person('Anna', ' ');
    }

    #[Test]
    public function userEmailIsLowercasedAndValidated(): void
    {
        $user = new AppUser(new Person('Anna', 'Muster'), 'Anna@Example.com');

        self::assertSame('anna@example.com', $user->email);
        self::assertFalse($user->tk);

        $this->expectException(\InvalidArgumentException::class);
        $user->changeEmail('not-an-email');
    }
}
