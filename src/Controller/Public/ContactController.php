<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Content\ContentKey;
use App\Repository\ContentBlockRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Contact page (linked in the footer): the TK's Markdown text "Kontakt" (SPEC §2.7).
 */
final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ContentBlockRepository $contentBlocks,
    ) {}

    #[Route('/contact', name: 'app_contact', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('contact/show.html.twig', [
            'text' => $this->contentBlocks->findOneBy(['key' => ContentKey::Contact])?->body,
        ]);
    }
}
