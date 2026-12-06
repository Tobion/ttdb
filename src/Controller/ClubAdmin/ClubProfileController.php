<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use App\Form\Club\ClubProfileData;
use App\Form\Club\ClubProfileType;
use App\Security\Voter\ClubVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Club homepage and logo, edited by the club admins.
 */
final class ClubProfileController extends AbstractController
{
    public function __construct(
        private readonly ClubLogoStorage $logos,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    #[Route('/club-admin/{clubSlug}/profile', name: 'club_admin_profile', methods: ['GET', 'POST'])]
    public function __invoke(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $data = ClubProfileData::fromEntity($club);
        $form = $this->createForm(ClubProfileType::class, $data, ['has_logo' => null !== $club->logo]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data->applyTo($club, $this->logos);
            $this->entityManager->flush();
            $this->addFlash('success', t('club_profile.saved'));

            return $this->redirectToRoute('club_admin_profile', ['clubSlug' => $club->slug]);
        }

        return $this->render(
            'club_admin/profile.html.twig',
            ['club' => $club, 'form' => $form],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
