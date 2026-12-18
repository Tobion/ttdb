<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\GroupResults;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputType;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Games of a tournament group with the set inputs of the match report (same parser) and the games as loaded (to
 * apply only the changed rows, SPEC §2.3). The players' statuses are in the TK section: {@see GroupAdminType}.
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

        $builder->add($games)->add('loaded', HiddenType::class);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GroupResultData::class]);
        $resolver->setRequired('group');
        $resolver->setAllowedTypes('group', TournamentGroup::class);
    }
}
