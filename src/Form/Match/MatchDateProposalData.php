<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\MatchDate\ProposedDate;
use App\Entity\MatchDateProposal;
use App\Entity\TeamMatch;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The dates a team proposes: a fixed number of rows, the empty ones are ignored.
 */
final class MatchDateProposalData
{
    public const int ROWS = 6;

    /** @var array<int, ProposedDateData> */
    public array $dates = [];

    #[Assert\Length(max: MatchDateProposal::MAX_NOTE_LENGTH)]
    public ?string $note = null;

    /**
     * Rows with the home club's venue and its usual start time – or the team's own open proposal, to change it.
     */
    public static function forMatch(TeamMatch $match, ?MatchDateProposal $own): self
    {
        $data = new self();
        $data->note = $own?->note;

        foreach ($own->options ?? [] as $option) {
            $data->dates[] = ProposedDateData::of($option->startsAt, $option->venue);
        }

        $venue = MatchDateData::homeVenue($match);

        while (count($data->dates) < self::ROWS) {
            $data->dates[] = ProposedDateData::empty($venue);
        }

        return $data;
    }

    /**
     * The filled rows, each date and venue once.
     *
     * @return list<ProposedDate>
     */
    public function proposedDates(): array
    {
        $dates = [];

        foreach ($this->dates as $row) {
            $date = $row->toProposedDate();

            if (null !== $date) {
                $dates[$date->startsAt->format('Y-m-d H:i') . '|' . ($date->venue?->id->toRfc4122() ?? '')] = $date;
            }
        }

        return array_values($dates);
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        foreach ($this->dates as $row) {
            if (null !== $row->date) {
                return;
            }
        }

        $context->addViolation('match.proposal_empty');
    }
}
