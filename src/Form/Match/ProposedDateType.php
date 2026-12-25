<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A row of {@see MatchDateProposalType}.
 */
final class ProposedDateType extends AbstractType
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

        $builder->add('date', DateType::class, [
            'label' => 'match.proposal.date',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ])->add('time', TimeType::class, [
            'label' => 'match.proposal.time',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ])->add('venue', EntityType::class, $this->venueField->options($match));
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProposedDateData::class,
            'label' => false,
            'constraints' => fn(\Symfony\Component\OptionsResolver\Options $options): array => [
                new Callback(function (ProposedDateData $data, ExecutionContextInterface $context) use (
                    $options,
                ): void {
                    /** @var TeamMatch $match */
                    $match = $options['match'];
                    $this->validate($data, $match, $context);
                }),
            ],
        ]);
        $resolver->setRequired('match');
        $resolver->setAllowedTypes('match', TeamMatch::class);
    }

    private function validate(ProposedDateData $data, TeamMatch $match, ExecutionContextInterface $context): void
    {
        if (null === $data->date) {
            return;
        }

        $date = $data->toProposedDate();

        if (null === $date) {
            $context->buildViolation('match.time_required')->atPath('time')->addViolation();

            return;
        }

        $this->check->validate($date->startsAt, $match->competition->season, $context, 'date');
    }
}
