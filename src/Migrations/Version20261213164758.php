<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213164758 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Team prefix of a league (e.g. "S" for Bern\'s seniors)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE competition ADD team_prefix VARCHAR(5) DEFAULT NULL');
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_team_prefix_check CHECK (team_prefix ~ '^[A-Z]{1,5}$')",
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE competition DROP team_prefix');
    }
}
