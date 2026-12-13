<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Region;
use App\Repository\ClubRepository;
use App\Repository\SeasonRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A region (SPEC §2.9): its current season, all its seasons and its clubs.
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
        return $this->render('region/show.html.twig', [
            'region' => $region,
            'active_season' => $this->seasons->findCurrentOf($region),
            'seasons' => $this->seasons->findOfRegion($region),
            'clubs' => $this->clubs->findBy(['region' => $region], ['name' => 'ASC']),
        ]);
    }
}
