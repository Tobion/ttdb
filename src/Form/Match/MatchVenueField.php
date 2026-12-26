<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
use App\Entity\Venue;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Options of the venue select (EntityType) when the teams arrange the date of a match or the TK sets it: {@see MatchVenueChoices} in groups, with
 * the evening of the club's home matches, e.g. "Turnhalle (Swiss Life), Mo 19:30".
 */
final readonly class MatchVenueField
{
    public function __construct(
        private MatchVenueChoices $venueChoices,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function options(TeamMatch $match): array
    {
        return [
            'label' => 'match.venue',
            'class' => Venue::class,
            'choices' => $this->venueChoices->forMatch($match),
            'group_by' => fn(Venue $venue): string => $this->venueChoices->group($venue, $match),
            'choice_label' => $this->label(...),
            'choice_translation_domain' => false,
            'required' => false,
            'placeholder' => 'match.no_venue',
            'autocomplete' => true,
            'tom_select_options' => ['lockOptgroupOrder' => true],
        ];
    }

    private function label(Venue $venue): string
    {
        return sprintf(
            '%s (%s), %s %s',
            $venue->name,
            $venue->club->shortName,
            $this->translator->trans('weekday_short.' . $venue->weekday->value),
            $venue->defaultStartTime->format('H:i'),
        );
    }
}
