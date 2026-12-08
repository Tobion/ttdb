<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Content\Guide;
use App\Domain\Content\GuideReader;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The TK guide (docs/tk-anleitung.md) inside the administration.
 */
#[IsGranted('ROLE_TK')]
#[AdminRoute('/guide', name: 'guide')]
final class GuideController extends AbstractController
{
    public function __construct(
        private readonly GuideReader $guides,
    ) {}

    #[AdminRoute('/', name: 'index')]
    public function index(): Response
    {
        $guide = $this->guides->read(Guide::Tk);

        return $this->render('admin/guide.html.twig', [
            'title' => $guide['title'],
            'text' => $guide['markdown'],
        ]);
    }
}
