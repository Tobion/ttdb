<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\LegacyImportKey;
use App\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Merges a duplicate person record into the one that is kept and deletes it: its player, login account and
 * captaincies move to the kept record, the kept record's empty fields are filled from it, and its legacy import keys
 * are pointed to the kept record (a later import finds that one).
 */
final readonly class PersonMerger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PersonDeletion $deletion,
    ) {}

    public function merge(Person $kept, Person $removed): void
    {
        $this->entityManager->wrapInTransaction(function () use ($kept, $removed): void {
            $uses = $this->deletion->uses($removed);
            $keptUses = $this->deletion->uses($kept);

            if (null !== $uses->player && null !== $keptUses->player) {
                throw new \LogicException('Both records have a player: merge the players first.');
            }

            if (null !== $uses->account && null !== $keptUses->account) {
                throw new \LogicException('Both records have a login account.');
            }

            $uses->player?->moveTo($kept);
            $uses->account?->moveTo($kept);

            foreach ($uses->captainOf as $team) {
                $team->changeContact($kept, $team->venue);
            }

            self::moveLegacyKeys($this->entityManager, $removed->id, $kept->id);
            $this->entityManager->flush();
            // Deleted before its data is taken over: an e-mail address can't be stored with two persons. So load it now,
            // it may be a lazy object.
            $this->entityManager->initializeObject($removed);
            $this->deletion->delete($removed);
            $kept->completeFrom($removed);
            $this->entityManager->flush();
        });
    }

    /**
     * Points the legacy import keys of one record (person or player) to another.
     */
    public static function moveLegacyKeys(EntityManagerInterface $entityManager, Uuid $from, Uuid $to): void
    {
        $entityManager
            ->createQueryBuilder()
            ->update(LegacyImportKey::class, 'k')
            ->set('k.entityId', ':to')
            ->where('k.entityId = :from')
            ->setParameter('to', $to, 'uuid')
            ->setParameter('from', $from, 'uuid')
            ->getQuery()
            ->execute();
    }
}
