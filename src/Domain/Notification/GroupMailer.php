<?php

declare(strict_types=1);

namespace App\Domain\Notification;

use App\Entity\AppUser;
use App\Entity\Person;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * One information e-mail to several persons who don't see each other's addresses (SPEC §2.2.3). For e-mails about
 * something already stored: a failed sending is logged and doesn't affect it.
 */
final readonly class GroupMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger,
        #[Autowire(env: 'MAILER_SENDER')]
        private string $sender,
    ) {}

    /**
     * Everybody with an e-mail address once, except the person who caused the e-mail.
     *
     * @param list<Person> $persons
     *
     * @return list<Address>
     */
    public static function recipients(array $persons, ?AppUser $by): array
    {
        $recipients = [];

        foreach ($persons as $person) {
            if (null === $person->email || true === $by?->person->id->equals($person->id)) {
                continue;
            }

            $recipients[mb_strtolower($person->email)] = new Address($person->email);
        }

        return array_values($recipients);
    }

    /**
     * The recipients are only in the envelope (like BCC), so nobody sees the others' addresses; "To" shows the
     * sender's no-reply address, which gets no copy.
     *
     * @param non-empty-list<Address> $recipients
     * @param string $template name of the templates in emails/ (html and txt), with "contact_url" in the context
     * @param array<string, mixed> $context
     */
    public function send(array $recipients, string $subject, string $template, array $context): void
    {
        $sender = Address::create($this->sender);
        $email = new TemplatedEmail()
            ->from($sender)
            ->to($sender)
            ->subject($subject)
            ->htmlTemplate('emails/' . $template . '.html.twig')
            ->textTemplate('emails/' . $template . '.txt.twig')
            ->context([
                ...$context,
                'contact_url' => $this->urlGenerator->generate(
                    'app_contact',
                    referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ]);

        try {
            $this->mailer->send($email, new Envelope($sender, $recipients));
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Sending an information e-mail failed: {message}', [
                'message' => $exception->getMessage(),
                'subject' => $subject,
                'exception' => $exception,
            ]);
        }
    }
}
