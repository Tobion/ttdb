<?php

declare(strict_types=1);

namespace App\Controller\Account;

use App\Entity\AppUser;
use App\Repository\PlayerRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

/**
 * A fixed address for the logged-in user's player page, for the installed app's shortcut (the web manifest is
 * the same for everyone). Not logged in: the login first, then back here. An account without a player page
 * (e.g. a club admin who doesn't play) lands on the start page with a note.
 */
final class MyProfileController extends AbstractController
{
    public function __construct(
        private readonly PlayerRepository $players,
    ) {}

    #[Route('/me', name: 'app_my_profile', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED')]
    public function __invoke(#[CurrentUser] AppUser $user): RedirectResponse
    {
        $player = $this->players->findOneBy(['person' => $user->person]);

        if (null === $player) {
            $this->addFlash('error', t('account.no_player_page'));

            return $this->redirectToRoute('app_home');
        }

        return $this->redirectToRoute('app_player_show', ['id' => $player->id]);
    }
}
