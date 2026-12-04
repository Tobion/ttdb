<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Person;
use App\Form\Admin\PersonData;
use App\Form\Admin\PersonType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;

/**
 * @extends DtoCrudController<Person, PersonData>
 */
final class PersonCrudController extends DtoCrudController
{
    #[Override]
    public static function getEntityFqcn(): string
    {
        return Person::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('person.singular')
            ->setEntityLabelInPlural('person.plural')
            ->setDefaultSort(['lastName' => 'ASC', 'firstName' => 'ASC'])
            ->setSearchFields(['lastName', 'firstName', 'email', 'company']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('lastName', 'person.last_name');
        yield TextField::new('firstName', 'person.first_name');
        yield EmailField::new('email', 'person.email');
        yield TelephoneField::new('phoneMobile', 'person.phone_mobile');
        yield TelephoneField::new('phoneBusiness', 'person.phone_business')->hideOnIndex();
        yield TelephoneField::new('phonePrivate', 'person.phone_private')->hideOnIndex();
        yield TextField::new('company', 'person.company');
        yield TextField::new('department', 'person.department')->hideOnIndex();
        yield TextField::new('address.street', 'person.street')->hideOnIndex();
        yield TextField::new('address.zip', 'person.zip')->hideOnIndex();
        yield TextField::new('address.city', 'person.city')->hideOnIndex();
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    #[Override]
    protected function formType(): string
    {
        return PersonType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new PersonData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return PersonData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        return $data->createEntity();
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $data->applyTo($entity);
    }
}
