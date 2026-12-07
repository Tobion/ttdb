<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207213307 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tournaments (SPEC §2.3): rounds, entries, player groups, games of groups, category classification ranges';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE tournament_entry (id UUID NOT NULL, category_assignment VARCHAR(10) NOT NULL, registered_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, competition_id UUID NOT NULL, player_id UUID NOT NULL, category_id UUID DEFAULT NULL, registered_by_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX tournament_entry_player ON tournament_entry (competition_id, player_id)');
        $this->addSql('CREATE INDEX IDX_EA770D697B39D312 ON tournament_entry (competition_id)');
        $this->addSql('CREATE INDEX IDX_EA770D6999E6F5DF ON tournament_entry (player_id)');
        $this->addSql('CREATE INDEX IDX_EA770D6912469DE2 ON tournament_entry (category_id)');
        $this->addSql('CREATE INDEX IDX_EA770D6927E92E18 ON tournament_entry (registered_by_id)');
        $this->addSql(
            'CREATE TABLE tournament_group (id UUID NOT NULL, name VARCHAR(50) NOT NULL, scheduled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, published_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, round_id UUID NOT NULL, category_id UUID NOT NULL, venue_id UUID DEFAULT NULL, leader_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX IDX_AC96D4DCA6005CA0 ON tournament_group (round_id)');
        $this->addSql('CREATE INDEX IDX_AC96D4DC12469DE2 ON tournament_group (category_id)');
        $this->addSql('CREATE INDEX IDX_AC96D4DC40A73EBA ON tournament_group (venue_id)');
        $this->addSql('CREATE INDEX IDX_AC96D4DC73154ED4 ON tournament_group (leader_id)');
        $this->addSql(
            'CREATE TABLE tournament_group_entry (id UUID NOT NULL, status VARCHAR(20) NOT NULL, position SMALLINT NOT NULL, group_id UUID NOT NULL, entry_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql(
            'CREATE UNIQUE INDEX tournament_group_entry_entry ON tournament_group_entry (group_id, entry_id)',
        );
        $this->addSql('CREATE INDEX IDX_F0D96E5DFE54D947 ON tournament_group_entry (group_id)');
        $this->addSql('CREATE INDEX IDX_F0D96E5DBA364942 ON tournament_group_entry (entry_id)');
        $this->addSql(
            'CREATE TABLE tournament_round (id UUID NOT NULL, number SMALLINT NOT NULL, name VARCHAR(50) NOT NULL, week_from DATE NOT NULL, week_to DATE NOT NULL, competition_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX tournament_round_number ON tournament_round (competition_id, number)');
        $this->addSql('CREATE INDEX IDX_4B87A2D7B39D312 ON tournament_round (competition_id)');
        $this->addSql(
            'ALTER TABLE tournament_entry ADD CONSTRAINT FK_EA770D697B39D312 FOREIGN KEY (competition_id) REFERENCES competition (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_entry ADD CONSTRAINT FK_EA770D6999E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_entry ADD CONSTRAINT FK_EA770D6912469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_entry ADD CONSTRAINT FK_EA770D6927E92E18 FOREIGN KEY (registered_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT FK_AC96D4DCA6005CA0 FOREIGN KEY (round_id) REFERENCES tournament_round (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT FK_AC96D4DC12469DE2 FOREIGN KEY (category_id) REFERENCES category (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT FK_AC96D4DC40A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id)',
        );
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT FK_AC96D4DC73154ED4 FOREIGN KEY (leader_id) REFERENCES tournament_entry (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_group_entry ADD CONSTRAINT FK_F0D96E5DFE54D947 FOREIGN KEY (group_id) REFERENCES tournament_group (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_group_entry ADD CONSTRAINT FK_F0D96E5DBA364942 FOREIGN KEY (entry_id) REFERENCES tournament_entry (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE tournament_round ADD CONSTRAINT FK_4B87A2D7B39D312 FOREIGN KEY (competition_id) REFERENCES competition (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql('ALTER TABLE category ADD classification_min SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE category ADD classification_max SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE competition ADD tournament_rule VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE competition ADD registration_deadline DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE game ADD tournament_group_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE game ALTER match_id DROP NOT NULL');
        $this->addSql(
            'ALTER TABLE game ADD CONSTRAINT FK_232B318C1EEA3FA2 FOREIGN KEY (tournament_group_id) REFERENCES tournament_group (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql('CREATE UNIQUE INDEX game_tournament_group_number ON game (tournament_group_id, number)');
        $this->addSql('CREATE INDEX IDX_232B318C1EEA3FA2 ON game (tournament_group_id)');

        // Hand-written checks (enum values, invariants).
        $this->addSql('ALTER TABLE competition DROP CONSTRAINT competition_type_check');
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_type_check CHECK (type IN ('league', 'cup', 'tournament'))",
        );
        $this->addSql('ALTER TABLE competition DROP CONSTRAINT competition_format_check');
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_format_check CHECK (format IN ('league_3v3', 'cup_2v2', 'single'))",
        );
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_tournament_rule_check CHECK ((type = 'tournament') = (tournament_rule IS NOT NULL) AND (tournament_rule IS NULL OR tournament_rule IN ('sffs_ranking')))",
        );
        $this->addSql(
            'ALTER TABLE game ADD CONSTRAINT game_parent_check CHECK ((match_id IS NULL) <> (tournament_group_id IS NULL))',
        );
        $this->addSql(
            'ALTER TABLE category ADD CONSTRAINT category_classification_range_check CHECK ((classification_min IS NOT NULL OR classification_max IS NULL) AND (classification_max IS NULL OR classification_max >= classification_min))',
        );
        $this->addSql(
            "ALTER TABLE tournament_entry ADD CONSTRAINT tournament_entry_category_assignment_check CHECK (category_assignment IN ('automatic', 'manual'))",
        );
        $this->addSql(
            "ALTER TABLE tournament_group_entry ADD CONSTRAINT tournament_group_entry_status_check CHECK (status IN ('played', 'excused', 'disqualified', 'forfeited'))",
        );
        $this->addSql(
            'ALTER TABLE tournament_group_entry ADD CONSTRAINT tournament_group_entry_position_check CHECK (position >= 1)',
        );
        $this->addSql(
            'ALTER TABLE tournament_round ADD CONSTRAINT tournament_round_check CHECK (number >= 1 AND week_to >= week_from)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE competition DROP CONSTRAINT competition_tournament_rule_check');
        $this->addSql('ALTER TABLE game DROP CONSTRAINT game_parent_check');
        $this->addSql('ALTER TABLE category DROP CONSTRAINT category_classification_range_check');
        $this->addSql('ALTER TABLE competition DROP CONSTRAINT competition_type_check');
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_type_check CHECK (type IN ('league', 'cup'))",
        );
        $this->addSql('ALTER TABLE competition DROP CONSTRAINT competition_format_check');
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_format_check CHECK (format IN ('league_3v3', 'cup_2v2'))",
        );
        $this->addSql('ALTER TABLE tournament_entry DROP CONSTRAINT FK_EA770D697B39D312');
        $this->addSql('ALTER TABLE tournament_entry DROP CONSTRAINT FK_EA770D6999E6F5DF');
        $this->addSql('ALTER TABLE tournament_entry DROP CONSTRAINT FK_EA770D6912469DE2');
        $this->addSql('ALTER TABLE tournament_entry DROP CONSTRAINT FK_EA770D6927E92E18');
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT FK_AC96D4DCA6005CA0');
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT FK_AC96D4DC12469DE2');
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT FK_AC96D4DC40A73EBA');
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT FK_AC96D4DC73154ED4');
        $this->addSql('ALTER TABLE tournament_group_entry DROP CONSTRAINT FK_F0D96E5DFE54D947');
        $this->addSql('ALTER TABLE tournament_group_entry DROP CONSTRAINT FK_F0D96E5DBA364942');
        $this->addSql('ALTER TABLE tournament_round DROP CONSTRAINT FK_4B87A2D7B39D312');
        $this->addSql('DROP TABLE tournament_entry');
        $this->addSql('DROP TABLE tournament_group');
        $this->addSql('DROP TABLE tournament_group_entry');
        $this->addSql('DROP TABLE tournament_round');
        $this->addSql('ALTER TABLE category DROP classification_min');
        $this->addSql('ALTER TABLE category DROP classification_max');
        $this->addSql('ALTER TABLE competition DROP tournament_rule');
        $this->addSql('ALTER TABLE competition DROP registration_deadline');
        $this->addSql('ALTER TABLE game DROP CONSTRAINT FK_232B318C1EEA3FA2');
        $this->addSql('DROP INDEX game_tournament_group_number');
        $this->addSql('DROP INDEX IDX_232B318C1EEA3FA2');
        $this->addSql('ALTER TABLE game DROP tournament_group_id');
        $this->addSql('ALTER TABLE game ALTER match_id SET NOT NULL');
    }
}
