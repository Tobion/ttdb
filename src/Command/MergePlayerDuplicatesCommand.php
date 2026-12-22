<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Player\PlayerDuplicate;
use App\Domain\Player\PlayerDuplicates;
use App\Entity\Player;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One-off clean-up after the legacy import: persons registered as several players (same name and e-mail), e.g. with
 * a new licence number in a later season. After confirmation the players are merged into the one with the highest
 * licence number (registrations, games, classifications, …), the duplicate player and person records are deleted
 * and the Elo ratings are rebuilt from the earliest season. Cases that need a decision (no licence number, more than
 * one login account, both players in the same season, team or game) are listed and left alone.
 */
#[AsCommand(
    name: 'app:player:merge-duplicates',
    description: 'Merge duplicate players into the one with the highest licence number and rebuild the ratings',
)]
final readonly class MergePlayerDuplicatesCommand
{
    public function __construct(
        private PlayerDuplicates $duplicates,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] MergePlayerDuplicatesInput $input): int
    {
        $all = $this->duplicates->find();
        $cases = array_values(array_filter($all, static fn(PlayerDuplicate $case): bool => null === $case->problem));
        $problems = array_values(array_filter($all, static fn(PlayerDuplicate $case): bool => null !== $case->problem));

        if ([] === $all) {
            $io->success('No duplicate players.');

            return Command::SUCCESS;
        }

        if ([] !== $problems) {
            $io->section('Left alone (needs a decision)');
            $io->table(['Name', 'E-mail', 'Players (licence: seasons)', 'Problem'], array_map(
                static fn(PlayerDuplicate $case): array => [
                    $case->kept->person->fullName,
                    $case->kept->person->email ?? '–',
                    implode("\n", array_map(static fn(Player $player): string => self::describe($player, $case), [
                        $case->kept,
                        ...$case->removed,
                    ])),
                    $case->problem,
                ],
                $problems,
            ));
        }

        if ([] === $cases) {
            $io->success('Nothing to merge.');

            return Command::SUCCESS;
        }

        $io->section('To merge: into the player with the highest licence number, the others are deleted');
        $io->table(['Name', 'E-mail', 'Kept (licence: seasons)', 'Merged into it (licence: seasons)'], array_map(
            static fn(PlayerDuplicate $case): array => [
                $case->kept->person->fullName,
                $case->kept->person->email ?? '–',
                self::describe($case->kept, $case),
                implode("\n", array_map(static fn(Player $player): string => self::describe(
                    $player,
                    $case,
                ), $case->removed)),
            ],
            $cases,
        ));

        if ($input->dryRun) {
            $io->note(sprintf('%d duplicates to merge (dry run, nothing changed).', count($cases)));

            return Command::SUCCESS;
        }

        $io->warning(
            'Afterwards all Elo ratings are replayed from the earliest season and frozen again: the merged players\' '
            . 'histories include all their games; their opponents\' ratings can change slightly.',
        );

        if (!$io->confirm(sprintf('Merge these %d duplicates?', count($cases)), default: false)) {
            $io->note('Nothing changed.');

            return Command::SUCCESS;
        }

        $this->duplicates->merge($cases);
        $io->success(sprintf('%d duplicates merged, ratings rebuilt.', count($cases)));

        return Command::SUCCESS;
    }

    private static function describe(Player $player, PlayerDuplicate $case): string
    {
        return sprintf(
            '%s: %s',
            $player->licenceNumber ?? 'no licence',
            $case->seasons[$player->id->toRfc4122()] ?? '–',
        );
    }
}
