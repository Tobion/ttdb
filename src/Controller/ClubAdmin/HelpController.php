<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Domain\Content\Guide;
use App\Domain\Content\GuideReader;
use App\Entity\Club;
use App\Security\Voter\ClubVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The club admin guide (docs/club-admin-anleitung.md) as a tab of the club administration.
 */
final class HelpController extends AbstractController
{
    public function __construct(
        private readonly GuideReader $guides,
    ) {}

    #[Route('/club-admin/{clubSlug}/help', name: 'club_admin_help', methods: ['GET'])]
    public function __invoke(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $guide = $this->guides->read(Guide::ClubAdmin);

        return $this->render('club_admin/help.html.twig', [
            'club' => $club,
            'title' => $guide['title'],
            'text' => $guide['markdown'],
        ]);
    }
}
