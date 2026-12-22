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
 * e-mail on both counts as the same) – where one record is the player's and one or more others are not a player
 * but captain of teams. Merging keeps one captain record (it has the contact data; the one with a login account,
 * otherwise the first): the player, login accounts and captaincies of the other records move to it, its empty
 * fields are filled from them, the legacy import keys are pointed to it, and the other records are deleted. The player keeps its id, so games,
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
     * Merges the other records (the player's and further captain records) into the kept captain record and deletes
     * them.
     */
    public function merge(CaptainDuplicate $case): void
    {
        if (null !== $case->problem) {
            throw new \LogicException(sprintf('Cannot merge: %s', $case->problem));
        }

        $this->entityManager->wrapInTransaction(function () use ($case): void {
            foreach ($case->removed as $removed) {
                $this->mergeInto($case->kept, $removed);
            }
        });
    }

    private function mergeInto(Person $kept, Person $removed): void
    {
        $uses = $this->deletion->uses($removed);
        $uses->player?->moveTo($kept);
        $uses->account?->moveTo($kept);

        foreach ($uses->captainOf as $team) {
            $team->changeContact($kept, $team->venue);
        }

        $kept->completeFrom($removed);
        $this->entityManager
            ->createQueryBuilder()
            ->update(LegacyImportKey::class, 'k')
            ->set('k.entityId', ':kept')
            ->where('k.entityId = :removed')
            ->setParameter('kept', $kept->id, 'uuid')
            ->setParameter('removed', $removed->id, 'uuid')
            ->getQuery()
            ->execute();
        $this->entityManager->flush();
        $this->deletion->delete($removed);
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

        $playerRecord = $this->person($players[0]['id']);
        $playerUses = $this->deletion->uses($playerRecord);
        $player = $playerUses->player;
        \assert($player instanceof Player, description: 'the player record has a player');
        // Keep the captain record with a login account, if any (otherwise the first one).
        $withAccount = array_values(array_filter(
            $captains,
            static fn(array $captain): bool => null !== $captain[1]->account,
        ));
        [$kept] = $withAccount[0] ?? $captains[0];
        $removed = [$playerRecord];
        $teams = [];
        $accounts = null !== $playerUses->account ? [$playerUses->account] : [];

        foreach ($captains as [$person, $uses]) {
            $teams = [...$teams, ...$uses->captainOf];

            if (null !== $uses->account) {
                $accounts[] = $uses->account;
            }

            if ($person !== $kept) {
                $removed[] = $person;
            }
        }

        $problem = count($accounts) > 1 ? sprintf('%d records have a login account', count($accounts)) : null;
        // At most one account (else it's a problem): it moves unless it is the kept record's.
        $movingAccount = 1 === count($accounts) && $accounts[0]->person !== $kept ? $accounts[0] : null;

        return new CaptainDuplicate($kept, $removed, $player, $teams, $movingAccount, $problem);
    }

    private function person(string $id): Person
    {
        $person = $this->entityManager->find(Person::class, $id);
        \assert($person instanceof Person, description: 'person found by id');

        return $person;
    }
}
