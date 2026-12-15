<?php

declare(strict_types=1);

namespace App\Domain\Reminder;

use App\Entity\Person;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Repository\TeamMatchRepository;
use App\Repository\TournamentGroupRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Reminds of missing results (SPEC §2.2): league and cup matches and tournament groups of the current seasons with
 * nothing entered, two days after their date – run daily at 09:00 (`app:reminders:send`). One reminder per date;
 * a match or group without anybody to reach is marked as reminded too (no retry, it stays on the admin dashboard).
 */
final readonly class ResultReminder
{
    /**
     * Days after the scheduled date: the reminder is due on the second day; runs missed by up to two days are
     * caught up, older dates are never reminded (e.g. right after the feature went live).
     */
    private const int DUE_AFTER_DAYS = 2;
    private const int CATCH_UP_DAYS = 2;

    public function __construct(
        private TeamMatchRepository $matches,
        private TournamentGroupRepository $groups,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
        #[Autowire(env: 'MAILER_SENDER')]
        private string $sender,
    ) {}

    /**
     * The matches and groups to remind now, without sending anything (dry run).
     *
     * @return list<PendingResult>
     */
    public function due(): array
    {
        return array_map(self::pending(...), $this->findDue());
    }

    /**
     * @return list<PendingResult> the matches and groups reminded
     */
    public function send(): array
    {
        $now = $this->clock->now();
        $sent = [];

        // One by one: a failing mail transport leaves the rest for the next run, the sent ones stay marked.
        foreach ($this->findDue() as $due) {
            $pending = self::pending($due);
            $this->remind($pending);
            $due->markReminded($now);
            $this->entityManager->flush();
            $sent[] = $pending;
        }

        return $sent;
    }

    /**
     * @return list<TeamMatch|TournamentGroup>
     */
    private function findDue(): array
    {
        $to = $this->clock
            ->now()
            ->setTime(hour: 0, minute: 0)
            ->modify(sprintf('-%d days', self::DUE_AFTER_DAYS - 1));
        $from = $to->modify(sprintf('-%d days', self::CATCH_UP_DAYS + 1));

        return [
            ...$this->matches->findAwaitingReminder($from, $to),
            ...$this->groups->findAwaitingReminder($from, $to),
        ];
    }

    private static function pending(TeamMatch|TournamentGroup $due): PendingResult
    {
        return $due instanceof TeamMatch ? PendingResult::ofMatch($due) : PendingResult::ofGroup($due);
    }

    private function remind(PendingResult $pending): void
    {
        if ([] === $pending->recipients) {
            return;
        }

        $this->mailer->send(new TemplatedEmail()
            ->from(Address::create($this->sender))
            ->to(...array_map(
                static fn(Person $person): Address => new Address((string) $person->email, $person->fullName),
                $pending->recipients,
            ))
            ->subject($pending->subject())
            ->htmlTemplate('emails/result_reminder.html.twig')
            ->textTemplate('emails/result_reminder.txt.twig')
            ->context([
                'pending' => $pending,
                'greeting' => 1 === count($pending->recipients)
                    ? 'Hallo ' . $pending->recipients[0]->firstName
                    : 'Hallo zusammen',
                'url' => $this->urlGenerator->generate(
                    $pending->route,
                    ['id' => $pending->id],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ]));
    }
}
