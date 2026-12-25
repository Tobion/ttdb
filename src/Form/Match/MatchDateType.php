<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The date and venue the two teams agreed on, for a match without a date (SPEC §2.4).
 */
final class MatchDateType extends AbstractType
{
    public function __construct(
        private readonly MatchDateCheck $check,
        private readonly MatchVenueField $venueField,
    ) {}

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TeamMatch $match */
        $match = $options['match'];

        $builder->add('scheduledAt', DateTimeType::class, [
            'label' => 'match.scheduled_at',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'constraints' => [new Callback(function (
                ?\DateTimeImmutable $date,
                ExecutionContextInterface $context,
            ) use ($match): void {
                if (null !== $date) {
                    $this->check->validate($date, $match->competition->season, $context);
                }
            })],
        ])->add('venue', EntityType::class, [
            ...$this->venueField->options($match),
            'help' => 'match.date.venue_help',
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MatchDateData::class]);
        $resolver->setRequired('match');
        $resolver->setAllowedTypes('match', TeamMatch::class);
    }
}
