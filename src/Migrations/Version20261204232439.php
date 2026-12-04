<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204232439 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Competitions: categories, groups, teams with players, matches with lineup, games, players and sets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE category (id UUID NOT NULL, code VARCHAR(5) NOT NULL, name VARCHAR(50) NOT NULL, sort SMALLINT NOT NULL, competition_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX category_competition_code ON category (competition_id, code)');
        $this->addSql('CREATE INDEX IDX_64C19C17B39D312 ON category (competition_id)');
        $this->addSql(
            'CREATE TABLE competition (id UUID NOT NULL, type VARCHAR(10) NOT NULL, name VARCHAR(100) NOT NULL, format VARCHAR(20) NOT NULL, first_half_from DATE DEFAULT NULL, first_half_to DATE DEFAULT NULL, second_half_from DATE DEFAULT NULL, second_half_to DATE DEFAULT NULL, season_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX IDX_B50A2CB14EC001D1 ON competition (season_id)');
        $this->addSql(
            'CREATE TABLE game (id UUID NOT NULL, number SMALLINT NOT NULL, type VARCHAR(10) NOT NULL, label VARCHAR(10) NOT NULL, status VARCHAR(20) NOT NULL, home_sets SMALLINT NOT NULL, away_sets SMALLINT NOT NULL, match_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX game_match_number ON game (match_id, number)');
        $this->addSql('CREATE INDEX IDX_232B318C2ABEACD6 ON game (match_id)');
        $this->addSql(
            'CREATE TABLE game_player (id UUID NOT NULL, side VARCHAR(4) NOT NULL, slot SMALLINT NOT NULL, game_id UUID NOT NULL, player_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX game_player_player_idx ON game_player (player_id)');
        $this->addSql('CREATE UNIQUE INDEX game_player_slot ON game_player (game_id, side, slot)');
        $this->addSql('CREATE INDEX IDX_E52CD7ADE48FD905 ON game_player (game_id)');
        $this->addSql(
            'CREATE TABLE game_set (id UUID NOT NULL, number SMALLINT NOT NULL, home_points SMALLINT NOT NULL, away_points SMALLINT NOT NULL, game_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX game_set_number ON game_set (game_id, number)');
        $this->addSql('CREATE INDEX IDX_FD4E3619E48FD905 ON game_set (game_id)');
        $this->addSql(
            'CREATE TABLE match_group (id UUID NOT NULL, code VARCHAR(10) NOT NULL, rule_set VARCHAR(20) NOT NULL, category_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX match_group_category_code ON match_group (category_id, code)');
        $this->addSql('CREATE INDEX IDX_D3AA3B6412469DE2 ON match_group (category_id)');
        $this->addSql(
            'CREATE TABLE match_lineup (id UUID NOT NULL, side VARCHAR(4) NOT NULL, position VARCHAR(1) NOT NULL, match_id UUID NOT NULL, player_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX match_lineup_position ON match_lineup (match_id, side, position)');
        $this->addSql('CREATE INDEX IDX_6C11F7CB2ABEACD6 ON match_lineup (match_id)');
        $this->addSql('CREATE INDEX IDX_6C11F7CB99E6F5DF ON match_lineup (player_id)');
        $this->addSql(
            'CREATE TABLE match_schedule_change (id UUID NOT NULL, old_scheduled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, new_scheduled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, changed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, match_id UUID NOT NULL, changed_by_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX match_schedule_change_match_idx ON match_schedule_change (match_id)');
        $this->addSql('CREATE INDEX IDX_7A975F5A828AD0A0 ON match_schedule_change (changed_by_id)');
        $this->addSql(
            'CREATE TABLE team (id UUID NOT NULL, number SMALLINT NOT NULL, slug VARCHAR(70) NOT NULL, seed SMALLINT DEFAULT NULL, withdrawn_at DATE DEFAULT NULL, competition_id UUID NOT NULL, club_id UUID NOT NULL, category_id UUID DEFAULT NULL, group_id UUID DEFAULT NULL, captain_id UUID DEFAULT NULL, venue_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX team_competition_slug ON team (competition_id, slug)');
        $this->addSql('CREATE UNIQUE INDEX team_competition_club_number ON team (competition_id, club_id, number)');
        $this->addSql('CREATE INDEX IDX_C4E0A61F7B39D312 ON team (competition_id)');
        $this->addSql('CREATE INDEX IDX_C4E0A61F61190A32 ON team (club_id)');
        $this->addSql('CREATE INDEX IDX_C4E0A61F12469DE2 ON team (category_id)');
        $this->addSql('CREATE INDEX IDX_C4E0A61FFE54D947 ON team (group_id)');
        $this->addSql('CREATE INDEX IDX_C4E0A61F3346729B ON team (captain_id)');
        $this->addSql('CREATE INDEX IDX_C4E0A61F40A73EBA ON team (venue_id)');
        $this->addSql(
            'CREATE TABLE team_match (id UUID NOT NULL, cup_round SMALLINT DEFAULT NULL, bracket_slot SMALLINT DEFAULT NULL, scheduled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, status VARCHAR(20) NOT NULL, forfeit VARCHAR(10) DEFAULT NULL, home_games SMALLINT DEFAULT NULL, away_games SMALLINT DEFAULT NULL, started_at TIME(0) WITHOUT TIME ZONE DEFAULT NULL, ended_at TIME(0) WITHOUT TIME ZONE DEFAULT NULL, remarks TEXT DEFAULT NULL, public_note VARCHAR(255) DEFAULT NULL, entered_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, admin_changed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, competition_id UUID NOT NULL, group_id UUID DEFAULT NULL, home_team_id UUID DEFAULT NULL, away_team_id UUID DEFAULT NULL, venue_id UUID DEFAULT NULL, entered_by_id UUID DEFAULT NULL, admin_changed_by_id UUID DEFAULT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE INDEX team_match_scheduled_idx ON team_match (scheduled_at)');
        $this->addSql('CREATE INDEX IDX_BD5D8C457B39D312 ON team_match (competition_id)');
        $this->addSql('CREATE INDEX IDX_BD5D8C45FE54D947 ON team_match (group_id)');
        $this->addSql('CREATE INDEX IDX_BD5D8C459C4C13F6 ON team_match (home_team_id)');
        $this->addSql('CREATE INDEX IDX_BD5D8C4545185D02 ON team_match (away_team_id)');
        $this->addSql('CREATE INDEX IDX_BD5D8C4540A73EBA ON team_match (venue_id)');
        $this->addSql('CREATE INDEX IDX_BD5D8C45C443EDD ON team_match (entered_by_id)');
        $this->addSql('CREATE INDEX IDX_BD5D8C455C480FC7 ON team_match (admin_changed_by_id)');
        $this->addSql(
            'CREATE TABLE team_player (id UUID NOT NULL, sort SMALLINT NOT NULL, team_id UUID NOT NULL, player_id UUID NOT NULL, PRIMARY KEY (id))',
        );
        $this->addSql('CREATE UNIQUE INDEX team_player_team_player ON team_player (team_id, player_id)');
        $this->addSql('CREATE INDEX IDX_EE023DBC296CD8AE ON team_player (team_id)');
        $this->addSql('CREATE INDEX IDX_EE023DBC99E6F5DF ON team_player (player_id)');
        $this->addSql(
            'ALTER TABLE category ADD CONSTRAINT FK_64C19C17B39D312 FOREIGN KEY (competition_id) REFERENCES competition (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE competition ADD CONSTRAINT FK_B50A2CB14EC001D1 FOREIGN KEY (season_id) REFERENCES season (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE game ADD CONSTRAINT FK_232B318C2ABEACD6 FOREIGN KEY (match_id) REFERENCES team_match (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE game_player ADD CONSTRAINT FK_E52CD7ADE48FD905 FOREIGN KEY (game_id) REFERENCES game (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE game_player ADD CONSTRAINT FK_E52CD7AD99E6F5DF FOREIGN KEY (player_id) REFERENCES player (id)',
        );
        $this->addSql(
            'ALTER TABLE game_set ADD CONSTRAINT FK_FD4E3619E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE match_group ADD CONSTRAINT FK_D3AA3B6412469DE2 FOREIGN KEY (category_id) REFERENCES category (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE match_lineup ADD CONSTRAINT FK_6C11F7CB2ABEACD6 FOREIGN KEY (match_id) REFERENCES team_match (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE match_lineup ADD CONSTRAINT FK_6C11F7CB99E6F5DF FOREIGN KEY (player_id) REFERENCES player (id)',
        );
        $this->addSql(
            'ALTER TABLE match_schedule_change ADD CONSTRAINT FK_7A975F5A2ABEACD6 FOREIGN KEY (match_id) REFERENCES team_match (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE match_schedule_change ADD CONSTRAINT FK_7A975F5A828AD0A0 FOREIGN KEY (changed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team ADD CONSTRAINT FK_C4E0A61F7B39D312 FOREIGN KEY (competition_id) REFERENCES competition (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team ADD CONSTRAINT FK_C4E0A61F61190A32 FOREIGN KEY (club_id) REFERENCES club (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team ADD CONSTRAINT FK_C4E0A61F12469DE2 FOREIGN KEY (category_id) REFERENCES category (id)',
        );
        $this->addSql(
            'ALTER TABLE team ADD CONSTRAINT FK_C4E0A61FFE54D947 FOREIGN KEY (group_id) REFERENCES match_group (id)',
        );
        $this->addSql(
            'ALTER TABLE team ADD CONSTRAINT FK_C4E0A61F3346729B FOREIGN KEY (captain_id) REFERENCES person (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team ADD CONSTRAINT FK_C4E0A61F40A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C457B39D312 FOREIGN KEY (competition_id) REFERENCES competition (id) NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C45FE54D947 FOREIGN KEY (group_id) REFERENCES match_group (id)',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C459C4C13F6 FOREIGN KEY (home_team_id) REFERENCES team (id)',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C4545185D02 FOREIGN KEY (away_team_id) REFERENCES team (id)',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C4540A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C45C443EDD FOREIGN KEY (entered_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT FK_BD5D8C455C480FC7 FOREIGN KEY (admin_changed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team_player ADD CONSTRAINT FK_EE023DBC296CD8AE FOREIGN KEY (team_id) REFERENCES team (id) ON DELETE CASCADE NOT DEFERRABLE',
        );
        $this->addSql(
            'ALTER TABLE team_player ADD CONSTRAINT FK_EE023DBC99E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) NOT DEFERRABLE',
        );
        // Not generated by Doctrine: CHECK constraints for enums and value rules.
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_type_check CHECK (type IN ('league', 'cup'))",
        );
        $this->addSql(
            "ALTER TABLE competition ADD CONSTRAINT competition_format_check CHECK (format IN ('league_3v3', 'cup_2v2'))",
        );
        $this->addSql(
            "ALTER TABLE match_group ADD CONSTRAINT match_group_rule_set_check CHECK (rule_set IN ('firmensport', 'stt'))",
        );
        $this->addSql('ALTER TABLE team ADD CONSTRAINT team_number_check CHECK (number > 0)');
        $this->addSql(
            "ALTER TABLE team_match ADD CONSTRAINT team_match_status_check CHECK (status IN ('scheduled', 'played', 'forfeit', 'postponed', 'cancelled'))",
        );
        $this->addSql(
            "ALTER TABLE team_match ADD CONSTRAINT team_match_forfeit_check CHECK ((status = 'forfeit') = (forfeit IS NOT NULL) AND (forfeit IS NULL OR forfeit IN ('home', 'away', 'both')))",
        );
        $this->addSql(
            'ALTER TABLE team_match ADD CONSTRAINT team_match_teams_check CHECK (home_team_id IS NULL OR away_team_id IS NULL OR home_team_id <> away_team_id)',
        );
        $this->addSql(
            "ALTER TABLE match_lineup ADD CONSTRAINT match_lineup_side_check CHECK (side IN ('home', 'away'))",
        );
        $this->addSql("ALTER TABLE game ADD CONSTRAINT game_type_check CHECK (type IN ('single', 'double'))");
        $this->addSql(
            "ALTER TABLE game ADD CONSTRAINT game_status_check CHECK (status IN ('played', 'walkover', 'not_played'))",
        );
        $this->addSql('ALTER TABLE game ADD CONSTRAINT game_sets_check CHECK (home_sets >= 0 AND away_sets >= 0)');
        $this->addSql("ALTER TABLE game_player ADD CONSTRAINT game_player_side_check CHECK (side IN ('home', 'away'))");
        $this->addSql('ALTER TABLE game_player ADD CONSTRAINT game_player_slot_check CHECK (slot IN (1, 2))');
        $this->addSql(
            'ALTER TABLE game_set ADD CONSTRAINT game_set_points_check CHECK (home_points >= 0 AND away_points >= 0)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category DROP CONSTRAINT FK_64C19C17B39D312');
        $this->addSql('ALTER TABLE competition DROP CONSTRAINT FK_B50A2CB14EC001D1');
        $this->addSql('ALTER TABLE game DROP CONSTRAINT FK_232B318C2ABEACD6');
        $this->addSql('ALTER TABLE game_player DROP CONSTRAINT FK_E52CD7ADE48FD905');
        $this->addSql('ALTER TABLE game_player DROP CONSTRAINT FK_E52CD7AD99E6F5DF');
        $this->addSql('ALTER TABLE game_set DROP CONSTRAINT FK_FD4E3619E48FD905');
        $this->addSql('ALTER TABLE match_group DROP CONSTRAINT FK_D3AA3B6412469DE2');
        $this->addSql('ALTER TABLE match_lineup DROP CONSTRAINT FK_6C11F7CB2ABEACD6');
        $this->addSql('ALTER TABLE match_lineup DROP CONSTRAINT FK_6C11F7CB99E6F5DF');
        $this->addSql('ALTER TABLE match_schedule_change DROP CONSTRAINT FK_7A975F5A2ABEACD6');
        $this->addSql('ALTER TABLE match_schedule_change DROP CONSTRAINT FK_7A975F5A828AD0A0');
        $this->addSql('ALTER TABLE team DROP CONSTRAINT FK_C4E0A61F7B39D312');
        $this->addSql('ALTER TABLE team DROP CONSTRAINT FK_C4E0A61F61190A32');
        $this->addSql('ALTER TABLE team DROP CONSTRAINT FK_C4E0A61F12469DE2');
        $this->addSql('ALTER TABLE team DROP CONSTRAINT FK_C4E0A61FFE54D947');
        $this->addSql('ALTER TABLE team DROP CONSTRAINT FK_C4E0A61F3346729B');
        $this->addSql('ALTER TABLE team DROP CONSTRAINT FK_C4E0A61F40A73EBA');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C457B39D312');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C45FE54D947');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C459C4C13F6');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C4545185D02');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C4540A73EBA');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C45C443EDD');
        $this->addSql('ALTER TABLE team_match DROP CONSTRAINT FK_BD5D8C455C480FC7');
        $this->addSql('ALTER TABLE team_player DROP CONSTRAINT FK_EE023DBC296CD8AE');
        $this->addSql('ALTER TABLE team_player DROP CONSTRAINT FK_EE023DBC99E6F5DF');
        $this->addSql('DROP TABLE category');
        $this->addSql('DROP TABLE competition');
        $this->addSql('DROP TABLE game');
        $this->addSql('DROP TABLE game_player');
        $this->addSql('DROP TABLE game_set');
        $this->addSql('DROP TABLE match_group');
        $this->addSql('DROP TABLE match_lineup');
        $this->addSql('DROP TABLE match_schedule_change');
        $this->addSql('DROP TABLE team');
        $this->addSql('DROP TABLE team_match');
        $this->addSql('DROP TABLE team_player');
    }
}
