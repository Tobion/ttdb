<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206202805 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Search: unaccent/pg_trgm, search_normalize() and trigram indexes on person and club names';
    }

    public function up(Schema $schema): void
    {
        // Trusted extensions (PostgreSQL 13+): the database owner may create them.
        $this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        // Lowercase, without accents, hyphens as spaces ("Meier-Müller" → "meier muller"). IMMUTABLE so it can
        // be indexed: the dictionary is named explicitly (unaccent(text) alone is only STABLE).
        $this->addSql(<<<'SQL'
            CREATE FUNCTION search_normalize(text) RETURNS text
                LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
                RETURN lower(public.unaccent('public.unaccent'::regdictionary, translate($1, '-', ' ')))
            SQL);
        $this->addSql(
            "CREATE INDEX person_search_idx ON person USING gin (search_normalize(first_name || ' ' || last_name) gin_trgm_ops)",
        );
        $this->addSql(
            "CREATE INDEX club_search_idx ON club USING gin (search_normalize(name || ' ' || short_name) gin_trgm_ops)",
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX club_search_idx');
        $this->addSql('DROP INDEX person_search_idx');
        $this->addSql('DROP FUNCTION search_normalize(text)');
    }
}
