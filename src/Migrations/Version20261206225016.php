<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206225016 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Editable text for the contact page';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO content_block (id, content_key) VALUES (uuidv7(), 'contact')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM content_block WHERE content_key = 'contact'");
    }
}
