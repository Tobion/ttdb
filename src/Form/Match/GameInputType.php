<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameInputParser;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class GameInputType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        for ($set = 1; $set <= 5; ++$set) {
            $builder->add('set' . $set, TextType::class, [
                'label' => 'match.set',
                'label_translation_parameters' => ['%number%' => $set],
                'required' => false,
                'attr' => [
                    'class' => 'set-input',
                    // Digits with a point or comma: set_score_controller.js adds the colon and turns these into colon or minus.
                    'inputmode' => 'decimal',
                    'autocomplete' => 'off',
                    'size' => 5,
                    'data-action' => 'input->set-score#separate blur->set-score#expand',
                ],
            ]);
        }

        $builder->add('setScore', TextType::class, [
            'label' => 'match.set_score_only',
            'required' => false,
            'attr' => [
                'class' => 'set-input',
                'inputmode' => 'decimal',
                'autocomplete' => 'off',
                'size' => 4,
                'data-action' => 'input->set-score#separateSets',
            ],
        ])->add('outcome', ChoiceType::class, [
            'label' => 'match.outcome',
            'choices' => [
                'match.outcome_played' => GameInputParser::OUTCOME_PLAYED,
                'match.outcome_walkover_home' => GameInputParser::OUTCOME_WALKOVER_HOME,
                'match.outcome_walkover_away' => GameInputParser::OUTCOME_WALKOVER_AWAY,
                'match.outcome_not_played' => GameInputParser::OUTCOME_NOT_PLAYED,
            ],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GameInputData::class, 'error_bubbling' => false]);
    }
}
