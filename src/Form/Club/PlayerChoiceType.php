<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Entity\Player;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Selection of players to register. The caller passes the selectable players ("players") and whether
 * several can be selected at once ("multiple", e.g. carrying over last season's players).
 */
final class PlayerChoiceType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('players', EntityType::class, [
            'label' => $options['multiple'] ? 'club_admin.player.carry_over_select' : 'club_admin.player.select',
            'class' => Player::class,
            'choices' => $options['players'],
            'choice_label' => static fn(Player $player): string => sprintf(
                '%s%s',
                $player->person->sortName,
                null === $player->licenceNumber ? '' : sprintf(' (Lizenz %d)', $player->licenceNumber),
            ),
            'multiple' => $options['multiple'],
            'expanded' => $options['multiple'],
            'attr' => $options['multiple'] ? ['class' => 'choice-list'] : [],
            'placeholder' => $options['multiple'] ? false : 'club_admin.player.select_placeholder',
            'constraints' => $options['multiple']
                ? [new Count(min: 1, minMessage: 'club_admin.select_at_least_one')]
                : [new NotNull(message: 'club_admin.select_at_least_one')],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('players');
        $resolver->setAllowedTypes('players', 'array');
        $resolver->setDefaults(['multiple' => false]);
        $resolver->setAllowedTypes('multiple', 'bool');
    }
}
