<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218204635 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tournament groups: when a user completed the results; entered_at becomes the first entry (SPEC §2.3)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_group ADD completed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        // Until now entered_at was only set by the save that completed the results.
        $this->addSql('UPDATE tournament_group SET completed_at = entered_at WHERE entered_at IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_group DROP completed_at');
    }
}
