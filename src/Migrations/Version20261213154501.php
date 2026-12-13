<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Legacy import keys per region (SPEC §2.9): every region's old app numbered its records on its own; the keys
 * imported so far are those of Zürich. Players are now remembered by licence number per region too: the players
 * imported so far (licence numbers below 5000, the app's sequence starts there) are Zürich's.
 */
final class Version20261213154501 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Legacy import keys prefixed with their region (zh)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE legacy_import_key SET legacy_key = 'zh:' || legacy_key");
        $this->addSql(
            "INSERT INTO legacy_import_key (id, legacy_key, entity_id)
            SELECT uuidv7(), 'zh:player:' || licence_number, id FROM player WHERE licence_number < 5000",
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "DELETE FROM legacy_import_key WHERE legacy_key NOT LIKE 'zh:%' OR legacy_key LIKE 'zh:player:%'",
        );
        $this->addSql('UPDATE legacy_import_key SET legacy_key = substring(legacy_key from 4)');
    }
}
