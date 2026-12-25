<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cup: the date and venue the two teams agreed on (SPEC §2.4) – in the future, within the season.
 */
final class MatchDateType extends AbstractType
{
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly MatchVenueChoices $venueChoices,
    ) {}

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TeamMatch $match */
        $match = $options['match'];
        $season = $match->competition->season;

        $builder->add('scheduledAt', DateTimeType::class, [
            'label' => 'match.scheduled_at',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'constraints' => [new Callback(
                fn(?\DateTimeImmutable $date, ExecutionContextInterface $context) => $this->validateDate(
                    $date,
                    $season,
                    $context,
                ),
            )],
        ])->add('venue', EntityType::class, [
            'label' => 'match.venue',
            'help' => 'match.date.venue_help',
            'class' => Venue::class,
            'choices' => $this->venueChoices->forMatch($match),
            'group_by' => fn(Venue $venue): string => $this->venueChoices->group($venue, $match),
            'choice_label' => $this->venueLabel(...),
            'choice_translation_domain' => false,
            'required' => false,
            'placeholder' => 'match.no_venue',
            'autocomplete' => true,
            'tom_select_options' => ['lockOptgroupOrder' => true],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MatchDateData::class]);
        $resolver->setRequired('match');
        $resolver->setAllowedTypes('match', TeamMatch::class);
    }

    /**
     * With the evening of the club's home matches: "Turnhalle (Swiss Life), Montag 19:30".
     */
    private function venueLabel(Venue $venue): string
    {
        return sprintf(
            '%s (%s), %s %s',
            $venue->name,
            $venue->club->shortName,
            $this->translator->trans('weekday.' . $venue->weekday->value),
            $venue->defaultStartTime->format('H:i'),
        );
    }

    private function validateDate(?\DateTimeImmutable $date, Season $season, ExecutionContextInterface $context): void
    {
        if (null === $date) {
            return;
        }

        if ($date <= $this->clock->now()) {
            $context->addViolation('match.date_in_past');

            return;
        }

        if ($date->format('Y-m-d') > $season->endsOn->format('Y-m-d')) {
            $context->addViolation('match.date_after_season', ['%date%' => $season->endsOn->format('d.m.Y')]);
        }
    }
}
