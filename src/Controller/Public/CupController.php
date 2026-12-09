<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Competition\CompetitionType;
use App\Domain\Cup\CupBracket;
use App\Entity\Competition;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The cup (SPEC §2.4): per category the seeding list and the bracket, once the TK published it.
 */
final class CupController extends AbstractController
{
    public function __construct(
        private readonly CupBracket $bracket,
    ) {}

    #[Route('/cup/{id}', name: 'app_cup_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Competition $cup): Response
    {
        if (CompetitionType::Cup !== $cup->type) {
            throw $this->createNotFoundException('Not a cup.');
        }

        $categories = [];

        foreach ($cup->categories as $category) {
            $published = $category->isBracketPublished();
            $categories[] = [
                'category' => $category,
                // Before the draw the registered teams (by name), afterwards the seeding list.
                'teams' => $this->bracket->seeded($category),
                'rounds' => $published ? $this->bracket->rounds($category) : [],
            ];
        }

        return $this->render('cup/show.html.twig', ['cup' => $cup, 'categories' => $categories]);
    }
}
