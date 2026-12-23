<?php

declare(strict_types=1);

namespace App\Domain\ResultNotification;

use App\Domain\Match\Forfeit;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\AppUser;
use App\Entity\Person;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Query\MatchReportQuery;
use App\Query\TournamentView;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tells the captains (without a captain: the team's players) that the result of their match is entered, and the
 * players of a tournament group that it is complete (SPEC §2.2.3, §2.3) – information only, there is nothing to
 * confirm. Whoever entered the result gets no e-mail; nobody does once the season is over. Called after the result
 * is stored: a failed sending is logged and doesn't affect it.
 */
final readonly class ResultNotifier
{
    public function __construct(
        private MatchReportQuery $reports,
        private TournamentView $tournaments,
        private TournamentScoring $scoring,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(env: 'MAILER_SENDER')]
        private string $sender,
    ) {}

    /**
     * The first entry of a match's result (not a change or correction).
     */
    public function matchEntered(TeamMatch $match, ?AppUser $by): void
    {
        $recipients = self::recipients([...self::contacts($match->homeTeam), ...self::contacts($match->awayTeam)], $by);

        if ([] === $recipients || $this->isOver($match->competition->season)) {
            return;
        }

        $title = sprintf(
            '%s – %s %d:%d',
            $match->homeTeam?->name,
            $match->awayTeam?->name,
            $match->homeGames,
            $match->awayGames,
        );

        $this->send($recipients, 'Resultat eingetragen: ' . $title, 'result_entered', [
            'title' => $title,
            'report' => $this->reports->forMatch($match),
            'forfeit' => match ($match->forfeit) {
                Forfeit::Home => 'Forfait der Heimmannschaft',
                Forfeit::Away => 'Forfait der Gastmannschaft',
                Forfeit::Both => 'Forfait beider Mannschaften',
                null => null,
            },
            'url' => $this->url('app_match_show', ['id' => $match->id]),
        ]);
    }

    /**
     * The save that completed a tournament group for the first time.
     *
     * @param AppUser|null $by whose save completed it
     */
    public function groupCompleted(TournamentGroup $group, ?AppUser $by): void
    {
        $players = [];

        foreach ($group->entries as $membership) {
            $players[] = $membership->entry->player->person;
        }

        $recipients = self::recipients($players, $by);

        if ([] === $recipients || $this->isOver($group->round->competition->season)) {
            return;
        }

        $title = sprintf('%s, %s', $group->category->name, $group->name);

        $this->send(
            $recipients,
            sprintf('Resultate vollständig: %s vom %s', $title, $group->scheduledAt?->format('d.m.Y')),
            'group_completed',
            [
                'title' => $title,
                'group' => $group,
                'view' => $this->tournaments->group($group),
                'final' => $this->scoring->isFinal($group->round),
                'url' => $this->url('app_tournament_group', ['id' => $group->id]),
            ],
        );
    }

    /**
     * The team's captain, without one (cup teams) all its players.
     *
     * @return list<Person>
     */
    private static function contacts(?Team $team): array
    {
        if (null !== $team?->captain) {
            return [$team->captain];
        }

        $players = [];

        foreach ($team->teamPlayers ?? [] as $teamPlayer) {
            $players[] = $teamPlayer->player->person;
        }

        return $players;
    }

    /**
     * Everybody with an e-mail address once, except the person who entered the result.
     *
     * @param list<Person> $persons
     *
     * @return list<Address>
     */
    private static function recipients(array $persons, ?AppUser $by): array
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

    private function isOver(Season $season): bool
    {
        return $season->endsOn < $this->clock->now()->setTime(hour: 0, minute: 0);
    }

    /**
     * One e-mail to all: they are only in the envelope (like BCC), so nobody sees the others' addresses; "To" shows
     * the sender's no-reply address, which gets no copy.
     *
     * @param non-empty-list<Address> $recipients
     * @param array<string, mixed> $context
     */
    private function send(array $recipients, string $subject, string $template, array $context): void
    {
        $sender = Address::create($this->sender);
        $email = new TemplatedEmail()
            ->from($sender)
            ->to($sender)
            ->subject($subject)
            ->htmlTemplate('emails/' . $template . '.html.twig')
            ->textTemplate('emails/' . $template . '.txt.twig')
            ->context([...$context, 'contact_url' => $this->url('app_contact')]);

        try {
            $this->mailer->send($email, new Envelope($sender, $recipients));
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Sending the result e-mail failed: {message}', [
                'message' => $exception->getMessage(),
                'subject' => $subject,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function url(string $route, array $parameters = []): string
    {
        return $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
