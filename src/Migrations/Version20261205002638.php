<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205002638 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Categories and groups: a name (displayed label) instead of a code, no uniqueness';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX category_competition_code');
        $this->addSql('ALTER TABLE category DROP code');
        $this->addSql('DROP INDEX match_group_category_code');
        // Existing groups get their code as name ("A1" → "Gruppe A1") before the column becomes NOT NULL.
        $this->addSql('ALTER TABLE match_group ADD name VARCHAR(50) DEFAULT NULL');
        $this->addSql("UPDATE match_group SET name = 'Gruppe ' || code");
        $this->addSql('ALTER TABLE match_group ALTER name SET NOT NULL');
        $this->addSql('ALTER TABLE match_group DROP code');
    }

    public function down(Schema $schema): void
    {
        // Codes are derived from the names ("Kategorie A" → "A", "Gruppe A1" → "A1").
        $this->addSql('ALTER TABLE category ADD code VARCHAR(5) DEFAULT NULL');
        $this->addSql("UPDATE category SET code = left(regexp_replace(name, '^Kategorie ', ''), 5)");
        $this->addSql('ALTER TABLE category ALTER code SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX category_competition_code ON category (competition_id, code)');
        $this->addSql('ALTER TABLE match_group ADD code VARCHAR(10) DEFAULT NULL');
        $this->addSql("UPDATE match_group SET code = left(regexp_replace(name, '^Gruppe ', ''), 10)");
        $this->addSql('ALTER TABLE match_group ALTER code SET NOT NULL');
        $this->addSql('ALTER TABLE match_group DROP name');
        $this->addSql('CREATE UNIQUE INDEX match_group_category_code ON match_group (category_id, code)');
    }
}
