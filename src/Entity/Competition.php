<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Competition\CompetitionType;
use App\Domain\Match\MatchFormat;
use App\Domain\Tournament\TournamentRule;
use App\Repository\CompetitionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A competition of a season: the team championship (league) or the team cup.
 */
#[ORM\Entity(repositoryClass: CompetitionRepository::class)]
#[Auditable]
final class Competition
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Season $season;

    #[ORM\Column(length: 10, enumType: CompetitionType::class)]
    public private(set) CompetitionType $type;

    #[ORM\Column(length: 100)]
    public private(set) string $name;

    /** Where space is short (match lists, filters, calendar): "Meisterschaft", "Cup", "RLT", "Senioren". */
    #[ORM\Column(length: 30)]
    public private(set) string $shortName;

    #[ORM\Column(length: 20, enumType: MatchFormat::class)]
    public private(set) MatchFormat $format;

    /** League: period of the first half (Vorrunde) for the schedule generator. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $firstHalfFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $firstHalfTo = null;

    /** League: period of the second half (Rückrunde). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $secondHalfFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $secondHalfTo = null;

    /** Free-text notes, e.g. the cup's round deadlines and final evening (shown on the cup page). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $notes = null;

    /** Tournament: ranking rule (SPEC §2.3). */
    #[ORM\Column(length: 20, nullable: true, enumType: TournamentRule::class)]
    public private(set) ?TournamentRule $tournamentRule = null;

    /** Tournament: club admins register players until this day (null: until the season ends). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $registrationDeadline = null;

    /**
     * League: put before the team numbers where a second league of the season has the same clubs' teams – e.g. "S"
     * for Bern's seniors (teams "RUAG Thun S1", as in the old app).
     */
    #[ORM\Column(length: 5, nullable: true)]
    public private(set) ?string $teamPrefix = null;

    /** @var Collection<int, Category> */
    #[ORM\OneToMany(targetEntity: Category::class, mappedBy: 'competition')]
    #[ORM\OrderBy(['sort' => SortDirection::Ascending, 'name' => SortDirection::Ascending])]
    public private(set) Collection $categories;

    public function __construct(Season $season, CompetitionType $type, string $name, string $shortName)
    {
        $this->id = Uuid::v7();
        $this->season = $season;
        $this->type = $type;
        $this->format = $type->defaultFormat();
        $this->categories = new ArrayCollection();
        $this->tournamentRule = CompetitionType::Tournament === $type ? TournamentRule::SffsRanking : null;
        $this->rename($name, $shortName);
    }

    /**
     * Tournament: ranking rule and registration deadline.
     */
    public function changeTournamentSettings(TournamentRule $rule, ?\DateTimeImmutable $registrationDeadline): void
    {
        if (CompetitionType::Tournament !== $this->type) {
            throw new \LogicException('Only tournaments have a ranking rule.');
        }

        $this->tournamentRule = $rule;
        $this->registrationDeadline = $registrationDeadline;
    }

    /**
     * Tournament: club admins may register players (until the deadline, never after the season ended).
     */
    public function isTournamentRegistrationOpen(\DateTimeImmutable $now): bool
    {
        $today = $now->setTime(hour: 0, minute: 0);

        return (
            CompetitionType::Tournament === $this->type
            && $today <= $this->season->endsOn
            && (null === $this->registrationDeadline || $today <= $this->registrationDeadline)
        );
    }

    public function changeNotes(?string $notes): void
    {
        $notes = trim((string) $notes);
        $this->notes = '' === $notes ? null : $notes;
    }

    /**
     * The teams' names follow (they are composed of club, prefix and number).
     */
    public function changeTeamPrefix(?string $prefix): void
    {
        if (null !== $prefix && 1 !== preg_match('/^[A-Z]{1,5}$/', $prefix)) {
            throw new \InvalidArgumentException('A team prefix consists of 1–5 capital letters.');
        }

        $this->teamPrefix = $prefix;
    }

    public function rename(string $name, string $shortName): void
    {
        $name = trim($name);
        $shortName = trim($shortName);

        if ('' === $name || '' === $shortName) {
            throw new \InvalidArgumentException('A competition needs a name and a short name.');
        }

        if (mb_strlen($shortName) > 30) {
            throw new \InvalidArgumentException('The short name of a competition has at most 30 characters.');
        }

        $this->name = $name;
        $this->shortName = $shortName;
    }

    public function changeHalves(
        ?\DateTimeImmutable $firstHalfFrom,
        ?\DateTimeImmutable $firstHalfTo,
        ?\DateTimeImmutable $secondHalfFrom,
        ?\DateTimeImmutable $secondHalfTo,
    ): void {
        foreach ([
            [$firstHalfFrom,  $firstHalfTo],
            [$secondHalfFrom, $secondHalfTo],
            [$firstHalfTo,    $secondHalfFrom],
        ] as [$from, $to]) {
            if (null !== $from && null !== $to && $to < $from) {
                throw new \InvalidArgumentException('The halves of a competition must be consecutive periods.');
            }
        }

        $this->firstHalfFrom = $firstHalfFrom;
        $this->firstHalfTo = $firstHalfTo;
        $this->secondHalfFrom = $secondHalfFrom;
        $this->secondHalfTo = $secondHalfTo;
    }
}
