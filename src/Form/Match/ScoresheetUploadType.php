<?php

declare(strict_types=1);

namespace App\Form\Match;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Photo of the paper match form, a button on the match page: choosing a photo uploads it right away;
 * the browser downscales it to ~1600 px JPEG first (scoresheet-upload Stimulus controller). The limits
 * here also cover uploads without JavaScript (then with a submit button).
 */
final class ScoresheetUploadType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('photo', FileType::class, [
            'label' => 'scoresheet.upload',
            'label_attr' => ['class' => 'button button--secondary', 'data-scoresheet-upload-target' => 'label'],
            'attr' => [
                'accept' => 'image/jpeg,image/png,image/webp',
                'capture' => 'environment',
                'data-scoresheet-upload-target' => 'input',
                'data-action' => 'scoresheet-upload#upload',
                'class' => 'visually-hidden-input',
            ],
            'constraints' => [
                new NotNull(message: 'scoresheet.photo_required'),
                new Image(
                    maxSize: '10M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    maxWidth: 8000,
                    maxHeight: 8000,
                    mimeTypesMessage: 'scoresheet.photo_type',
                ),
            ],
        ]);
    }
}
