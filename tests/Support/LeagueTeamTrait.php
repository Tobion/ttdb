<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Competition\CompetitionType;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Finds a league team by club short name and number – team pages are addressed by id.
 *
 * @require-extends KernelTestCase
 */
trait LeagueTeamTrait
{
    /**
     * The id of the league team, e.g. ("Heim", 1) for "Heim 1".
     */
    private static function leagueTeamId(string $clubShortName, int $number): string
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $team = $entityManager
            ->createQueryBuilder()
            ->select('t')
            ->from(Team::class, 't')
            ->join('t.club', 'c')
            ->join('t.competition', 'co')
            ->andWhere('c.shortName = :club')
            ->andWhere('t.number = :number')
            ->andWhere('co.type = :league')
            ->setParameter('club', $clubShortName)
            ->setParameter('number', $number)
            ->setParameter('league', CompetitionType::League)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        self::assertInstanceOf(Team::class, $team, sprintf('No league team %s %d.', $clubShortName, $number));

        return $team->id->toRfc4122();
    }
}
