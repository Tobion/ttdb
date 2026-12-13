<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Regions (SPEC §2.9): every existing season and club belongs to the region "zh"; season slugs get its prefix.
 */
final class Version20261213125846 extends AbstractMigration
{
    private const string ZURICH = '019b1810-0000-7000-8000-000000000001';

    public function getDescription(): string
    {
        return 'Regions: seasons and clubs belong to a region (zh)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE region (id UUID NOT NULL, name VARCHAR(100) NOT NULL, short_name VARCHAR(50) NOT NULL, slug VARCHAR(20) NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F62F176989D9B62 ON region (slug)');
        $this->addSql("ALTER TABLE region ADD CONSTRAINT region_slug_check CHECK (slug ~ '^[a-z]{2,20}$')");
        $this->addSql(sprintf(
            "INSERT INTO region (id, name, short_name, slug) VALUES ('%s', 'SFFS Tischtennis Region Zürich', 'Zürich', 'zh')",
            self::ZURICH,
        ));

        $this->addSql('DROP INDEX uniq_b8ee3872184998fc');
        $this->addSql('ALTER TABLE club ADD region_id UUID DEFAULT NULL');
        $this->addSql(sprintf("UPDATE club SET region_id = '%s'", self::ZURICH));
        $this->addSql('ALTER TABLE club ALTER region_id SET NOT NULL');
        $this->addSql(
            'ALTER TABLE club ADD CONSTRAINT FK_B8EE387298260155 FOREIGN KEY (region_id) REFERENCES region (id) NOT DEFERRABLE',
        );
        $this->addSql('CREATE UNIQUE INDEX club_region_legacy_id ON club (region_id, legacy_id)');
        $this->addSql('CREATE INDEX IDX_B8EE387298260155 ON club (region_id)');

        $this->addSql('DROP INDEX uniq_f0e45ba95e237e06');
        $this->addSql('DROP INDEX season_single_current');
        $this->addSql('ALTER TABLE season ADD region_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE season ALTER slug TYPE VARCHAR(30)');
        $this->addSql(sprintf("UPDATE season SET region_id = '%s', slug = 'zh-' || slug", self::ZURICH));
        $this->addSql('ALTER TABLE season ALTER region_id SET NOT NULL');
        $this->addSql(
            'ALTER TABLE season ADD CONSTRAINT FK_F0E45BA998260155 FOREIGN KEY (region_id) REFERENCES region (id) NOT DEFERRABLE',
        );
        $this->addSql('CREATE UNIQUE INDEX season_region_name ON season (region_id, name)');
        $this->addSql('CREATE INDEX IDX_F0E45BA998260155 ON season (region_id)');
        $this->addSql('CREATE UNIQUE INDEX season_single_current ON season (region_id) WHERE is_current');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE club DROP CONSTRAINT FK_B8EE387298260155');
        $this->addSql('DROP INDEX club_region_legacy_id');
        $this->addSql('DROP INDEX IDX_B8EE387298260155');
        $this->addSql('ALTER TABLE club DROP region_id');
        $this->addSql('CREATE UNIQUE INDEX uniq_b8ee3872184998fc ON club (legacy_id)');
        $this->addSql('ALTER TABLE season DROP CONSTRAINT FK_F0E45BA998260155');
        $this->addSql('DROP INDEX season_region_name');
        $this->addSql('DROP INDEX season_single_current');
        $this->addSql('DROP INDEX IDX_F0E45BA998260155');
        $this->addSql('ALTER TABLE season DROP region_id');
        $this->addSql("UPDATE season SET slug = substring(slug from position('-' in slug) + 1)");
        $this->addSql('ALTER TABLE season ALTER slug TYPE VARCHAR(7)');
        $this->addSql('CREATE UNIQUE INDEX uniq_f0e45ba95e237e06 ON season (name)');
        $this->addSql('CREATE UNIQUE INDEX season_single_current ON season (is_current) WHERE is_current');
        $this->addSql('DROP TABLE region');
    }
}
