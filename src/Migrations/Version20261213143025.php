<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Global classifications and Elo by date (SPEC §2.9): classifications without a season, Elo ranges per season year,
 * frozen ratings per freeze day instead of per season (each closed season becomes a freeze up to its end; its
 * starting ratings were those of the next season), "frozen" seasons become "closed" ones.
 */
final class Version20261213143025 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Global classifications, Elo ranges per season year, rating freezes by day';
    }

    public function up(Schema $schema): void
    {
        // Freezes: one per closed season, up to its last day (season_id only during the migration).
        $this->addSql(
            'CREATE TABLE rating_freeze (id UUID NOT NULL, frozen_on DATE NOT NULL, frozen_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, season_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_69639E9255E64271 ON rating_freeze (frozen_on)');
        $this->addSql(
            'INSERT INTO rating_freeze (id, frozen_on, frozen_at, season_id)
            SELECT uuidv7(), ends_on, ratings_frozen_at, id FROM season WHERE ratings_frozen_at IS NOT NULL',
        );
        $this->addSql('ALTER TABLE season RENAME COLUMN ratings_frozen_at TO ratings_closed_at');

        // Starting ratings of a season: frozen when the season before it (same region) was closed.
        $this->addSql('ALTER TABLE starting_rating DROP CONSTRAINT fk_b975705c4ec001d1');
        $this->addSql('DROP INDEX starting_rating_season_player');
        $this->addSql('DROP INDEX idx_b975705c4ec001d1');
        $this->addSql('ALTER TABLE starting_rating ADD freeze_id UUID DEFAULT NULL');
        $this->addSql('UPDATE starting_rating sr SET freeze_id = f.id
            FROM season n, rating_freeze f
            WHERE n.id = sr.season_id AND f.season_id = (
                SELECT p.id FROM season p
                WHERE p.region_id = n.region_id AND p.starts_on < n.starts_on
                ORDER BY p.starts_on DESC LIMIT 1
            )');
        $this->addSql('DELETE FROM starting_rating WHERE freeze_id IS NULL');
        $this->addSql('ALTER TABLE starting_rating DROP season_id');
        $this->addSql('ALTER TABLE starting_rating ALTER freeze_id SET NOT NULL');
        $this->addSql(
            'ALTER TABLE starting_rating ADD CONSTRAINT FK_B975705C802864BB FOREIGN KEY (freeze_id) REFERENCES rating_freeze (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql('CREATE UNIQUE INDEX starting_rating_freeze_player ON starting_rating (freeze_id, player_id)');
        $this->addSql('CREATE INDEX IDX_B975705C802864BB ON starting_rating (freeze_id)');
        $this->addSql('ALTER TABLE rating_freeze DROP season_id');

        // Elo ranges: the season's start year.
        $this->addSql('ALTER TABLE elo_range DROP CONSTRAINT fk_a23a4ecb4ec001d1');
        $this->addSql('DROP INDEX idx_a23a4ecb4ec001d1');
        $this->addSql('DROP INDEX elo_range_season_classification');
        $this->addSql('ALTER TABLE elo_range ADD start_year SMALLINT DEFAULT NULL');
        $this->addSql(
            'UPDATE elo_range r SET start_year = CAST(substring(s.name, 1, 4) AS SMALLINT) FROM season s WHERE s.id = r.season_id',
        );
        $this->addSql('ALTER TABLE elo_range ALTER start_year SET NOT NULL');
        $this->addSql('ALTER TABLE elo_range DROP season_id');
        $this->addSql('CREATE UNIQUE INDEX elo_range_year_classification ON elo_range (start_year, classification)');

        // Classifications: global, by "valid from".
        $this->addSql('ALTER TABLE classification DROP CONSTRAINT fk_456bd2314ec001d1');
        $this->addSql('DROP INDEX classification_player_season_idx');
        $this->addSql('DROP INDEX idx_456bd2314ec001d1');
        $this->addSql('ALTER TABLE classification DROP season_id');
        $this->addSql('CREATE INDEX classification_player_valid_from_idx ON classification (player_id, valid_from)');
    }

    /**
     * Back to seasons as far as possible: a classification goes to the season of its region "zh" it is valid in
     * (else the latest one starting before), Elo ranges to the "zh" season of their year, starting ratings to the
     * season after the freeze.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX classification_player_valid_from_idx');
        $this->addSql('ALTER TABLE classification ADD season_id UUID DEFAULT NULL');
        $this->addSql("UPDATE classification c SET season_id = (
                SELECT s.id FROM season s JOIN region rg ON rg.id = s.region_id
                WHERE rg.slug = 'zh' AND s.starts_on <= GREATEST(c.valid_from, (SELECT MIN(starts_on) FROM season))
                ORDER BY s.starts_on DESC LIMIT 1
            )");
        $this->addSql('DELETE FROM classification WHERE season_id IS NULL');
        $this->addSql('ALTER TABLE classification ALTER season_id SET NOT NULL');
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT fk_456bd2314ec001d1 FOREIGN KEY (season_id) REFERENCES season (id) NOT DEFERRABLE',
        );
        $this->addSql('CREATE INDEX classification_player_season_idx ON classification (player_id, season_id)');
        $this->addSql('CREATE INDEX idx_456bd2314ec001d1 ON classification (season_id)');

        $this->addSql('DROP INDEX elo_range_year_classification');
        $this->addSql('ALTER TABLE elo_range ADD season_id UUID DEFAULT NULL');
        $this->addSql("UPDATE elo_range r SET season_id = (
                SELECT s.id FROM season s JOIN region rg ON rg.id = s.region_id
                WHERE rg.slug = 'zh' AND substring(s.name, 1, 4) = CAST(r.start_year AS TEXT) LIMIT 1
            )");
        $this->addSql('DELETE FROM elo_range WHERE season_id IS NULL');
        $this->addSql('ALTER TABLE elo_range ALTER season_id SET NOT NULL');
        $this->addSql('ALTER TABLE elo_range DROP start_year');
        $this->addSql(
            'ALTER TABLE elo_range ADD CONSTRAINT fk_a23a4ecb4ec001d1 FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql('CREATE INDEX idx_a23a4ecb4ec001d1 ON elo_range (season_id)');
        $this->addSql('CREATE UNIQUE INDEX elo_range_season_classification ON elo_range (season_id, classification)');

        $this->addSql('ALTER TABLE starting_rating DROP CONSTRAINT FK_B975705C802864BB');
        $this->addSql('DROP INDEX starting_rating_freeze_player');
        $this->addSql('DROP INDEX IDX_B975705C802864BB');
        $this->addSql('ALTER TABLE starting_rating ADD season_id UUID DEFAULT NULL');
        $this->addSql("UPDATE starting_rating sr SET season_id = (
                SELECT s.id FROM season s JOIN region rg ON rg.id = s.region_id, rating_freeze f
                WHERE f.id = sr.freeze_id AND rg.slug = 'zh' AND s.starts_on > f.frozen_on
                ORDER BY s.starts_on LIMIT 1
            )");
        $this->addSql('DELETE FROM starting_rating WHERE season_id IS NULL');
        $this->addSql('ALTER TABLE starting_rating DROP freeze_id');
        $this->addSql('ALTER TABLE starting_rating ALTER season_id SET NOT NULL');
        $this->addSql(
            'ALTER TABLE starting_rating ADD CONSTRAINT fk_b975705c4ec001d1 FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql('CREATE INDEX idx_b975705c4ec001d1 ON starting_rating (season_id)');
        $this->addSql('CREATE UNIQUE INDEX starting_rating_season_player ON starting_rating (season_id, player_id)');

        $this->addSql('ALTER TABLE season RENAME COLUMN ratings_closed_at TO ratings_frozen_at');
        $this->addSql('DROP TABLE rating_freeze');
    }
}
