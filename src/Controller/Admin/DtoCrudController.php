<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Override;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * EasyAdmin CRUD controller whose "new" and "edit" pages use a form DTO instead of binding the form to
 * the entity: entities only change through their intention-revealing methods (see AGENTS.md), which
 * the subclass calls in {@see createFromFormData()} and {@see updateFromFormData()}. Index, detail,
 * search, filters and permissions remain EasyAdmin's.
 *
 * @template TEntity of object
 * @template TData of object
 *
 * @extends AbstractCrudController<TEntity>
 */
abstract class DtoCrudController extends AbstractCrudController
{
    /**
     * Session-based CSRF token for admin forms: the stateless "submit" token needs the app's JavaScript
     * (csrf-protection controller), which EasyAdmin pages don't load – once a session used it on the
     * public site, admin forms without it were rejected.
     */
    public const string CSRF_TOKEN_ID = 'admin';

    private EntityManagerInterface $entityManager;
    private AdminUrlGeneratorInterface $adminUrlGenerator;

    /**
     * @return class-string a form type with a boolean "edit" option and TData as data class
     */
    abstract protected function formType(): string;

    /**
     * @return TData
     */
    abstract protected function newFormData(): object;

    /**
     * @param TEntity $entity
     *
     * @return TData
     */
    abstract protected function editFormData(object $entity): object;

    /**
     * Creates the entity; it is persisted and flushed afterwards.
     *
     * @param TData $data
     *
     * @return TEntity
     */
    abstract protected function createFromFormData(object $data): object;

    /**
     * @param TEntity $entity
     * @param TData $data
     */
    abstract protected function updateFromFormData(object $entity, object $data): void;

    #[Required]
    public function setDtoCrudDependencies(
        EntityManagerInterface $entityManager,
        AdminUrlGeneratorInterface $adminUrlGenerator,
    ): void {
        $this->entityManager = $entityManager;
        $this->adminUrlGenerator = $adminUrlGenerator;
    }

    #[Override]
    public function new(AdminContext $context): Response
    {
        $data = $this->newFormData();
        $form = $this->createForm($this->formType(), $data, [
            'edit' => false,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            ...$this->formOptions(null),
        ]);

        return $this->handleDtoForm(
            $context,
            $form,
            apply: function () use ($data): void {
                $this->entityManager->persist($this->createFromFormData($data));
            },
            title: 'page.new',
            flash: 'flash.created',
        );
    }

    #[Override]
    public function edit(AdminContext $context): Response
    {
        /** @var TEntity $entity */
        $entity = $context->getEntity()->getInstance() ?? throw $this->createNotFoundException();
        $data = $this->editFormData($entity);
        $form = $this->createForm($this->formType(), $data, [
            'edit' => true,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            ...$this->formOptions($entity),
        ]);

        return $this->handleDtoForm(
            $context,
            $form,
            apply: function () use ($entity, $data): void {
                $this->updateFromFormData($entity, $data);
            },
            title: 'page.edit',
            flash: 'flash.saved',
        );
    }

    /**
     * Additional options of the form type.
     *
     * @param TEntity|null $entity null when creating
     *
     * @return array<string, mixed>
     */
    protected function formOptions(?object $entity): array
    {
        return [];
    }

    protected function indexUrl(): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(static::class)
            ->setAction(Action::INDEX)
            ->generateUrl();
    }

    /**
     * Renders a form on an EasyAdmin page (also used by custom actions with their own forms).
     */
    protected function renderAdminForm(FormInterface $form, TranslatableInterface|string $title): Response
    {
        return $this->render(
            'admin/form.html.twig',
            ['form' => $form, 'title' => $title, 'back_url' => $this->indexUrl()],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    /**
     * @param \Closure(): void $apply
     */
    private function handleDtoForm(
        AdminContext $context,
        FormInterface $form,
        \Closure $apply,
        string $title,
        string $flash,
    ): Response {
        $form->handleRequest($context->getRequest());

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $apply();
                $this->entityManager->flush();
                $this->addFlash('success', t($flash, domain: 'admin'));

                return $this->redirect($this->indexUrl());
            } catch (\InvalidArgumentException $exception) {
                // Safety net: the entity rejected a value the form constraints did not catch.
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        $entityLabel = $context->getCrud()?->getEntityLabelInSingular() ?? '';

        return $this->renderAdminForm($form, t($title, ['%entity%' => $entityLabel], domain: 'admin'));
    }
}
