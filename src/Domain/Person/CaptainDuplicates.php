<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\Person;
use App\Entity\Team;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds persons entered twice – same first name, last name and e-mail (case and surrounding spaces ignored, no
 * e-mail on both counts as the same) – where exactly one of them is a player and another is not a player but
 * captain of teams, and replaces that captain by the player's person. The duplicate is deleted afterwards when
 * nothing refers to it any more ({@see PersonDeletion}); one with a login account stays.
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
            $players = array_values(array_filter($group, static fn(array $row): bool => $row['is_player']));

            if (1 !== count($players)) {
                continue;
            }

            $player = $this->person($players[0]['id']);

            foreach ($group as $row) {
                if ($row['is_player']) {
                    continue;
                }

                $duplicate = $this->person($row['id']);
                $teams = $this->entityManager->getRepository(Team::class)->findBy(['captain' => $duplicate]);

                if ([] === $teams) {
                    continue;
                }

                $duplicates[] = new CaptainDuplicate(
                    $player,
                    $duplicate,
                    array_values($teams),
                    null !== $this->deletion->uses($duplicate)->account,
                );
            }
        }

        return $duplicates;
    }

    /**
     * Makes the player's person captain of the duplicate's teams; deletes the duplicate if nothing refers to it
     * any more.
     *
     * @return bool whether the duplicate was deleted
     */
    public function resolve(CaptainDuplicate $case): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($case): bool {
            foreach ($case->teams as $team) {
                $team->changeContact($case->player, $team->venue);
            }

            $this->entityManager->flush();

            if (!$this->deletion->uses($case->duplicate)->none()) {
                return false;
            }

            $this->deletion->delete($case->duplicate);

            return true;
        });
    }

    private function person(string $id): Person
    {
        $person = $this->entityManager->find(Person::class, $id);
        \assert($person instanceof Person, description: 'person found by id');

        return $person;
    }
}
