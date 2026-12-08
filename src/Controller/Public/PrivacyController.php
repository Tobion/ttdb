<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Content\ContentKey;
use App\Domain\Content\DefaultText;
use App\Repository\ContentBlockRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Privacy statement (linked in the footer): the TK's Markdown text "Datenschutz", the default text as long
 * as none is saved (SPEC §2.7).
 */
final class PrivacyController extends AbstractController
{
    public function __construct(
        private readonly ContentBlockRepository $contentBlocks,
    ) {}

    #[Route('/privacy', name: 'app_privacy', methods: ['GET'])]
    public function __invoke(): Response
    {
        $text = $this->contentBlocks->findOneBy(['key' => ContentKey::Privacy])?->body;

        return $this->render('privacy/show.html.twig', [
            'text' => null === $text || '' === trim($text) ? DefaultText::PRIVACY : $text,
        ]);
    }
}
