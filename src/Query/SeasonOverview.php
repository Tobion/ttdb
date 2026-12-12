<?php

declare(strict_types=1);

namespace App\Query;

/**
 * Key figures of a season for its overview page (see {@see SeasonOverviewQuery}).
 */
final readonly class SeasonOverview
{
    /**
     * @param array<string, array{teams: int, entries: int, matches: int, finished: int, rounds: int}> $competitions
     *     by competition id
     * @param array<string, int> $teamsPerGroup league teams by group id
     * @param array<string, int> $perCategory cup teams or tournament players by category id
     * @param array<string, string> $cupWinners winner's team name by cup category id (final decided)
     */
    public function __construct(
        public int $players,
        public int $clubs,
        public array $competitions,
        public array $teamsPerGroup,
        public array $perCategory,
        public array $cupWinners,
        public ?SeasonStandout $risingStar = null,
        public ?SeasonStandout $mostActive = null,
    ) {}

    /**
     * @return array{teams: int, entries: int, matches: int, finished: int, rounds: int}
     */
    public function of(string $competitionId): array
    {
        return (
            $this->competitions[$competitionId] ?? [
                'teams' => 0,
                'entries' => 0,
                'matches' => 0,
                'finished' => 0,
                'rounds' => 0,
            ]
        );
    }

    /**
     * League and cup matches of the season: [finished, all].
     *
     * @return array{int, int}
     */
    public function matches(): array
    {
        return [
            array_sum(array_column($this->competitions, 'finished')),
            array_sum(array_column($this->competitions, 'matches')),
        ];
    }
}
