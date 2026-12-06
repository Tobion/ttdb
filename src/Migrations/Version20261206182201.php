<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206182201 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Editable texts (start page text)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE content_block (id UUID NOT NULL, content_key VARCHAR(30) NOT NULL, body TEXT DEFAULT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68D8C3F03F7BFD5C ON content_block (content_key)');
        $this->addSql('CREATE INDEX IDX_68D8C3F0896DBBDE ON content_block (updated_by_id)');
        $this->addSql(
            'ALTER TABLE content_block ADD CONSTRAINT FK_68D8C3F0896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        // The start page text exists from the start, so the TK only edits it.
        $this->addSql("INSERT INTO content_block (id, content_key) VALUES (uuidv7(), 'home')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE content_block DROP CONSTRAINT FK_68D8C3F0896DBBDE');
        $this->addSql('DROP TABLE content_block');
    }
}
