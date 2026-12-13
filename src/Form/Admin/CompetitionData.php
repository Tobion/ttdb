<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType;
use App\Domain\Tournament\TournamentRule;
use App\Entity\Competition;
use App\Entity\Season;
use Symfony\Component\Validator\Constraints as Assert;

final class CompetitionData
{
    #[Assert\NotNull]
    public ?Season $season = null;

    #[Assert\NotNull]
    public ?CompetitionType $type = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    public ?\DateTimeImmutable $firstHalfFrom = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'firstHalfFrom', message: 'competition.period_order')]
    public ?\DateTimeImmutable $firstHalfTo = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'firstHalfTo', message: 'competition.period_order')]
    public ?\DateTimeImmutable $secondHalfFrom = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'secondHalfFrom', message: 'competition.period_order')]
    public ?\DateTimeImmutable $secondHalfTo = null;

    #[Assert\Length(max: 5000)]
    public ?string $notes = null;

    /** Before the team numbers of a second league of the season, e.g. "S": "RUAG Thun S1". */
    #[Assert\Regex(pattern: '/^[A-Z]{1,5}$/', message: 'competition.team_prefix_format')]
    public ?string $teamPrefix = null;

    /** Tournament: ranking rule (SPEC §2.3). */
    public ?TournamentRule $tournamentRule = TournamentRule::SffsRanking;

    /** Tournament: club admins register players until this day. */
    public ?\DateTimeImmutable $registrationDeadline = null;

    public static function fromEntity(Competition $competition): self
    {
        $data = new self();
        $data->season = $competition->season;
        $data->type = $competition->type;
        $data->name = $competition->name;
        $data->firstHalfFrom = $competition->firstHalfFrom;
        $data->firstHalfTo = $competition->firstHalfTo;
        $data->secondHalfFrom = $competition->secondHalfFrom;
        $data->secondHalfTo = $competition->secondHalfTo;
        $data->notes = $competition->notes;
        $data->teamPrefix = $competition->teamPrefix;
        $data->tournamentFromEntity($competition);

        return $data;
    }

    private function tournamentFromEntity(Competition $competition): void
    {
        $this->tournamentRule = $competition->tournamentRule ?? TournamentRule::SffsRanking;
        $this->registrationDeadline = $competition->registrationDeadline;
    }

    public function createEntity(): Competition
    {
        $competition = new Competition(
            $this->season ?? throw new \LogicException('Validated form data is incomplete.'),
            $this->type ?? throw new \LogicException('Validated form data is incomplete.'),
            (string) $this->name,
        );
        $this->applyTo($competition);

        return $competition;
    }

    public function applyTo(Competition $competition): void
    {
        $competition->rename((string) $this->name);
        $competition->changeHalves(
            $this->firstHalfFrom,
            $this->firstHalfTo,
            $this->secondHalfFrom,
            $this->secondHalfTo,
        );
        $competition->changeNotes($this->notes);
        $competition->changeTeamPrefix(
            '' === trim((string) $this->teamPrefix) ? null : trim((string) $this->teamPrefix),
        );

        if (CompetitionType::Tournament === $competition->type) {
            $competition->changeTournamentSettings(
                $this->tournamentRule ?? TournamentRule::SffsRanking,
                $this->registrationDeadline,
            );
        }
    }
}
