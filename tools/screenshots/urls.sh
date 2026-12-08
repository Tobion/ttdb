#!/bin/sh
# Writes the page addresses of the guide screenshots (urls.json) from the dev database: the screens
# that need ids (match, group, category, round) use the dev fixtures' current data.
set -eu
cd "$(dirname "$0")/../.."

q() { docker compose exec -T database psql -U app -d app -tAc "$1" | tr -d '[:space:]'; }

club_admin=club-admin-1@example.com
club=$(q "SELECT c.slug FROM app_user u JOIN club_admin ca ON ca.user_id = u.id JOIN club c ON c.id = ca.club_id WHERE u.email = '$club_admin' LIMIT 1")
season=$(q "SELECT slug FROM season WHERE is_current")
season_id=$(q "SELECT id FROM season WHERE is_current")
open_match=$(q "SELECT m.id FROM team_match m JOIN team t ON t.id IN (m.home_team_id, m.away_team_id) JOIN club c ON c.id = t.club_id WHERE c.slug = '$club' AND m.status = 'scheduled' AND m.group_id IS NOT NULL ORDER BY m.scheduled_at LIMIT 1")
played_match=$(q "SELECT m.id FROM team_match m JOIN game g ON g.match_id = m.id WHERE m.group_id IS NOT NULL GROUP BY m.id ORDER BY count(*) DESC, m.id LIMIT 1")
# Schedule: preferably a generated draft (rounds, conflict markers), otherwise the largest group
group=$(q "SELECT g.id FROM match_group g LEFT JOIN team_match m ON m.group_id = g.id GROUP BY g.id ORDER BY (g.schedule_published_at IS NULL) DESC, count(m.schedule_round) DESC, count(m.id) DESC, g.id LIMIT 1")
cup_category=$(q "SELECT cat.id FROM category cat JOIN competition c ON c.id = cat.competition_id JOIN season s ON s.id = c.season_id WHERE s.is_current AND c.type = 'cup' ORDER BY cat.sort LIMIT 1")
tournament=$(q "SELECT c.id FROM competition c JOIN season s ON s.id = c.season_id WHERE s.is_current AND c.type = 'tournament' LIMIT 1")
round=$(q "SELECT r.id FROM tournament_round r JOIN tournament_group g ON g.round_id = r.id WHERE r.competition_id = '$tournament' GROUP BY r.id, r.number ORDER BY r.number LIMIT 1")
round_category=$(q "SELECT g.category_id FROM tournament_group g JOIN category cat ON cat.id = g.category_id WHERE g.round_id = '$round' ORDER BY cat.sort LIMIT 1")
tournament_group=$(q "SELECT tg.id FROM tournament_group tg JOIN game g ON g.tournament_group_id = tg.id WHERE tg.round_id = '$round' GROUP BY tg.id ORDER BY count(*) DESC, tg.id LIMIT 1")

cat <<JSON
{
    "tk": "tk@example.com",
    "clubAdmin": "$club_admin",
    "club": "$club",
    "season": "$season",
    "seasonId": "$season_id",
    "openMatch": "$open_match",
    "playedMatch": "$played_match",
    "group": "$group",
    "cupCategory": "$cup_category",
    "tournament": "$tournament",
    "round": "$round",
    "roundCategory": "$round_category",
    "tournamentGroup": "$tournament_group"
}
JSON
