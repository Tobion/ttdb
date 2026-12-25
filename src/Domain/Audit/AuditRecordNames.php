<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Entity\AppUser;
use App\Entity\Category;
use App\Entity\Classification;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\CupRound;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\GameSet;
use App\Entity\MatchGroup;
use App\Entity\MatchLineup;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TeamPlayer;
use App\Entity\Venue;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Names of records for the audit log, per entity type and in one query per type: "Heim 1 – Gast 1, 07.09.2027"
 * for a match, "Partie 3 · …" for its games, a person's name for players and classifications. Types without a
 * name (e.g. Elo ranges) and deleted records are missing from the result.
 */
final readonly class AuditRecordNames
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @param list<string> $ids
     *
     * @return array<string, string> id => name
     */
    public function names(string $class, array $ids): array
    {
        return match ($class) {
            TeamMatch::class => $this->matchNames($ids),
            Game::class => $this->gameNames($ids),
            GameSet::class => $this->gameSetNames($ids),
            GamePlayer::class => $this->gamePlayerNames($ids),
            MatchLineup::class => $this->lineupNames($ids),
            Player::class => $this->map(
                $this->fetch(Player::class, $ids, 'JOIN e.person p', 'e, p'),
                static fn(Player $player): string => $player->person->fullName,
            ),
            Person::class => $this->map(
                $this->fetch(Person::class, $ids),
                static fn(Person $person): string => $person->fullName,
            ),
            Classification::class => $this->map(
                $this->fetch(Classification::class, $ids, 'JOIN e.player pl JOIN pl.person p', 'e, pl, p'),
                static fn(Classification $classification): string => $classification->player->person->fullName,
            ),
            PlayerRegistration::class => $this->map(
                $this->fetch(
                    PlayerRegistration::class,
                    $ids,
                    'JOIN e.player pl JOIN pl.person p JOIN e.season s JOIN s.region r',
                    'e, pl, p, s, r',
                ),
                fn(PlayerRegistration $registration): string => $this->translator->trans(
                    'audit.label.registration',
                    ['%person%' => $registration->player->person->fullName, '%season%' => $registration->season->label],
                    'admin',
                ),
            ),
            TeamPlayer::class => $this->map(
                $this->fetch(
                    TeamPlayer::class,
                    $ids,
                    'JOIN e.player pl JOIN pl.person p JOIN e.team t JOIN t.club c JOIN t.competition co',
                    'e, pl, p, t, c, co',
                ),
                fn(TeamPlayer $teamPlayer): string => $this->translator->trans(
                    'audit.label.team_player',
                    ['%person%' => $teamPlayer->player->person->fullName, '%team%' => $teamPlayer->team->name],
                    'admin',
                ),
            ),
            Team::class => $this->map(
                $this->fetch(Team::class, $ids, 'JOIN e.club c JOIN e.competition co', 'e, c, co'),
                static fn(Team $team): string => $team->name,
            ),
            AppUser::class => $this->map(
                $this->fetch(AppUser::class, $ids, 'JOIN e.person p', 'e, p'),
                static fn(AppUser $user): string => $user->person->fullName,
            ),
            Season::class => $this->map(
                $this->fetch(Season::class, $ids, 'JOIN e.region r', 'e, r'),
                static fn(Season $season): string => $season->label,
            ),
            Club::class => $this->map($this->fetch(Club::class, $ids), static fn(Club $club): string => $club->name),
            Venue::class => $this->map(
                $this->fetch(Venue::class, $ids),
                static fn(Venue $venue): string => $venue->name,
            ),
            Region::class => $this->map(
                $this->fetch(Region::class, $ids),
                static fn(Region $region): string => $region->name,
            ),
            Competition::class => $this->map(
                $this->fetch(Competition::class, $ids),
                static fn(Competition $competition): string => $competition->name,
            ),
            Category::class => $this->map(
                $this->fetch(Category::class, $ids),
                static fn(Category $category): string => $category->name,
            ),
            CupRound::class => $this->map(
                $this->fetch(CupRound::class, $ids, 'JOIN e.category c', 'e, c'),
                fn(CupRound $round): string => $this->translator->trans(
                    'audit.label.cup_round',
                    ['%category%' => $round->category->name, '%round%' => $round->number],
                    'admin',
                ),
            ),
            MatchGroup::class => $this->map(
                $this->fetch(MatchGroup::class, $ids),
                static fn(MatchGroup $group): string => $group->name,
            ),
            default => [],
        };
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function matchNames(array $ids): array
    {
        $matches = $this->fetch(
            TeamMatch::class,
            $ids,
            'LEFT JOIN e.homeTeam h LEFT JOIN h.club hc LEFT JOIN h.competition hco'
            . ' LEFT JOIN e.awayTeam a LEFT JOIN a.club ac LEFT JOIN a.competition aco',
            'e, h, hc, hco, a, ac, aco',
        );

        return $this->map($matches, fn(TeamMatch $match): string => $this->translator->trans(
            null === $match->scheduledAt ? 'audit.label.match_undated' : 'audit.label.match',
            [
                '%home%' => $match->homeTeam->name ?? '?',
                '%away%' => $match->awayTeam->name ?? '?',
                '%date%' => $match->scheduledAt?->format('d.m.Y'),
            ],
            'admin',
        ));
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function gameNames(array $ids): array
    {
        $games = $this->fetch(Game::class, $ids, 'LEFT JOIN e.match m', 'e, m');
        $matchNames = $this->matchNamesOf($games);

        return $this->map($games, fn(Game $game): string => $this->gameName($game, $matchNames));
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function gameSetNames(array $ids): array
    {
        $sets = $this->fetch(GameSet::class, $ids, 'JOIN e.game g LEFT JOIN g.match m', 'e, g, m');
        $matchNames = $this->matchNamesOf(array_map(static fn(GameSet $set): Game => $set->game, $sets));

        return $this->map($sets, fn(GameSet $set): string => $this->translator->trans(
            'audit.label.game_set',
            ['%number%' => $set->number, '%game%' => $this->gameName($set->game, $matchNames)],
            'admin',
        ));
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function gamePlayerNames(array $ids): array
    {
        $players = $this->fetch(GamePlayer::class, $ids, 'JOIN e.game g LEFT JOIN g.match m', 'e, g, m');
        $matchNames = $this->matchNamesOf(array_map(static fn(GamePlayer $player): Game => $player->game, $players));

        return $this->map($players, fn(GamePlayer $player): string => $this->gameName($player->game, $matchNames));
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function lineupNames(array $ids): array
    {
        $lineups = $this->fetch(MatchLineup::class, $ids, 'JOIN e.match m', 'e, m');
        $matchNames = $this->matchNames(array_values(array_unique(array_map(
            static fn(MatchLineup $lineup): string => $lineup->match->id->toRfc4122(),
            $lineups,
        ))));

        return $this->map($lineups, fn(MatchLineup $lineup): string => $this->translator->trans(
            'audit.label.lineup',
            ['%match%' => $matchNames[$lineup->match->id->toRfc4122()] ?? '?'],
            'admin',
        ));
    }

    /**
     * @param list<Game> $games
     *
     * @return array<string, string> match id => name
     */
    private function matchNamesOf(array $games): array
    {
        $matchIds = [];
        foreach ($games as $game) {
            if (null === $game->match) {
                continue;
            }

            $matchIds[] = $game->match->id->toRfc4122();
        }

        return $this->matchNames(array_values(array_unique($matchIds)));
    }

    /**
     * @param array<string, string> $matchNames
     */
    private function gameName(Game $game, array $matchNames): string
    {
        return (
            null === $game->match
                ? $this->translator->trans('audit.label.tournament_game', ['%number%' => $game->number], 'admin')
                : $this->translator->trans(
                    'audit.label.game',
                    [
                        '%number%' => $game->number,
                        '%match%' => $matchNames[$game->match->id->toRfc4122()] ?? '?',
                    ],
                    'admin',
                )
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param list<string> $ids
     *
     * @return list<T>
     */
    private function fetch(string $class, array $ids, string $joins = '', string $select = 'e'): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<T> */
        return $this->entityManager
            ->createQuery(sprintf('SELECT %s FROM %s e %s WHERE e.id IN (:ids)', $select, $class, $joins))
            ->setParameter('ids', $ids, ArrayParameterType::STRING)
            ->getResult();
    }

    /**
     * @template T of object
     *
     * @param list<T> $entities
     * @param \Closure(T): string $name
     *
     * @return array<string, string> id => name
     */
    private function map(array $entities, \Closure $name): array
    {
        $normalizer = new ChangeNormalizer($this->entityManager);
        $names = [];
        foreach ($entities as $entity) {
            $names[$normalizer->entityId($entity)->toRfc4122()] = $name($entity);
        }

        return $names;
    }
}
