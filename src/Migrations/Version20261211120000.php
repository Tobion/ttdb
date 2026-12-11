<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A published tournament group has a date';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE tournament_group ADD CONSTRAINT tournament_group_published_dated_check CHECK (published_at IS NULL OR scheduled_at IS NOT NULL)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_group DROP CONSTRAINT tournament_group_published_dated_check');
    }
}
