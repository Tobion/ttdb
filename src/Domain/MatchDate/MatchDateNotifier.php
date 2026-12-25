<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Notification\GroupMailer;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tells the players of both cup teams about the date of their match (SPEC §2.4 "Arranging the date"), except the
 * person who entered it.
 */
final readonly class MatchDateNotifier
{
    public function __construct(
        private GroupMailer $mailer,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    /**
     * @param \DateTimeImmutable|null $previous the date before, null if there was none
     */
    public function agreed(TeamMatch $match, ?\DateTimeImmutable $previous, AppUser $by): void
    {
        $recipients = GroupMailer::recipients([
            ...($match->homeTeam?->contactPersons() ?? []),
            ...($match->awayTeam?->contactPersons() ?? []),
        ], $by);

        if ([] === $recipients) {
            return;
        }

        $title = sprintf('%s – %s', $match->homeTeam?->name, $match->awayTeam?->name);
        $moved = null !== $previous && $previous->getTimestamp() !== $match->scheduledAt?->getTimestamp();

        $this->mailer->send(
            $recipients,
            sprintf('%s: %s', null === $previous ? 'Termin eingetragen' : 'Termin geändert', $title),
            'match_date_agreed',
            [
                'title' => $title,
                'match' => $match,
                'changed' => null !== $previous,
                'previous' => $moved ? $previous : null,
                'by' => $by->person->fullName,
                'url' => $this->urlGenerator->generate(
                    'app_match_show',
                    ['id' => $match->id],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ],
        );
    }
}
