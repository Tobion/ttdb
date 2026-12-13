<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Rating\ClosingMode;
use App\Domain\Rating\RatingImpossible;
use App\Domain\Rating\SeasonRatingClosing;
use App\Repository\SeasonRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Closes the Elo ratings of the open seasons up to the given one, oldest first (SPEC §2.5). With
 * --freeze-only, e.g. after warming the ratings up over the legacy seasons, no classifications are computed;
 * classifications of past seasons are never changed anyway.
 */
#[AsCommand(name: 'app:rating:close', description: 'Close the Elo ratings of the seasons up to the given one')]
final readonly class RatingCloseCommand
{
    public function __construct(
        private SeasonRepository $seasons,
        private SeasonRatingClosing $closing,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] RatingCloseInput $input): int
    {
        $until = $this->seasons->findOneBySlug($input->until);

        if (null === $until) {
            $io->error(sprintf('There is no season "%s".', $input->until));

            return Command::FAILURE;
        }

        if ($until->areRatingsClosed()) {
            $io->note(sprintf('%s is already closed.', $until->label));

            return Command::SUCCESS;
        }

        // The seasons of the season's region, oldest first (SPEC §2.9).
        while (
            null !== ($season = $this->seasons->findOldestUnclosedOf($until->region))
            && $season->startsOn <= $until->startsOn
        ) {
            try {
                $classified = $this->closing->close(
                    $season,
                    null,
                    $input->freezeOnly ? ClosingMode::FreezeOnly : ClosingMode::ClassifyAndFreeze,
                );
            } catch (RatingImpossible $exception) {
                $io->error(sprintf('%s: %s', $season->label, $exception->getMessage()));

                return Command::FAILURE;
            }

            $io->writeln(sprintf('%s closed, %d classification(s) computed.', $season->label, $classified));
        }

        $io->success(sprintf('Closed up to %s.', $until->label));

        return Command::SUCCESS;
    }
}
