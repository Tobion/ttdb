<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206170842 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the start and end time of matches (the report has the date and time played)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE team_match DROP started_at');
        $this->addSql('ALTER TABLE team_match DROP ended_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE team_match ADD started_at TIME(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE team_match ADD ended_at TIME(0) WITHOUT TIME ZONE DEFAULT NULL');
    }
}
