<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Person\PersonDeletion;
use App\Domain\Person\PersonUses;
use App\Entity\Person;
use App\Form\Admin\PersonData;
use App\Form\Admin\PersonType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Persons; deleting one (e.g. a duplicate from the legacy import) only while nothing refers to it: the button is
 * on the detail page of an unused person only (checking every row of the list would cost queries per row), and
 * the delete itself checks again.
 *
 * @extends DtoCrudController<Person, PersonData>
 */
final class PersonCrudController extends DtoCrudController
{
    public function __construct(
        private readonly PersonDeletion $deletion,
    ) {}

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
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->remove(Crud::PAGE_INDEX, Action::DELETE)
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_DETAIL, Action::DELETE, fn(Action $action): Action => $action->displayIf(
                fn(Person $person): bool => $this->deletion->uses($person)->none(),
            ));
    }

    #[Override]
    public function delete(AdminContext $context): KeyValueStore|Response
    {
        $person = $context->getEntity()->getInstance();

        if ($person instanceof Person) {
            $uses = $this->deletion->uses($person);

            if (!$uses->none()) {
                foreach (self::usesMessages($uses) as $message) {
                    $this->addFlash('danger', $message);
                }

                return $this->redirectToRoute('admin_person_detail', ['entityId' => $person->id->toRfc4122()]);
            }
        }

        return parent::delete($context);
    }

    #[Override]
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        \assert($entityInstance instanceof Person, description: 'person');
        $this->deletion->delete($entityInstance);
    }

    /**
     * @return list<TranslatableInterface>
     */
    private static function usesMessages(PersonUses $uses): array
    {
        $messages = [];

        if (null !== $uses->player) {
            $messages[] = null === $uses->player->licenceNumber
                ? t('person.delete_refused.player', domain: 'admin')
                : t(
                    'person.delete_refused.licensed_player',
                    ['%licence%' => $uses->player->licenceNumber],
                    domain: 'admin',
                );
        }

        if (null !== $uses->account) {
            $messages[] = t('person.delete_refused.account', ['%email%' => $uses->account->email], domain: 'admin');
        }

        if ($uses->captaincies > 0) {
            $messages[] = t('person.delete_refused.captain', ['%count%' => $uses->captaincies], domain: 'admin');
        }

        return $messages;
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
