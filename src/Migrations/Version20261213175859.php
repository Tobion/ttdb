<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Teams without slugs: team pages and feeds by id; the name comes from club, the league's team prefix and number.
 */
final class Version20261213175859 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Teams without slugs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX team_competition_slug');
        $this->addSql('ALTER TABLE team DROP slug');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE team ADD slug VARCHAR(70) DEFAULT NULL');
        $this->addSql("UPDATE team t SET slug = c.slug || '-' || lower(COALESCE(co.team_prefix, '')) || t.number
            FROM club c, competition co WHERE c.id = t.club_id AND co.id = t.competition_id");
        $this->addSql('ALTER TABLE team ALTER slug SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX team_competition_slug ON team (competition_id, slug)');
    }
}
