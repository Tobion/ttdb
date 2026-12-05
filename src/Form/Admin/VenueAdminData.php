<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Club;
use App\Entity\Venue;
use App\Form\Club\VenueData;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A venue in the TK admin: the club admin's venue data plus the club (chosen when creating).
 */
final class VenueAdminData
{
    #[Assert\NotNull]
    public ?Club $club = null;

    #[Assert\Valid]
    public VenueData $venue;

    public function __construct()
    {
        $this->venue = new VenueData();
    }

    public static function fromEntity(Venue $venue): self
    {
        $data = new self();
        $data->club = $venue->club;
        $data->venue = VenueData::fromEntity($venue);

        return $data;
    }
}
