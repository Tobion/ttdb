<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\MatchDate\MatchDateProposals;
use App\Domain\MatchDate\ProposalImpossible;
use App\Entity\AppUser;
use App\Entity\MatchDateOption;
use App\Entity\MatchDateProposal;
use App\Security\Voter\MatchDateProposalVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * Answers to a date proposal (SPEC §2.2.5, §2.4) – the other team accepts a date or declines, the proposing team withdraws it.
 */
#[Route(
    '/match/{id}/dates/{proposal}',
    requirements: ['id' => Requirement::UUID, 'proposal' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted('ROLE_USER')]
#[IsCsrfTokenValid('submit')]
final class MatchDateProposalController extends AbstractController
{
    public function __construct(
        private readonly MatchDateProposals $proposals,
    ) {}

    #[Route('/accept/{option}', name: 'app_match_date_proposal_accept', requirements: ['option' => Requirement::UUID])]
    public function accept(
        #[MapEntity(mapping: ['proposal' => 'id', 'id' => 'match'])]
        MatchDateProposal $proposal,
        #[MapEntity(mapping: ['option' => 'id', 'proposal' => 'proposal'])]
        MatchDateOption $option,
        #[CurrentUser]
        AppUser $user,
    ): RedirectResponse {
        return $this->answer(
            $proposal,
            MatchDateProposalVoter::ANSWER,
            fn() => $this->proposals->accept($option, $user),
            t('match.proposal.accepted'),
        );
    }

    #[Route('/decline', name: 'app_match_date_proposal_decline')]
    public function decline(
        #[MapEntity(mapping: ['proposal' => 'id', 'id' => 'match'])]
        MatchDateProposal $proposal,
        #[CurrentUser]
        AppUser $user,
        Request $request,
    ): RedirectResponse {
        return $this->answer(
            $proposal,
            MatchDateProposalVoter::ANSWER,
            fn() => $this->proposals->decline($proposal, $request->request->getString('note'), $user),
            t('match.proposal.declined'),
        );
    }

    #[Route('/withdraw', name: 'app_match_date_proposal_withdraw')]
    public function withdraw(
        #[MapEntity(mapping: ['proposal' => 'id', 'id' => 'match'])]
        MatchDateProposal $proposal,
        #[CurrentUser]
        AppUser $user,
    ): RedirectResponse {
        return $this->answer(
            $proposal,
            MatchDateProposalVoter::WITHDRAW,
            fn() => $this->proposals->withdraw($proposal, $user),
            t('match.proposal.withdrawn'),
        );
    }

    /**
     * @param \Closure(): void $answer
     */
    private function answer(
        MatchDateProposal $proposal,
        string $attribute,
        \Closure $answer,
        TranslatableMessage $success,
    ): RedirectResponse {
        try {
            // Somebody else was faster: a message instead of an error page.
            if (!$proposal->isOpen()) {
                throw ProposalImpossible::closed();
            }

            $this->denyAccessUnlessGranted($attribute, $proposal);
            $answer();
            $this->addFlash('success', $success);
        } catch (ProposalImpossible $exception) {
            $this->addFlash('error', t('match.proposal.impossible.' . $exception->reason));
        }

        return $this->redirectToRoute('app_match_show', ['id' => $proposal->match->id]);
    }
}
