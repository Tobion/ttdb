<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GroupResults;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputType;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Games of a tournament group with the set inputs of the match report (same parser), the players' statuses (only
 * the TK – "correct" – changes them) and the games as loaded (to apply only the changed rows, SPEC §2.3).
 */
final class GroupResultType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $group = $options['group'] instanceof TournamentGroup
            ? $options['group']
            : throw new \LogicException('The "group" option is required.');
        $games = $builder->create('games', FormType::class, ['label' => false, 'data_class' => null]);

        // The players' names are rendered by the template (from the game order), not as translated labels.
        foreach (GroupResults::games($group) as [$number]) {
            $games->add((string) $number, GameInputType::class, [
                'label' => false,
                'property_path' => '[' . $number . ']',
            ]);
        }

        $statuses = $builder->create('statuses', FormType::class, ['label' => false, 'data_class' => null]);

        foreach ($group->entries as $membership) {
            $statuses->add($membership->entry->id->toRfc4122(), EnumType::class, [
                'class' => EntryStatus::class,
                'label' => false,
                'choice_label' => static fn(EntryStatus $status): string => 'tournament.status.' . $status->value,
                'property_path' => '[' . $membership->entry->id->toRfc4122() . ']',
                'disabled' => !$options['correct'],
            ]);
        }

        $builder->add($games)->add($statuses)->add('loaded', HiddenType::class);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GroupResultData::class, 'correct' => false]);
        $resolver->setRequired('group');
        $resolver->setAllowedTypes('group', TournamentGroup::class);
        $resolver->setAllowedTypes('correct', 'bool');
    }
}
