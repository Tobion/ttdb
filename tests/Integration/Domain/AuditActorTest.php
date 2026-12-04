<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Entity\AppUser;
use App\Entity\AuditLog;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuditActorTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function recordsLoggedInUserAsActor(): void
    {
        $user = AppUserFactory::createOne();
        $club = ClubFactory::createOne();
        $tokenStorage = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $club->rename('TTC Neu', 'Neu');
        self::entityManager()->flush();

        $log = self::entityManager()
            ->getRepository(AuditLog::class)
            ->findOneBy(['entityId' => $club->id], ['id' => 'DESC']);
        self::assertNotNull($log);
        self::assertEquals($user->id, $log->actorId);
    }

    #[Test]
    public function doesNotAuditLoginTimestamps(): void
    {
        $user = AppUserFactory::createOne();

        $user->recordLogin(new \DateTimeImmutable());
        self::entityManager()->flush();

        $logs = self::entityManager()
            ->getRepository(AuditLog::class)
            ->findBy([
                'entityClass' => AppUser::class,
                'entityId' => $user->id,
            ]);
        self::assertCount(1, $logs, 'Only the creation is logged.');
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
