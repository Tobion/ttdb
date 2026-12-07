<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207094214 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'League schedule drafts: publication per group, round of generated matches';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE match_group ADD schedule_published_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE team_match ADD schedule_round SMALLINT DEFAULT NULL');
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT team_match_schedule_round_check CHECK (schedule_round >= 1)',
        );
        // Groups with (hand-entered) matches stay public.
        $this->addSql(
            'UPDATE match_group SET schedule_published_at = NOW() WHERE EXISTS (SELECT 1 FROM team_match m WHERE m.group_id = match_group.id)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE match_group DROP schedule_published_at');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT team_match_schedule_round_check');
        $this->addSql('ALTER TABLE team_match DROP schedule_round');
    }
}
