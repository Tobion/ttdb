<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;

final class CreateRegionInput
{
    #[Argument(description: 'Slug: 2–20 lowercase letters, part of the season slugs, e.g. be')]
    public string $slug;

    #[Argument(description: 'Full name, e.g. "SFFS Tischtennis Region Bern"')]
    public string $name;

    #[Argument(description: 'Short name where seasons of several regions are listed together, e.g. Bern')]
    public string $shortName;
}
