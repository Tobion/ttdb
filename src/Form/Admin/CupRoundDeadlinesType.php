<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Season;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Until when the rounds of a cup bracket have to be played (SPEC §2.4): an optional date per round, field name
 * "round_<number>".
 */
final class CupRoundDeadlinesType extends AbstractType
{
    public static function field(int $round): string
    {
        return 'round_' . $round;
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<int, TranslatableMessage> $rounds */
        $rounds = $options['rounds'];
        /** @var Season $season */
        $season = $options['season'];

        foreach ($rounds as $number => $name) {
            $builder->add(self::field($number), DateType::class, [
                'label' => $name,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'constraints' => [new Assert\Range(
                    notInRangeMessage: 'cup.deadline_outside_season',
                    min: $season->startsOn,
                    max: $season->endsOn,
                )],
            ]);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['rounds', 'season']);
        $resolver->setAllowedTypes('rounds', 'array');
        $resolver->setAllowedTypes('season', Season::class);
        $resolver->setDefaults(['constraints' => [new Assert\Callback(self::validateOrder(...))]]);
    }

    /**
     * A round can't end before the one before it.
     *
     * @param array<string, ?\DateTimeImmutable> $deadlines
     */
    private static function validateOrder(array $deadlines, ExecutionContextInterface $context): void
    {
        $previous = null;

        foreach ($deadlines as $field => $deadline) {
            if (null === $deadline) {
                continue;
            }

            if (null !== $previous && $deadline < $previous) {
                $context
                    ->buildViolation('cup.deadline_before_previous_round')
                    ->atPath('[' . $field . ']')
                    ->addViolation();
            }

            $previous = $deadline;
        }
    }
}
