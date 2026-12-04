<?php

declare(strict_types=1);

namespace App\Domain\Authentication;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Stores the login time. Because `lastLoginAt` is part of the login link signature, this also
 * invalidates the used link and every other outstanding link of the user (single use).
 */
#[AsEventListener]
final readonly class RecordLoginListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if (!$user instanceof AppUser) {
            return;
        }

        $user->recordLogin($this->clock->now());
        $this->entityManager->flush();
    }
}
