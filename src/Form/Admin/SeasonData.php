<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Season;
use App\Validator\UniqueField;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueField(entityClass: Season::class, entityField: 'name', property: 'name', message: 'season.unique')]
final class SeasonData
{
    public ?Uuid $id = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 2000, max: 2998)]
    public ?int $startYear = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $startsOn = null;

    #[Assert\NotNull]
    #[Assert\GreaterThan(propertyPath: 'startsOn', message: 'season.ends_after_start')]
    public ?\DateTimeImmutable $endsOn = null;

    public ?\DateTimeImmutable $registrationDeadline = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'registrationDeadline', message: 'season.late_deadline_after_deadline')]
    public ?\DateTimeImmutable $lateRegistrationDeadline = null;

    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $substituteLimit = Season::DEFAULT_SUBSTITUTE_LIMIT;

    /** "2027/28", used for the uniqueness check. */
    public ?string $name {
        get => null === $this->startYear ? null : sprintf('%d/%02d', $this->startYear, ($this->startYear + 1) % 100);
    }

    public static function forNewSeason(int $startYear): self
    {
        $data = new self();
        $data->startYear = $startYear;
        $data->startsOn = new \DateTimeImmutable(sprintf('%d-08-01', $startYear));
        $data->endsOn = new \DateTimeImmutable(sprintf('%d-05-31', $startYear + 1));
        $data->registrationDeadline = new \DateTimeImmutable(sprintf('%d-06-30', $startYear));
        $data->lateRegistrationDeadline = new \DateTimeImmutable(sprintf('%d-01-31', $startYear + 1));

        return $data;
    }

    public static function fromEntity(Season $season): self
    {
        $data = new self();
        $data->id = $season->id;
        $data->startYear = $season->startYear;
        $data->startsOn = $season->startsOn;
        $data->endsOn = $season->endsOn;
        $data->registrationDeadline = $season->registrationDeadline;
        $data->lateRegistrationDeadline = $season->lateRegistrationDeadline;
        $data->substituteLimit = $season->substituteLimit;

        return $data;
    }

    public function createEntity(): Season
    {
        $season = new Season((int) $this->startYear, self::required($this->startsOn), self::required($this->endsOn));
        $this->applyTo($season);

        return $season;
    }

    public function applyTo(Season $season): void
    {
        $season->changeDates(self::required($this->startsOn), self::required($this->endsOn));
        $season->changeRegistrationDeadlines($this->registrationDeadline, $this->lateRegistrationDeadline);
        $season->changeSubstituteLimit((int) $this->substituteLimit);
    }

    private static function required(?\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date ?? throw new \LogicException('Validated form data is incomplete.');
    }
}
