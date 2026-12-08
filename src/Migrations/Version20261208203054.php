<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208203054 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bookkeeping of the legacy data import (legacy key -> imported record)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE legacy_import_key (id UUID NOT NULL, legacy_key VARCHAR(100) NOT NULL, entity_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B80CFD9D55573495 ON legacy_import_key (legacy_key)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE legacy_import_key');
    }
}
