<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\MatchDateProposal;
use App\Entity\TeamMatch;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A team proposes dates for the match to the other one (SPEC §2.2.5, §2.4).
 */
final class MatchDateProposalType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TeamMatch $match */
        $match = $options['match'];
        $builder->add('dates', CollectionType::class, [
            'label' => false,
            'entry_type' => ProposedDateType::class,
            'entry_options' => ['match' => $match],
        ])->add('note', TextareaType::class, [
            'label' => 'match.proposal.note',
            'help' => $match->hasValidDate() ? 'match.reschedule.note_help' : 'match.proposal.note_help',
            'required' => false,
            'attr' => ['rows' => 3, 'maxlength' => MatchDateProposal::MAX_NOTE_LENGTH],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MatchDateProposalData::class]);
        $resolver->setRequired('match');
        $resolver->setAllowedTypes('match', TeamMatch::class);
    }
}
