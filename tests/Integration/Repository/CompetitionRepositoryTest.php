<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Factory\CompetitionFactory;
use App\Factory\SeasonFactory;
use App\Repository\CompetitionRepository;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CompetitionRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function seasonCompetitionsAreLeagueCupThenTournaments(): void
    {
        $season = SeasonFactory::new()->forYear(2027)->create();
        CompetitionFactory::createOne([
            'season' => $season,
            'type' => CompetitionType::Tournament,
            'name' => 'Ranglistenturnier',
        ]);
        CompetitionFactory::new()->cup()->create(['season' => $season]);
        CompetitionFactory::createOne(['season' => $season]);

        $repository = self::getContainer()->get(CompetitionRepository::class);
        \assert($repository instanceof CompetitionRepository, description: 'competition repository');

        self::assertSame(
            [CompetitionType::League, CompetitionType::Cup, CompetitionType::Tournament],
            array_map(
                static fn(Competition $competition): CompetitionType => $competition->type,
                $repository->findBySeason($season),
            ),
        );
    }
}
