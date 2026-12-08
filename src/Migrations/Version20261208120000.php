<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Editable privacy statement (shows the default text until the TK saves one)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO content_block (id, content_key) VALUES (uuidv7(), 'privacy')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM content_block WHERE content_key = 'privacy'");
    }
}
