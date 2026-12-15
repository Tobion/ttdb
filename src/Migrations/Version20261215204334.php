<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Result reminders (SPEC §2.2, PLAN M19): when the reminder for a match's or tournament group's date was sent.
 */
final class Version20261215204334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Result reminder sent at, on matches and tournament groups';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE team_match ADD reminder_sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE tournament_group ADD reminder_sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE team_match DROP reminder_sent_at');
        $this->addSql('ALTER TABLE tournament_group DROP reminder_sent_at');
    }
}
