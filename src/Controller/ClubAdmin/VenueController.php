<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Domain\Venue\VenueCreator;
use App\Entity\Club;
use App\Form\Club\VenueData;
use App\Form\Club\VenueType;
use App\Repository\VenueRepository;
use App\Security\Voter\ClubVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

use function Symfony\Component\Translation\t;

/**
 * Venues (Spiellokale) of a club: weekday and start time of home matches, hall times, capacity.
 */
#[Route('/club-admin/{clubSlug}/venues')]
final class VenueController extends AbstractController
{
    public function __construct(
        private readonly VenueCreator $venueCreator,
        private readonly VenueRepository $venues,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    #[Route('', name: 'club_admin_venues', methods: ['GET'])]
    public function list(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);

        return $this->render('club_admin/venues.html.twig', ['club' => $club]);
    }

    #[Route('/new', name: 'club_admin_venues_new', methods: ['GET', 'POST'])]
    public function new(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $data = new VenueData();
        $form = $this->createForm(VenueType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $venue = $this->venueCreator->create(
                $club,
                (string) $data->name,
                $data->weekdayValue(),
                $data->startTime(),
            );
            $data->applyTo($venue);
            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.venue.created', ['%venue%' => $venue->name]));

            return $this->redirectToRoute('club_admin_venues', ['clubSlug' => $club->slug]);
        }

        return $this->render(
            'club_admin/venue_form.html.twig',
            [
                'club' => $club,
                'form' => $form,
                'venue' => null,
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    #[Route(
        '/{venueId}/edit',
        name: 'club_admin_venues_edit',
        requirements: ['venueId' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function edit(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        string $venueId,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $venue = $this->venues->findOneBy([
            'club' => $club,
            'id' => $venueId,
        ]) ?? throw $this->createNotFoundException('No such venue.');
        $data = VenueData::fromEntity($venue);
        $form = $this->createForm(VenueType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data->applyTo($venue);
            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.venue.saved', ['%venue%' => $venue->name]));

            return $this->redirectToRoute('club_admin_venues', ['clubSlug' => $club->slug]);
        }

        return $this->render(
            'club_admin/venue_form.html.twig',
            [
                'club' => $club,
                'form' => $form,
                'venue' => $venue,
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
