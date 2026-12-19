<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Content\Guide;
use App\Domain\Content\GuideReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The public help, linked in the footer: the overview (docs/hilfe.md – features, open source, the guides) and the
 * guides from docs/ – entering results, club admins, TK, calendars – readable without logging in.
 */
final class HelpController extends AbstractController
{
    public function __construct(
        private readonly GuideReader $guides,
    ) {}

    #[Route('/help', name: 'app_help', methods: ['GET'])]
    public function index(): Response
    {
        return $this->show(Guide::Help);
    }

    #[Route(
        '/help/{guide}',
        name: 'app_help_guide',
        requirements: ['guide' => 'results|club-admin|tk|calendar'],
        methods: ['GET'],
    )]
    public function guide(string $guide): Response
    {
        return $this->show(Guide::fromSlug($guide) ?? throw $this->createNotFoundException());
    }

    private function show(Guide $guide): Response
    {
        $content = $this->guides->read($guide);

        return $this->render('help/guide.html.twig', [
            'overview' => Guide::Help === $guide,
            'title' => $content['title'],
            'text' => $content['markdown'],
        ]);
    }
}
