<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\AppUser;
use App\Entity\Classification;
use App\Entity\LegacyImportKey;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Deletes a person nothing refers to any more, e.g. a duplicate created by the legacy import or a wrong registration.
 * A player who took part (games, match line-ups, teams, tournaments), a login account or a team captaincy keeps the
 * person: a captaincy would otherwise be cleared silently (ON DELETE SET NULL). A player with nothing but
 * registrations is deleted along with its registrations and classifications. The audit log keeps the deleted data;
 * the legacy import keys go with them (a later import creates a new person for that number).
 */
final readonly class PersonDeletion
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamRepository $teams,
    ) {}

    public function uses(Person $person): PersonUses
    {
        $player = $this->entityManager->getRepository(Player::class)->findOneBy(['person' => $person]);

        return new PersonUses(
            $player,
            $this->entityManager->getRepository(AppUser::class)->findOneBy(['person' => $person]),
            $this->teams->findCaptainedBy($person),
            null !== $player && $this->tookPart($player),
        );
    }

    /**
     * @throws PersonInUse
     */
    public function delete(Person $person): void
    {
        $uses = $this->uses($person);

        if (!$uses->deletable()) {
            throw new PersonInUse($person, $uses);
        }

        $this->entityManager->wrapInTransaction(function () use ($person, $uses): void {
            if (null !== $uses->player) {
                $this->deletePlayer($uses->player);
            }

            $this->deleteLegacyKeys($person->id);
            $this->entityManager->remove($person);
            $this->entityManager->flush();
        });
    }

    /**
     * Removes a player with nothing but registrations and classifications (one by one, so the audit log keeps them).
     */
    private function deletePlayer(Player $player): void
    {
        foreach ([PlayerRegistration::class, Classification::class] as $class) {
            foreach ($this->entityManager->getRepository($class)->findBy(['player' => $player]) as $entity) {
                $this->entityManager->remove($entity);
            }
        }

        $this->deleteLegacyKeys($player->id);
        $this->entityManager->remove($player);
        $this->entityManager->flush();
    }

    private function deleteLegacyKeys(Uuid $id): void
    {
        $this->entityManager
            ->createQueryBuilder()
            ->delete(LegacyImportKey::class, 'k')
            ->where('k.entityId = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->execute();
    }

    private function tookPart(Player $player): bool
    {
        return false !== $this->entityManager->getConnection()->fetchOne(
            <<<'SQL'
                SELECT 1 FROM game_player WHERE player_id = :player
                UNION ALL SELECT 1 FROM match_lineup WHERE player_id = :player
                UNION ALL SELECT 1 FROM team_player WHERE player_id = :player
                UNION ALL SELECT 1 FROM tournament_entry WHERE player_id = :player
                LIMIT 1
                SQL,
            ['player' => $player->id->toRfc4122()],
        );
    }
}
