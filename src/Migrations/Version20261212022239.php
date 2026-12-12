<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212022239 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Promotion and relegation places per league group';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE match_group ADD promotion_places SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE match_group ADD relegation_places SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql(
            'ALTER TABLE match_group ADD CONSTRAINT match_group_zones_check CHECK (promotion_places >= 0 AND relegation_places >= 0)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE match_group DROP promotion_places');
        $this->addSql('ALTER TABLE match_group DROP relegation_places');
    }
}
