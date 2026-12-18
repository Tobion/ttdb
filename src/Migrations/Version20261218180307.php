<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218180307 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tournament groups: who completed the results and the TK\'s last change (SPEC §2.3, 30 minutes to change)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_group ADD entered_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE tournament_group ADD admin_changed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE tournament_group ADD entered_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE tournament_group ADD admin_changed_by_id UUID DEFAULT NULL');
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT tournament_group_entered_by_fk FOREIGN KEY (entered_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT tournament_group_admin_changed_by_fk FOREIGN KEY (admin_changed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql('CREATE INDEX IDX_AC96D4DCC443EDD ON tournament_group (entered_by_id)');
        $this->addSql('CREATE INDEX IDX_AC96D4DC5C480FC7 ON tournament_group (admin_changed_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT tournament_group_entered_by_fk');
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT tournament_group_admin_changed_by_fk');
        $this->addSql('DROP INDEX IDX_AC96D4DCC443EDD');
        $this->addSql('DROP INDEX IDX_AC96D4DC5C480FC7');
        $this->addSql('ALTER TABLE tournament_group DROP entered_at');
        $this->addSql('ALTER TABLE tournament_group DROP admin_changed_at');
        $this->addSql('ALTER TABLE tournament_group DROP entered_by_id');
        $this->addSql('ALTER TABLE tournament_group DROP admin_changed_by_id');
    }
}
