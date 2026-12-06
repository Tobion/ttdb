<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AppUser;
use App\Entity\ContentBlock;
use App\Form\Admin\ContentBlockData;
use App\Form\Admin\ContentBlockType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The editable texts of the site (SPEC §2.7), e.g. the start page text: the rows exist (migration),
 * the TK only edits them.
 *
 * @extends DtoCrudController<ContentBlock, ContentBlockData>
 */
final class ContentBlockCrudController extends DtoCrudController
{
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return ContentBlock::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('content.singular')
            ->setEntityLabelInPlural('content.plural')
            ->setDefaultSort(['key' => 'ASC']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('keyLabel', 'content.key')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(fn(mixed $value, ContentBlock $block): string => $this->translator->trans(
                'content.key_' . $block->key->value,
                domain: 'admin',
            ));
        yield DateTimeField::new('updatedAt', 'content.updated_at');
        yield TextField::new('updatedBy.person.fullName', 'content.updated_by')->setSortable(false);
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    #[Override]
    protected function formType(): string
    {
        return ContentBlockType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        throw new \LogicException('Content blocks are created by migrations.');
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return ContentBlockData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        throw new \LogicException('Content blocks are created by migrations.');
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $user = $this->getUser();
        $entity->rewrite($data->body, $user instanceof AppUser ? $user : null, $this->clock->now());
    }
}
