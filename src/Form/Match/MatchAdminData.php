<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchStatus;
use App\Entity\TeamMatch;
use App\Entity\Venue;

/**
 * TK settings of a match: date/venue and status (incl. forfeit) and the public note.
 */
final class MatchAdminData
{
    public const string STATUS_RESULT = 'result';
    public const string STATUS_SCHEDULED = 'scheduled';
    public const string STATUS_POSTPONED = 'postponed';
    public const string STATUS_CANCELLED = 'cancelled';
    public const string STATUS_FORFEIT_HOME = 'forfeit_home';
    public const string STATUS_FORFEIT_AWAY = 'forfeit_away';
    public const string STATUS_FORFEIT_BOTH = 'forfeit_both';

    public ?\DateTimeImmutable $scheduledAt = null;

    public ?Venue $venue = null;

    public string $status = self::STATUS_SCHEDULED;

    public ?string $publicNote = null;

    public static function fromMatch(TeamMatch $match): self
    {
        $data = new self();
        $data->scheduledAt = $match->scheduledAt;
        $data->venue = $match->venue;
        $data->publicNote = $match->publicNote;
        $data->status = match ($match->status) {
            MatchStatus::Played => self::STATUS_RESULT,
            MatchStatus::Scheduled => self::STATUS_SCHEDULED,
            MatchStatus::Postponed => self::STATUS_POSTPONED,
            MatchStatus::Cancelled => self::STATUS_CANCELLED,
            MatchStatus::Forfeit => match ($match->forfeit) {
                Forfeit::Away => self::STATUS_FORFEIT_AWAY,
                Forfeit::Both => self::STATUS_FORFEIT_BOTH,
                default => self::STATUS_FORFEIT_HOME,
            },
        };

        return $data;
    }
}
