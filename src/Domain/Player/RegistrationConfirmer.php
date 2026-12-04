<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Entity\AppUser;
use App\Entity\PlayerRegistration;
use Psr\Clock\ClockInterface;

/**
 * Confirms a pending registration (TK). A player without licence number gets the next free one,
 * which makes them eligible (WR 29.1). The caller flushes.
 */
final readonly class RegistrationConfirmer
{
    public function __construct(
        private LicenceNumberAllocator $licenceNumbers,
        private ClockInterface $clock,
    ) {}

    public function confirm(PlayerRegistration $registration, ?AppUser $confirmedBy = null): void
    {
        $player = $registration->player;

        if (null === $player->licenceNumber) {
            $player->assignLicenceNumber($this->licenceNumbers->next());
        }

        $registration->markConfirmed($this->clock->now(), $confirmedBy);
    }
}
