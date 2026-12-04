<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Entity\AppUser;
use App\Entity\Classification;
use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Repository\ClassificationRepository;
use App\Repository\PlayerRegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Registers players of a club for a season (Meldeliste, WR 27). Registrations are pending until the TK
 * confirms them. Whether the deadline allows registering is checked by the caller
 * ({@see \App\Security\Voter\SeasonVoter}). The caller flushes.
 */
final readonly class PlayerRegistrar
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
        private ClassificationRepository $classifications,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * Registers a player who played before. The last classification is carried over (SPEC §2.5).
     *
     * @throws AlreadyRegistered
     */
    public function registerExisting(Player $player, Club $club, Season $season, ?AppUser $by): PlayerRegistration
    {
        $registration = $this->register($player, $club, $season, $by);

        $hasClassification = [] !== $this->classifications->findBy(['player' => $player, 'season' => $season]);
        $previous = $hasClassification ? null : $this->classifications->findFinalBefore($player, $season);

        if (null !== $previous) {
            $this->entityManager->persist(
                new Classification(
                    $player,
                    $season,
                    $previous->value,
                    $previous->provisional,
                    $season->startsOn,
                    $this->clock->now(),
                    $by,
                ),
            );
        }

        return $registration;
    }

    /**
     * Registers a new player with a provisional classification set by the club (WR 28.2); the licence
     * number is assigned when the TK confirms the registration.
     */
    public function registerNew(
        Person $person,
        int $provisionalClassification,
        Club $club,
        Season $season,
        ?AppUser $by,
    ): PlayerRegistration {
        $player = new Player($person);
        $this->entityManager->persist($person);
        $this->entityManager->persist($player);

        $registration = $this->register($player, $club, $season, $by);
        $this->entityManager->persist(
            new Classification(
                $player,
                $season,
                $provisionalClassification,
                true,
                $season->clampDate($this->clock->now()),
                $this->clock->now(),
                $by,
            ),
        );

        return $registration;
    }

    /**
     * Removes a registration that the TK has not confirmed yet (e.g. entered by mistake).
     */
    public function withdraw(PlayerRegistration $registration): void
    {
        if ($registration->confirmed) {
            throw new \LogicException('Confirmed registrations can only be changed by the TK.');
        }

        $this->entityManager->remove($registration);
    }

    private function register(Player $player, Club $club, Season $season, ?AppUser $by): PlayerRegistration
    {
        $existing = $this->registrations->findFor($player, $season);

        if (null !== $existing) {
            throw new AlreadyRegistered($existing);
        }

        $registration = new PlayerRegistration($player, $season, $club, $this->clock->now(), $by);
        $this->entityManager->persist($registration);

        return $registration;
    }
}
