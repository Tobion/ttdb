<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211122953 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Elo ratings: ranges per season, rating history, frozen starting ratings, reset flag (SPEC §2.5)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE elo_range (id UUID NOT NULL, classification SMALLINT NOT NULL, min_elo INT DEFAULT NULL, starting_elo INT NOT NULL, season_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX elo_range_season_classification ON elo_range (season_id, classification)');
        $this->addSql('CREATE INDEX IDX_A23A4ECB4EC001D1 ON elo_range (season_id)');
        $this->addSql(
            'CREATE TABLE rating_day (id UUID NOT NULL, day DATE NOT NULL, games SMALLINT NOT NULL, wins SMALLINT NOT NULL, rating_before INT NOT NULL, rating INT NOT NULL, reset BOOLEAN NOT NULL, player_id UUID NOT NULL, season_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX rating_day_season_idx ON rating_day (season_id)');
        $this->addSql('CREATE UNIQUE INDEX rating_day_player_day ON rating_day (player_id, day)');
        $this->addSql('CREATE INDEX IDX_FC79146999E6F5DF ON rating_day (player_id)');
        $this->addSql(
            'CREATE TABLE starting_rating (id UUID NOT NULL, rating INT NOT NULL, season_id UUID NOT NULL, player_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX starting_rating_season_player ON starting_rating (season_id, player_id)');
        $this->addSql('CREATE INDEX IDX_B975705C4EC001D1 ON starting_rating (season_id)');
        $this->addSql('CREATE INDEX IDX_B975705C99E6F5DF ON starting_rating (player_id)');
        $this->addSql(
            'ALTER TABLE elo_range ADD CONSTRAINT FK_A23A4ECB4EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE rating_day ADD CONSTRAINT FK_FC79146999E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE rating_day ADD CONSTRAINT FK_FC7914694EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE starting_rating ADD CONSTRAINT FK_B975705C4EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE starting_rating ADD CONSTRAINT FK_B975705C99E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql('ALTER TABLE classification ADD resets_rating BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE season ADD ratings_frozen_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        // STT classes D1 (1) to A22 (22)
        $this->addSql('ALTER TABLE classification DROP CONSTRAINT classification_value_check');
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT classification_value_check CHECK (value BETWEEN 1 AND 22)',
        );
        $this->addSql(
            'ALTER TABLE elo_range ADD CONSTRAINT elo_range_check CHECK (classification BETWEEN 1 AND 22 AND (min_elo IS NULL OR starting_elo >= min_elo))',
        );
        $this->addSql(
            'ALTER TABLE rating_day ADD CONSTRAINT rating_day_games_check CHECK (games >= 0 AND wins BETWEEN 0 AND games)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE elo_range DROP CONSTRAINT FK_A23A4ECB4EC001D1');
        $this->addSql('ALTER TABLE rating_day DROP CONSTRAINT FK_FC79146999E6F5DF');
        $this->addSql('ALTER TABLE rating_day DROP CONSTRAINT FK_FC7914694EC001D1');
        $this->addSql('ALTER TABLE starting_rating DROP CONSTRAINT FK_B975705C4EC001D1');
        $this->addSql('ALTER TABLE starting_rating DROP CONSTRAINT FK_B975705C99E6F5DF');
        $this->addSql('DROP TABLE elo_range');
        $this->addSql('DROP TABLE rating_day');
        $this->addSql('DROP TABLE starting_rating');
        $this->addSql('ALTER TABLE classification DROP resets_rating');
        $this->addSql('ALTER TABLE classification DROP CONSTRAINT classification_value_check');
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT classification_value_check CHECK (value BETWEEN 1 AND 20)',
        );
        $this->addSql('ALTER TABLE season DROP ratings_frozen_at');
    }
}
