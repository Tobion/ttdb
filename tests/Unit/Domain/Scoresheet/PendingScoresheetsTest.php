<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Scoresheet;

use App\Domain\Scoresheet\PendingScoresheets;
use App\Domain\Scoresheet\ScoresheetStorage;
use App\Entity\AppUser;
use App\Form\Match\ScoresheetPrefillResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class PendingScoresheetsTest extends TestCase
{
    #[Test]
    public function ignoresAPrefillStoredByAnOlderVersionOfTheClass(): void
    {
        $id = Uuid::v7();
        $user = new \ReflectionClass(AppUser::class)->newInstanceWithoutConstructor();
        $session = new Session(new MockArraySessionStorage());
        // Like an object unserialized from a session written before "photo" and "userId" existed.
        $session->set(
            'scoresheet_prefill_' . $id->toRfc4122(),
            new \ReflectionClass(ScoresheetPrefillResult::class)->newInstanceWithoutConstructor(),
        );

        $pending = new PendingScoresheets(new ScoresheetStorage(sys_get_temp_dir() . '/scoresheets-unused'));

        self::assertNull($pending->find($session, $id, ScoresheetPrefillResult::class, $user));
    }
}
