<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206155053 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cup: notes, bracket publication, seed points, category of bracket matches';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE category ADD bracket_published_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE competition ADD notes TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE team ADD seed_points SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE team_match ADD category_id UUID DEFAULT NULL');
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C4512469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'CREATE UNIQUE INDEX team_match_bracket_slot ON team_match (category_id, cup_round, bracket_slot) WHERE category_id IS NOT NULL',
        );
        $this->addSql('CREATE INDEX IDX_BD5D8C4512469DE2 ON team_match (category_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE category DROP bracket_published_at');
        $this->addSql('ALTER TABLE competition DROP notes');
        $this->addSql('ALTER TABLE team DROP seed_points');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C4512469DE2');
        $this->addSql('DROP INDEX team_match_bracket_slot');
        $this->addSql('DROP INDEX IDX_BD5D8C4512469DE2');
        $this->addSql('ALTER TABLE team_match DROP category_id');
    }
}
