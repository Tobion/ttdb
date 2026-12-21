<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Person\CaptainDuplicate;
use App\Domain\Person\CaptainDuplicates;
use App\Entity\Team;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One-off clean-up after the legacy import: persons entered twice (same name and e-mail) where one is the player
 * and the other only captain of teams. Lists the cases; after confirmation the player's person becomes captain of
 * those teams and the duplicate is deleted (one with a login account stays and is listed).
 */
#[AsCommand(
    name: 'app:person:merge-captain-duplicates',
    description: 'Replace duplicate persons used only as captain by the same person used as player',
)]
final readonly class MergeCaptainDuplicatesCommand
{
    public function __construct(
        private CaptainDuplicates $duplicates,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] MergeCaptainDuplicatesInput $input): int
    {
        $cases = $this->duplicates->find();

        if ([] === $cases) {
            $io->success('No duplicate persons used only as captain.');

            return Command::SUCCESS;
        }

        $io->table(
            ['Name', 'E-mail', 'Player person', 'Duplicate (captain)', 'Captain of', 'Duplicate has account'],
            array_map(static fn(CaptainDuplicate $case): array => [
                $case->player->fullName,
                $case->player->email ?? '–',
                $case->player->id->toRfc4122(),
                $case->duplicate->id->toRfc4122(),
                implode(', ', array_map(static fn(Team $team): string => sprintf(
                    '%s (%s)',
                    $team->name,
                    $team->competition->season->label,
                ), $case->teams)),
                $case->duplicateHasAccount ? 'yes – kept' : 'no',
            ], $cases),
        );

        if ($input->dryRun) {
            $io->note(sprintf('%d duplicates (dry run, nothing changed).', count($cases)));

            return Command::SUCCESS;
        }

        if (!$io->confirm(
            sprintf('Make the player\'s person captain of these teams and delete the %d duplicates?', count($cases)),
            default: false,
        )) {
            $io->note('Nothing changed.');

            return Command::SUCCESS;
        }

        $kept = [];

        foreach ($cases as $case) {
            if ($this->duplicates->resolve($case)) {
                continue;
            }

            $kept[] = sprintf('%s (%s)', $case->duplicate->fullName, $case->duplicate->id->toRfc4122());
        }

        if ([] !== $kept) {
            $io->warning(array_merge(
                ['Captain replaced, but these duplicates are still in use (e.g. a login account) and were kept:'],
                $kept,
            ));
        }

        $io->success(sprintf(
            '%d captain duplicates replaced, %d deleted.',
            count($cases),
            count($cases) - count($kept),
        ));

        return Command::SUCCESS;
    }
}
