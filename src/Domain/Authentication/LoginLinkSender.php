<?php

declare(strict_types=1);

namespace App\Domain\Authentication;

use App\Repository\AppUserRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;

/**
 * Emails a login link to the account with the given address. Unknown addresses are silently ignored
 * so the login form does not reveal which addresses have an account.
 */
final readonly class LoginLinkSender
{
    public function __construct(
        private AppUserRepository $users,
        private LoginLinkHandlerInterface $loginLinkHandler,
        private MailerInterface $mailer,
        #[Autowire(env: 'MAILER_SENDER')]
        private string $sender,
    ) {}

    public function send(string $email, Request $request): void
    {
        $user = $this->users->findOneByEmail($email);

        if (null === $user) {
            return;
        }

        $loginLink = $this->loginLinkHandler->createLoginLink($user, $request);

        $this->mailer->send(new TemplatedEmail()
            ->from(Address::create($this->sender))
            ->to(new Address($user->email, $user->person->fullName))
            ->subject('Dein Anmeldelink')
            ->htmlTemplate('emails/login_link.html.twig')
            ->textTemplate('emails/login_link.txt.twig')
            ->context([
                'name' => $user->person->firstName,
                'url' => $loginLink->getUrl(),
                'expires_at' => $loginLink->getExpiresAt(),
            ]));
    }
}
