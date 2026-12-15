<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\TestSite\ContactDataScrubber;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Part of the monthly reset of the test instance to production's data (docker/test-reset.sh): removes the
 * persons' contact data from the copy and empties its audit log. Runs only on the test instance (TEST_SITE=1) –
 * never on production.
 */
#[AsCommand(
    name: 'app:test-site:scrub-contact-data',
    description: 'Remove persons\' emails, phones and addresses, empty the audit log (test instance only)',
)]
final readonly class ScrubTestSiteContactDataCommand
{
    public function __construct(
        private ContactDataScrubber $scrubber,
        #[Autowire(env: 'bool:TEST_SITE')]
        private bool $testSite,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        if (!$this->testSite) {
            $io->error('Only on the test instance (TEST_SITE=1): this deletes contact data.');

            return Command::FAILURE;
        }

        $result = $this->scrubber->scrub();
        $io->success(sprintf(
            'Contact data removed from %d persons, %d audit log entries deleted.',
            $result['persons'],
            $result['auditEntries'],
        ));

        return Command::SUCCESS;
    }
}
