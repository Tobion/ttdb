<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The TK guide (docs/tk-anleitung.md) inside the administration: the Markdown file in the repository is
 * the single source, shown as a page with the admin menu.
 */
#[IsGranted('ROLE_TK')]
#[AdminRoute('/guide', name: 'guide')]
final class GuideController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/docs/tk-anleitung.md')]
        private readonly string $guidePath,
    ) {}

    #[AdminRoute('/', name: 'index')]
    public function index(): Response
    {
        $markdown = (string) file_get_contents($this->guidePath);
        // The first heading becomes the page title of the admin layout.
        preg_match('/\A# (.+)\R/u', $markdown, $title);

        return $this->render('admin/guide.html.twig', [
            'title' => $title[1] ?? null,
            'text' => (string) preg_replace('/\A# .+\R/u', replacement: '', subject: $markdown),
        ]);
    }
}
