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
 * One-off clean-up after the legacy import: persons entered twice (same name and e-mail), once for the player and
 * once only as captain of teams. The captain's record has the contact data and is kept: after confirmation the
 * player (with the player record's login account and captaincies) moves to it and the player's record is deleted.
 * Cases that need a decision (two login accounts, several captain records) are listed and left alone.
 */
#[AsCommand(
    name: 'app:person:merge-captain-duplicates',
    description: 'Merge duplicate persons: the player moves to the record used as captain (with the contact data)',
)]
final readonly class MergeCaptainDuplicatesCommand
{
    public function __construct(
        private CaptainDuplicates $duplicates,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] MergeCaptainDuplicatesInput $input): int
    {
        $all = $this->duplicates->find();
        $cases = array_values(array_filter($all, static fn(CaptainDuplicate $case): bool => null === $case->problem));
        $problems = array_values(array_filter(
            $all,
            static fn(CaptainDuplicate $case): bool => null !== $case->problem,
        ));

        if ([] === $all) {
            $io->success('No duplicate persons of a player used only as captain.');

            return Command::SUCCESS;
        }

        if ([] !== $problems) {
            $io->section('Left alone (needs a decision)');
            $io->table(['Name', 'E-mail', 'Player record', 'Problem'], array_map(
                static fn(CaptainDuplicate $case): array => [
                    $case->removed->fullName,
                    $case->removed->email ?? '–',
                    $case->removed->id->toRfc4122(),
                    $case->problem,
                ],
                $problems,
            ));
        }

        if ([] === $cases) {
            $io->success('Nothing to merge.');

            return Command::SUCCESS;
        }

        $io->section('To merge: the player moves to the captain record, the player record is deleted');
        $io->table(
            ['Name', 'E-mail', 'Licence', 'Kept (captain)', 'Deleted (player)', 'Captain of', 'Login account moves'],
            array_map(static fn(CaptainDuplicate $case): array => [
                $case->kept->fullName,
                $case->kept->email ?? '–',
                $case->player->licenceNumber ?? '–',
                $case->kept->id->toRfc4122(),
                $case->removed->id->toRfc4122(),
                implode(', ', array_map(static fn(Team $team): string => sprintf(
                    '%s (%s)',
                    $team->name,
                    $team->competition->season->label,
                ), $case->teams)),
                $case->movingAccount->email ?? '–',
            ], $cases),
        );

        if ($input->dryRun) {
            $io->note(sprintf('%d duplicates to merge (dry run, nothing changed).', count($cases)));

            return Command::SUCCESS;
        }

        if (!$io->confirm(sprintf('Merge these %d duplicates?', count($cases)), default: false)) {
            $io->note('Nothing changed.');

            return Command::SUCCESS;
        }

        foreach ($cases as $case) {
            $this->duplicates->merge($case);
        }

        $io->success(sprintf('%d duplicates merged.', count($cases)));

        return Command::SUCCESS;
    }
}
