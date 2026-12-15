<?php

declare(strict_types=1);

namespace App\Domain\Reminder;

use App\Entity\Person;
use App\Entity\TeamMatch;
use App\Entity\TeamPlayer;
use App\Entity\TournamentGroup;

/**
 * A league or cup match or a tournament group whose result is still missing (SPEC §2.2), with whom to remind: the
 * home team's captain, or – without a captain (cup teams) – all players of the home team; for a tournament group
 * its leader. Persons without an e-mail address are left out.
 */
final readonly class PendingResult
{
    /**
     * @param list<Person> $recipients with an e-mail address
     */
    private function __construct(
        public bool $tournamentGroup,
        public string $title,
        public string $competition,
        public \DateTimeImmutable $scheduledAt,
        public ?string $venue,
        public string $route,
        public string $id,
        public ?\DateTimeImmutable $remindedAt,
        public array $recipients,
    ) {}

    public static function ofMatch(TeamMatch $match): self
    {
        $home = $match->homeTeam ?? throw new \LogicException('A match without home team has no result to enter.');
        $persons = null !== $home->captain
            ? [$home->captain]
            : array_map(
                static fn(TeamPlayer $teamPlayer): Person => $teamPlayer->player->person,
                $home->teamPlayers->getValues(),
            );

        return new self(
            false,
            sprintf('%s – %s', $home->name, $match->awayTeam?->name),
            $match->competition->name . (null !== $match->group ? ', ' . $match->group->name : ''),
            $match->scheduledAt ?? throw new \LogicException('A match without date has no result to enter.'),
            $match->venue?->name,
            'app_match_edit',
            $match->id->toRfc4122(),
            $match->reminderSentAt,
            self::withEmail($persons),
        );
    }

    public static function ofGroup(TournamentGroup $group): self
    {
        return new self(
            true,
            sprintf('%s, %s', $group->category->name, $group->name),
            $group->round->competition->name . ', ' . $group->round->name,
            $group->scheduledAt ?? throw new \LogicException('A group without date has no result to enter.'),
            $group->venue?->name,
            'app_tournament_group_edit',
            $group->id->toRfc4122(),
            $group->reminderSentAt,
            self::withEmail(null === $group->leader ? [] : [$group->leader->player->person]),
        );
    }

    /** Subject of the reminder e-mail. */
    public function subject(): string
    {
        return sprintf(
            '%s: %s vom %s',
            $this->tournamentGroup ? 'Resultate fehlen' : 'Resultat fehlt',
            $this->title,
            $this->scheduledAt->format('d.m.Y'),
        );
    }

    /**
     * @param list<Person> $persons
     *
     * @return list<Person>
     */
    private static function withEmail(array $persons): array
    {
        return array_values(array_filter($persons, static fn(Person $person): bool => null !== $person->email));
    }
}
