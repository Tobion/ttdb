<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form\Match;

use App\Entity\TeamMatch;
use App\Form\Match\ScoresheetPrefillResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class ScoresheetPrefillResultTest extends TestCase
{
    #[Test]
    public function ignoresAPrefillStoredByAnOlderVersionOfTheClass(): void
    {
        $match = new \ReflectionClass(TeamMatch::class)->newInstanceWithoutConstructor();
        new \ReflectionProperty(TeamMatch::class, 'id')->setValue($match, Uuid::v7());
        $session = new Session(new MockArraySessionStorage());
        // Like an object unserialized from a session written before "photo" and "userId" existed.
        $session->set(
            ScoresheetPrefillResult::sessionKey($match),
            new \ReflectionClass(ScoresheetPrefillResult::class)->newInstanceWithoutConstructor(),
        );

        self::assertNull(ScoresheetPrefillResult::anyFromSession($session, $match));
        self::assertNull(ScoresheetPrefillResult::fromSession($session, $match, null));
    }
}
