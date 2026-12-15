<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Reminder\PendingResult;
use App\Domain\Reminder\ResultReminder;
use App\Entity\Person;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sends the result reminders (SPEC §2.2) – daily at 09:00 on production by the systemd timer
 * docker/systemd/ttdb-reminders.timer. Never on the test instance: its data is a copy of production's.
 */
#[AsCommand(name: 'app:reminders:send', description: 'Remind the home teams and group leaders of missing results')]
final readonly class SendRemindersCommand
{
    public function __construct(
        private ResultReminder $reminder,
        #[Autowire(env: 'bool:TEST_SITE')]
        private bool $testSite,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] SendRemindersInput $input): int
    {
        if ($this->testSite) {
            $io->error('Not on the test instance (TEST_SITE=1): reminders are sent by production only.');

            return Command::FAILURE;
        }

        $reminders = $input->dryRun ? $this->reminder->due() : $this->reminder->send();

        if ([] === $reminders) {
            $io->success('No reminders due.');

            return Command::SUCCESS;
        }

        $io->table(['Reminder', 'To'], array_map(static fn(PendingResult $reminder): array => [
            $reminder->subject(),
            [] === $reminder->recipients
                ? '(no e-mail address)'
                : implode(', ', array_map(
                    static fn(Person $person): string => (string) $person->email,
                    $reminder->recipients,
                )),
        ], $reminders));
        $io->success(sprintf(
            $input->dryRun ? '%d reminders due (dry run, nothing sent).' : '%d reminders sent.',
            count($reminders),
        ));

        return Command::SUCCESS;
    }
}
