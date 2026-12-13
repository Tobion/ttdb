<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\Category;
use App\Entity\Classification;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TournamentRound;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Removes the seasonal data of an imported legacy season before it is imported again (PLAN M16):
 * competitions with categories, groups, teams, matches, tournament rounds and entries, registrations and the
 * imported classifications (global, SPEC §2.9: recognised as valid from and set at the season's first day, by
 * nobody, for a player registered in the season). Lasting records (clubs, venues, persons, players, accounts) stay. Matches, games, group
 * entries and tournament entries go with their competition (database cascades).
 */
final readonly class SeasonDataRemover
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function remove(Season $season): void
    {
        $competitions = sprintf('SELECT c.id FROM %s c WHERE c.season = :season', Competition::class);
        $categories = sprintf(
            'SELECT cat.id FROM %s cat WHERE cat.competition IN (%s)',
            Category::class,
            $competitions,
        );

        foreach ([
            // Games, lineups and scoresheets go with their match, tournament groups with their round (ON DELETE CASCADE).
            sprintf('DELETE FROM %s m WHERE m.competition IN (%s)', TeamMatch::class, $competitions),
            sprintf('DELETE FROM %s r WHERE r.competition IN (%s)', TournamentRound::class, $competitions),
            sprintf('DELETE FROM %s t WHERE t.competition IN (%s)', Team::class, $competitions),
            sprintf('DELETE FROM %s g WHERE g.category IN (%s)', MatchGroup::class, $categories),
            sprintf('DELETE FROM %s cat WHERE cat.competition IN (%s)', Category::class, $competitions),
            sprintf('DELETE FROM %s c WHERE c.season = :season', Competition::class),
        ] as $dql) {
            $this->entityManager->createQuery($dql)->setParameter('season', $season)->execute();
        }

        // Before the registrations, which tell whose they are.
        $this->entityManager
            ->createQuery(sprintf(
                'DELETE FROM %s c WHERE c.validFrom = :startsOn AND c.setAt = :startsAt AND c.setBy IS NULL'
                . ' AND c.player IN (SELECT IDENTITY(r.player) FROM %s r WHERE r.season = :season)',
                Classification::class,
                PlayerRegistration::class,
            ))
            ->setParameter('startsOn', $season->startsOn, Types::DATE_IMMUTABLE)
            ->setParameter('startsAt', $season->startsOn, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('season', $season)
            ->execute();
        $this->entityManager
            ->createQuery(sprintf('DELETE FROM %s r WHERE r.season = :season', PlayerRegistration::class))
            ->setParameter('season', $season)
            ->execute();

        // Bulk deletes bypass the unit of work.
        $this->entityManager->clear();
    }
}
