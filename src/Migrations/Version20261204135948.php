<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204135948 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Core data model: seasons, clubs, persons, players, registrations, classifications, venues, users, audit log';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE app_user (id UUID NOT NULL, email VARCHAR(180) NOT NULL, is_tk BOOLEAN NOT NULL, last_login_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, person_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9217BBB47 ON app_user (person_id)');
        $this->addSql(
            'CREATE TABLE audit_log (id UUID NOT NULL, entity_class VARCHAR(100) NOT NULL, entity_id UUID NOT NULL, action VARCHAR(10) NOT NULL, changes JSONB NOT NULL, actor_id UUID DEFAULT NULL, occurred_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX audit_log_entity_idx ON audit_log (entity_class, entity_id)');
        $this->addSql(
            'CREATE TABLE blocked_date (id UUID NOT NULL, date_from DATE NOT NULL, date_to DATE NOT NULL, reason VARCHAR(100) NOT NULL, season_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX IDX_5683F0044EC001D1 ON blocked_date (season_id)');
        $this->addSql(
            'CREATE TABLE classification (id UUID NOT NULL, value SMALLINT NOT NULL, provisional BOOLEAN NOT NULL, valid_from DATE NOT NULL, set_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, player_id UUID NOT NULL, season_id UUID NOT NULL, set_by_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX classification_player_season_idx ON classification (player_id, season_id)');
        $this->addSql('CREATE INDEX IDX_456BD23199E6F5DF ON classification (player_id)');
        $this->addSql('CREATE INDEX IDX_456BD2314EC001D1 ON classification (season_id)');
        $this->addSql('CREATE INDEX IDX_456BD2313E16DC62 ON classification (set_by_id)');
        $this->addSql(
            'CREATE TABLE club (id UUID NOT NULL, number SMALLINT NOT NULL, name VARCHAR(100) NOT NULL, short_name VARCHAR(50) NOT NULL, slug VARCHAR(60) NOT NULL, legacy_id INT DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B8EE387296901F54 ON club (number)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B8EE3872989D9B62 ON club (slug)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B8EE3872184998FC ON club (legacy_id)');
        $this->addSql(
            'CREATE TABLE club_admin (id UUID NOT NULL, user_id UUID NOT NULL, club_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX club_admin_user_club ON club_admin (user_id, club_id)');
        $this->addSql('CREATE INDEX IDX_286027C4A76ED395 ON club_admin (user_id)');
        $this->addSql('CREATE INDEX IDX_286027C461190A32 ON club_admin (club_id)');
        $this->addSql(
            'CREATE TABLE person (id UUID NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(180) DEFAULT NULL, phone_mobile VARCHAR(30) DEFAULT NULL, phone_business VARCHAR(30) DEFAULT NULL, phone_private VARCHAR(30) DEFAULT NULL, company VARCHAR(100) DEFAULT NULL, department VARCHAR(100) DEFAULT NULL, gender VARCHAR(10) DEFAULT NULL, birth_year SMALLINT DEFAULT NULL, address_street VARCHAR(100) DEFAULT NULL, address_zip VARCHAR(10) DEFAULT NULL, address_city VARCHAR(60) DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX person_name_idx ON person (last_name, first_name)');
        $this->addSql(
            'CREATE TABLE player (id UUID NOT NULL, licence_number INT DEFAULT NULL, person_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_98197A6540BE3323 ON player (licence_number)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_98197A65217BBB47 ON player (person_id)');
        $this->addSql(
            'CREATE TABLE player_registration (id UUID NOT NULL, status VARCHAR(20) NOT NULL, registered_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, confirmed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, player_id UUID NOT NULL, season_id UUID NOT NULL, club_id UUID NOT NULL, registered_by_id UUID DEFAULT NULL, confirmed_by_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX player_registration_club_season_idx ON player_registration (club_id, season_id)');
        $this->addSql(
            'CREATE UNIQUE INDEX player_registration_player_season ON player_registration (player_id, season_id)',
        );
        $this->addSql('CREATE INDEX IDX_E295F78599E6F5DF ON player_registration (player_id)');
        $this->addSql('CREATE INDEX IDX_E295F7854EC001D1 ON player_registration (season_id)');
        $this->addSql('CREATE INDEX IDX_E295F78561190A32 ON player_registration (club_id)');
        $this->addSql('CREATE INDEX IDX_E295F78527E92E18 ON player_registration (registered_by_id)');
        $this->addSql('CREATE INDEX IDX_E295F7856F45385D ON player_registration (confirmed_by_id)');
        $this->addSql(
            'CREATE TABLE season (id UUID NOT NULL, name VARCHAR(7) NOT NULL, slug VARCHAR(7) NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL, registration_deadline DATE DEFAULT NULL, late_registration_deadline DATE DEFAULT NULL, substitute_limit SMALLINT NOT NULL, is_current BOOLEAN NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F0E45BA95E237E06 ON season (name)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F0E45BA9989D9B62 ON season (slug)');
        $this->addSql('CREATE UNIQUE INDEX season_single_current ON season (is_current) WHERE is_current');
        $this->addSql(
            'CREATE TABLE venue (id UUID NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(110) NOT NULL, phone VARCHAR(30) DEFAULT NULL, weekday VARCHAR(10) NOT NULL, default_start_time TIME(0) WITHOUT TIME ZONE NOT NULL, opens_at TIME(0) WITHOUT TIME ZONE DEFAULT NULL, closes_at TIME(0) WITHOUT TIME ZONE DEFAULT NULL, max_parallel_matches SMALLINT NOT NULL, active BOOLEAN NOT NULL, address_street VARCHAR(100) DEFAULT NULL, address_zip VARCHAR(10) DEFAULT NULL, address_city VARCHAR(60) DEFAULT NULL, club_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX venue_club_slug ON venue (club_id, slug)');
        $this->addSql('CREATE INDEX IDX_91911B0D61190A32 ON venue (club_id)');
        $this->addSql(
            'ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9217BBB47 FOREIGN KEY (person_id) REFERENCES person (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE blocked_date ADD CONSTRAINT FK_5683F0044EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT FK_456BD23199E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT FK_456BD2314EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT FK_456BD2313E16DC62 FOREIGN KEY (set_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE club_admin ADD CONSTRAINT FK_286027C4A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE club_admin ADD CONSTRAINT FK_286027C461190A32 FOREIGN KEY (club_id) REFERENCES club (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE player ADD CONSTRAINT FK_98197A65217BBB47 FOREIGN KEY (person_id) REFERENCES person (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE player_registration ADD CONSTRAINT FK_E295F78599E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE player_registration ADD CONSTRAINT FK_E295F7854EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE player_registration ADD CONSTRAINT FK_E295F78561190A32 FOREIGN KEY (club_id) REFERENCES club (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE player_registration ADD CONSTRAINT FK_E295F78527E92E18 FOREIGN KEY (registered_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE player_registration ADD CONSTRAINT FK_E295F7856F45385D FOREIGN KEY (confirmed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE venue ADD CONSTRAINT FK_91911B0D61190A32 FOREIGN KEY (club_id) REFERENCES club (id) NOT DEFERRABLE',
        );
        // Not generated by Doctrine: licence numbers (legacy numbers are all below 4500) and CHECK constraints.
        $this->addSql('CREATE SEQUENCE licence_number_seq START WITH 5000');
        $this->addSql(
            "ALTER TABLE audit_log ADD CONSTRAINT audit_log_action_check CHECK (action IN ('create', 'update', 'delete'))",
        );
        $this->addSql('ALTER TABLE blocked_date ADD CONSTRAINT blocked_date_period_check CHECK (date_to >= date_from)');
        $this->addSql(
            'ALTER TABLE classification ADD CONSTRAINT classification_value_check CHECK (value BETWEEN 1 AND 20)',
        );
        $this->addSql('ALTER TABLE club ADD CONSTRAINT club_number_check CHECK (number > 0)');
        $this->addSql("ALTER TABLE person ADD CONSTRAINT person_gender_check CHECK (gender IN ('female', 'male'))");
        $this->addSql(
            "ALTER TABLE player_registration ADD CONSTRAINT player_registration_status_check CHECK (status IN ('pending', 'confirmed'))",
        );
        $this->addSql('ALTER TABLE season ADD CONSTRAINT season_period_check CHECK (ends_on > starts_on)');
        $this->addSql('ALTER TABLE season ADD CONSTRAINT season_substitute_limit_check CHECK (substitute_limit >= 0)');
        $this->addSql(
            "ALTER TABLE venue ADD CONSTRAINT venue_weekday_check CHECK (weekday IN ('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'))",
        );
        $this->addSql(
            'ALTER TABLE venue ADD CONSTRAINT venue_max_parallel_matches_check CHECK (max_parallel_matches >= 1)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9217BBB47');
        $this->addSql('ALTER TABLE blocked_date DROP CONSTRAINT FK_5683F0044EC001D1');
        $this->addSql('ALTER TABLE classification DROP CONSTRAINT FK_456BD23199E6F5DF');
        $this->addSql('ALTER TABLE classification DROP CONSTRAINT FK_456BD2314EC001D1');
        $this->addSql('ALTER TABLE classification DROP CONSTRAINT FK_456BD2313E16DC62');
        $this->addSql('ALTER TABLE club_admin DROP CONSTRAINT FK_286027C4A76ED395');
        $this->addSql('ALTER TABLE club_admin DROP CONSTRAINT FK_286027C461190A32');
        $this->addSql('ALTER TABLE player DROP CONSTRAINT FK_98197A65217BBB47');
        $this->addSql('ALTER TABLE player_registration DROP CONSTRAINT FK_E295F78599E6F5DF');
        $this->addSql('ALTER TABLE player_registration DROP CONSTRAINT FK_E295F7854EC001D1');
        $this->addSql('ALTER TABLE player_registration DROP CONSTRAINT FK_E295F78561190A32');
        $this->addSql('ALTER TABLE player_registration DROP CONSTRAINT FK_E295F78527E92E18');
        $this->addSql('ALTER TABLE player_registration DROP CONSTRAINT FK_E295F7856F45385D');
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT FK_91911B0D61190A32');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE audit_log');
        $this->addSql('DROP TABLE blocked_date');
        $this->addSql('DROP TABLE classification');
        $this->addSql('DROP TABLE club');
        $this->addSql('DROP TABLE club_admin');
        $this->addSql('DROP TABLE person');
        $this->addSql('DROP TABLE player');
        $this->addSql('DROP TABLE player_registration');
        $this->addSql('DROP TABLE season');
        $this->addSql('DROP TABLE venue');
        $this->addSql('DROP SEQUENCE licence_number_seq');
    }
}
