<?php

declare(strict_types=1);

namespace App\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Data: array{email: string}.
 */
final class LoginLinkRequestType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'login.email',
            'attr' => ['autocomplete' => 'email', 'autofocus' => true],
            'constraints' => [new NotBlank(), new Email(), new Length(max: 180)],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        // Shown e.g. if a company proxy removes the headers the stateless CSRF protection checks.
        $resolver->setDefaults(['csrf_message' => 'login.request_rejected']);
    }
}
