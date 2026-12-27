<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Club;
use App\Entity\Region;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ClubTest extends TestCase
{
    #[Test]
    #[TestWith([null, null])]
    #[TestWith(['https://www.example.ch', 'example.ch'])]
    #[TestWith(['http://Sport.Example.ch/tischtennis/?team=1#top', 'sport.example.ch'])]
    #[TestWith(['https://example.ch:8443/', 'example.ch'])]
    public function theHomepageIsShownByItsDomain(?string $homepage, ?string $domain): void
    {
        $club = new Club(new Region('Region Zürich', 'Zürich', 'zh'), 'TTC Muster', 'Muster', 'muster');
        $club->changeHomepage($homepage);

        self::assertSame($domain, $club->homepageDomain());
    }
}
