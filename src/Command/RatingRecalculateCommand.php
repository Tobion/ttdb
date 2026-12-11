<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Rating\RatingRecalculator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Replays the Elo ratings of all open seasons (SPEC §2.5) – normally done after every saved result; this
 * repairs the ratings after a failed recalculation.
 */
#[AsCommand(name: 'app:rating:recalculate', description: 'Recalculate the Elo ratings of the open seasons')]
final readonly class RatingRecalculateCommand
{
    public function __construct(
        private RatingRecalculator $recalculator,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $replay = $this->recalculator->recalculate();
        $io->success(sprintf(
            'Replayed %d season(s): %d rating days.',
            count($replay->endRatings),
            count($replay->days),
        ));

        return Command::SUCCESS;
    }
}
