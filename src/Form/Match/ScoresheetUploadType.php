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
 * Photo of the paper match form. The browser downscales it to ~1600 px JPEG before uploading
 * (scoresheet-upload Stimulus controller); the limits here also cover uploads without JavaScript.
 */
final class ScoresheetUploadType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('photo', FileType::class, [
            'label' => 'scoresheet.photo',
            'help' => 'scoresheet.photo_help',
            'attr' => [
                'accept' => 'image/jpeg,image/png,image/webp',
                'capture' => 'environment',
                'data-scoresheet-upload-target' => 'input',
                'data-action' => 'scoresheet-upload#resize',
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
