<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\AppUser;
use App\Entity\LegacyImportKey;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deletes a person nothing refers to any more, e.g. a duplicate created by the legacy import. A player (with
 * registrations and games), a login account or a team captaincy keeps the person: the database would refuse the
 * first two, and a captaincy would be cleared silently (ON DELETE SET NULL). The audit log keeps the deleted
 * data; the person's legacy import keys go with it (a later import creates a new person for that number).
 */
final readonly class PersonDeletion
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function uses(Person $person): PersonUses
    {
        /** @var list<Team> $captainOf */
        $captainOf = $this->entityManager
            ->createQueryBuilder()
            ->select('t', 'competition', 'season', 'club')
            ->from(Team::class, 't')
            ->join('t.competition', 'competition')
            ->join('competition.season', 'season')
            ->join('t.club', 'club')
            ->where('t.captain = :person')
            ->setParameter('person', $person)
            ->orderBy('season.startsOn', 'DESC')
            ->addOrderBy('club.shortName')
            ->addOrderBy('t.number')
            ->getQuery()
            ->getResult();

        return new PersonUses(
            $this->entityManager->getRepository(Player::class)->findOneBy(['person' => $person]),
            $this->entityManager->getRepository(AppUser::class)->findOneBy(['person' => $person]),
            $captainOf,
        );
    }

    /**
     * @throws PersonInUse
     */
    public function delete(Person $person): void
    {
        $uses = $this->uses($person);

        if (!$uses->none()) {
            throw new PersonInUse($person, $uses);
        }

        $this->entityManager->wrapInTransaction(function () use ($person): void {
            $this->entityManager
                ->createQueryBuilder()
                ->delete(LegacyImportKey::class, 'k')
                ->where('k.entityId = :id')
                ->setParameter('id', $person->id, 'uuid')
                ->getQuery()
                ->execute();
            $this->entityManager->remove($person);
            $this->entityManager->flush();
        });
    }
}
