<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Rating\RatingImpossible;
use App\Domain\Rating\SeasonRatingClosing;
use App\Entity\Season;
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

        if ($until->areRatingsFrozen()) {
            $io->note(sprintf('%s is already closed.', $until->name));

            return Command::SUCCESS;
        }

        while (
            null !== ($season = $this->seasons->findOldestWithOpenRatings())
            && $season->startsOn <= $until->startsOn
        ) {
            try {
                $classified = $input->freezeOnly ? $this->freeze($season) : $this->closing->close($season, null);
            } catch (RatingImpossible $exception) {
                $io->error(sprintf('%s: %s', $season->name, $exception->getMessage()));

                return Command::FAILURE;
            }

            $io->writeln(sprintf('%s closed, %d classification(s) computed.', $season->name, $classified));
        }

        $io->success(sprintf('Closed up to %s.', $until->name));

        return Command::SUCCESS;
    }

    /**
     * @return int no classifications computed
     */
    private function freeze(Season $season): int
    {
        $this->closing->freeze($season);

        return 0;
    }
}
