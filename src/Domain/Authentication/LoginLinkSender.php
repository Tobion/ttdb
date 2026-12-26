<?php

declare(strict_types=1);

namespace App\Domain\Authentication;

use App\Domain\Account\PlayerAccountCreator;
use App\Entity\AppUser;
use App\Entity\Person;
use App\Repository\AppUserRepository;
use App\Repository\PersonRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;

/**
 * Emails a login link to the account with the given address. A player or captain who has none yet gets one
 * ({@see PlayerAccountCreator}). An address that is only the contact address of somebody with another login gets an
 * e-mail saying so, never a link: clubs can change contact addresses (SPEC §3). Other addresses are silently ignored
 * so the login form does not reveal which addresses are known.
 */
final readonly class LoginLinkSender
{
    public function __construct(
        private AppUserRepository $users,
        private PersonRepository $persons,
        private PlayerAccountCreator $accountCreator,
        private LoginLinkHandlerInterface $loginLinkHandler,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(env: 'MAILER_SENDER')]
        private string $sender,
    ) {}

    public function send(string $email, Request $request): void
    {
        $user = $this->users->findOneByEmail($email);

        if (null !== $user) {
            $this->sendLink($user, $request);

            return;
        }

        $person = $this->persons->findOneByEmail($email);

        if (null === $person) {
            return;
        }

        if (null !== $this->users->findOneBy(['person' => $person])) {
            $this->sendOtherLogin($person, $email);

            return;
        }

        $user = $this->accountCreator->create($person);

        if (null !== $user) {
            $this->sendLink($user, $request);
        }
    }

    private function sendLink(AppUser $user, Request $request): void
    {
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

    private function sendOtherLogin(Person $person, string $email): void
    {
        $contactUrl = $this->urlGenerator->generate('app_contact', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);

        $this->mailer->send(new TemplatedEmail()
            ->from(Address::create($this->sender))
            ->to(new Address($email, $person->fullName))
            ->subject('Anmeldung mit einer anderen E-Mail-Adresse')
            ->htmlTemplate('emails/other_login.html.twig')
            ->textTemplate('emails/other_login.txt.twig')
            ->context(['name' => $person->firstName, 'url' => $contactUrl]));
    }
}
