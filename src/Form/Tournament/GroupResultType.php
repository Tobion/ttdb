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
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Games of a tournament group with the set inputs of the match report (same parser) and the players'
 * statuses. Games already entered are read-only unless "correct" (TK).
 */
final class GroupResultType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $group = $options['group'] instanceof TournamentGroup
            ? $options['group']
            : throw new \LogicException('The "group" option is required.');
        $entered = array_map(static fn($game): int => $game->number, $group->games->toArray());

        $games = $builder->create('games', FormType::class, ['label' => false, 'data_class' => null]);

        // The players' names are rendered by the template (from the game order), not as translated labels.
        foreach (GroupResults::order($group) as [$number]) {
            $games->add((string) $number, GameInputType::class, [
                'label' => false,
                'property_path' => '[' . $number . ']',
                'disabled' => !$options['correct'] && in_array($number, $entered, strict: true),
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

        $builder->add($games)->add($statuses);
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
