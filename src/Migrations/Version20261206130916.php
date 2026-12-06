<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206130916 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the club number (the legacy id remains, optional)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_b8ee387296901f54');
        $this->addSql('ALTER TABLE club DROP number');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE club ADD number SMALLINT NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_b8ee387296901f54 ON club (number)');
    }
}
