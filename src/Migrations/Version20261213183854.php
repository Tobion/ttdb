<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Venues without slugs: the club page's anchor and the club admin's edit page go by id.
 */
final class Version20261213183854 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Venues without slugs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX venue_club_slug');
        $this->addSql('ALTER TABLE venue DROP slug');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE venue ADD slug VARCHAR(110) DEFAULT NULL');
        $this->addSql("UPDATE venue SET slug = 'venue-' || id");
        $this->addSql('ALTER TABLE venue ALTER slug SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX venue_club_slug ON venue (club_id, slug)');
    }
}
