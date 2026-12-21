<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\LegacyImportKey;
use App\Entity\Person;
use App\Entity\Player;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds persons entered twice – same first name, last name and e-mail (case and surrounding spaces ignored, no
 * e-mail on both counts as the same) – where one record is the player's and exactly one other is not a player
 * but captain of teams. Merging keeps the captain's record (it has the contact data): the player, the player
 * record's login account and captaincies move to it, its empty fields are filled from the player's record, the
 * legacy import keys are pointed to it, and the player's record is deleted. The player keeps its id, so games,
 * registrations and ratings are untouched.
 */
final readonly class CaptainDuplicates
{
    public function __construct(
        private Connection $connection,
        private EntityManagerInterface $entityManager,
        private PersonDeletion $deletion,
    ) {}

    /**
     * @return list<CaptainDuplicate>
     */
    public function find(): array
    {
        /** @var list<array{id: string, name_key: string, is_player: bool}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH keyed AS (
                SELECT p.id,
                       lower(trim(p.first_name)) || '|' || lower(trim(p.last_name)) || '|'
                           || lower(trim(coalesce(p.email, ''))) AS name_key,
                       p.last_name, p.first_name
                FROM person p
            )
            SELECT k.id, k.name_key, EXISTS (SELECT 1 FROM player pl WHERE pl.person_id = k.id) AS is_player
            FROM keyed k
            WHERE k.name_key IN (SELECT name_key FROM keyed GROUP BY name_key HAVING count(*) > 1)
            ORDER BY lower(k.last_name), lower(k.first_name), k.id
            SQL);

        $groups = [];

        foreach ($rows as $row) {
            $groups[$row['name_key']][] = $row;
        }

        $duplicates = [];

        foreach ($groups as $group) {
            $case = $this->caseOf($group);

            if (null !== $case) {
                $duplicates[] = $case;
            }
        }

        return $duplicates;
    }

    /**
     * Merges the player's record into the captain's record and deletes it.
     */
    public function merge(CaptainDuplicate $case): void
    {
        if (null !== $case->problem) {
            throw new \LogicException(sprintf('Cannot merge: %s', $case->problem));
        }

        $this->entityManager->wrapInTransaction(function () use ($case): void {
            $removedUses = $this->deletion->uses($case->removed);
            $case->player->moveTo($case->kept);
            $removedUses->account?->moveTo($case->kept);

            foreach ($removedUses->captainOf as $team) {
                $team->changeContact($case->kept, $team->venue);
            }

            $case->kept->completeFrom($case->removed);
            $this->entityManager
                ->createQueryBuilder()
                ->update(LegacyImportKey::class, 'k')
                ->set('k.entityId', ':kept')
                ->where('k.entityId = :removed')
                ->setParameter('kept', $case->kept->id, 'uuid')
                ->setParameter('removed', $case->removed->id, 'uuid')
                ->getQuery()
                ->execute();
            $this->entityManager->flush();
            $this->deletion->delete($case->removed);
        });
    }

    /**
     * @param non-empty-list<array{id: string, name_key: string, is_player: bool}> $group
     */
    private function caseOf(array $group): ?CaptainDuplicate
    {
        $players = array_values(array_filter($group, static fn(array $row): bool => $row['is_player']));

        if (1 !== count($players)) {
            return null;
        }

        $captains = [];

        foreach ($group as $row) {
            if ($row['is_player']) {
                continue;
            }

            $person = $this->person($row['id']);
            $uses = $this->deletion->uses($person);

            if ([] !== $uses->captainOf) {
                $captains[] = [$person, $uses];
            }
        }

        if ([] === $captains) {
            return null;
        }

        $removed = $this->person($players[0]['id']);
        $removedUses = $this->deletion->uses($removed);
        [$kept, $keptUses] = $captains[0];
        $player = $removedUses->player;
        \assert($player instanceof Player, description: 'the player record has a player');

        $problem = match (true) {
            count($captains) > 1 => sprintf('%d records used only as captain – which one to keep?', count($captains)),
            null !== $removedUses->account && null !== $keptUses->account => 'both records have a login account',
            default => null,
        };

        return new CaptainDuplicate($kept, $removed, $player, $keptUses->captainOf, $removedUses->account, $problem);
    }

    private function person(string $id): Person
    {
        $person = $this->entityManager->find(Person::class, $id);
        \assert($person instanceof Person, description: 'person found by id');

        return $person;
    }
}
