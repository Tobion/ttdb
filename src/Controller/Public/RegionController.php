<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Club;
use App\Entity\Region;
use App\Repository\ClubRepository;
use App\Repository\SeasonRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A region (SPEC §2.9): its current season, all its seasons and its clubs: those taking part in the
 * current season, the others separately.
 */
final class RegionController extends AbstractController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly ClubRepository $clubs,
    ) {}

    #[Route('/region/{slug}', name: 'app_region_show', methods: ['GET'])]
    public function __invoke(#[MapEntity(mapping: ['slug' => 'slug'])] Region $region): Response
    {
        $season = $this->seasons->findCurrentOf($region);
        $clubs = $this->clubs->findBy(['region' => $region], ['name' => 'ASC']);
        // Between seasons there are no active clubs to tell apart: all are listed.
        $active = null === $season ? $clubs : $this->clubs->findActiveIn($season);

        return $this->render('region/show.html.twig', [
            'region' => $region,
            'active_season' => $season,
            'seasons' => $this->seasons->findOfRegion($region),
            'active_clubs' => $active,
            'inactive_clubs' => array_values(array_filter(
                $clubs,
                static fn(Club $club): bool => !in_array($club, $active, strict: true),
            )),
        ]);
    }
}
