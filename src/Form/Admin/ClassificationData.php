<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Classification;
use App\Entity\Season;
use Symfony\Component\Validator\Constraints as Assert;

final class ClassificationData
{
    #[Assert\NotNull]
    public ?Season $season = null;

    #[Assert\NotNull]
    #[Assert\Range(min: Classification::MIN_VALUE, max: Classification::MAX_VALUE)]
    public ?int $value = null;

    public bool $provisional = false;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $validFrom = null;

    /** Reset the Elo rating to the starting Elo of the classification from "valid from" on (SPEC §2.5). */
    public bool $resetsRating = false;
}
