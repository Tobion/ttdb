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
 * several can be selected at once ("multiple", e.g. carrying over last season's players): checkboxes, otherwise an
 * autocomplete as in the match report (finds players by name and licence number, see assets/player_select.js).
 */
final class PlayerChoiceType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $multiple = true === $options['multiple'];
        $builder->add('players', EntityType::class, [
            'label' => $multiple ? 'club_admin.player.carry_over_select' : 'club_admin.player.select',
            'class' => Player::class,
            'choices' => $options['players'],
            'choice_label' => static fn(Player $player): string => sprintf(
                '%s%s',
                $player->person->sortName,
                null === $player->licenceNumber
                    ? ''
                    : sprintf($multiple ? ' (Lizenz %d)' : ' (%d)', $player->licenceNumber),
            ),
            // Tom Select copies an option's data-* attributes into its data ("licence").
            'choice_attr' => static fn(Player $player): array => (
                $multiple || null === $player->licenceNumber ? [] : ['data-licence' => (string) $player->licenceNumber]
            ),
            'multiple' => $multiple,
            'expanded' => $multiple,
            'attr' => $multiple ? ['class' => 'choice-list'] : [],
            'placeholder' => $multiple ? false : 'club_admin.player.select_placeholder',
            'constraints' => $multiple
                ? [new Count(min: 1, minMessage: 'club_admin.select_at_least_one')]
                : [new NotNull(message: 'club_admin.select_at_least_one')],
            ...(
                $multiple
                    ? []
                    : ['autocomplete' => true, 'tom_select_options' => ['searchField' => ['text', 'licence']]]
            ),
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
