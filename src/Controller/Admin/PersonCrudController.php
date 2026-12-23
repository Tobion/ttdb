<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Person\PersonDeletion;
use App\Domain\Person\PersonUses;
use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Team;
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
use Symfony\Contracts\Translation\TranslatorInterface;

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
    /** @var array<string, PersonUses> what refers to the persons on the page, by id */
    private array $uses = [];

    public function __construct(
        private readonly PersonDeletion $deletion,
        private readonly TranslatorInterface $translator,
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
        yield TextField::new('company', 'person.company')->hideOnIndex();
        yield TextField::new('department', 'person.department')->hideOnIndex();
        yield TextField::new('address.street', 'person.street')->hideOnIndex();
        yield TextField::new('address.zip', 'person.zip')->hideOnIndex();
        yield TextField::new('address.city', 'person.city')->hideOnIndex();

        // Detail page: where the person is used (and why it can't be deleted), with links.
        yield TextField::new('usageAccount', 'person.usage.account')
            ->setVirtual(true)
            ->setValue('')
            ->onlyOnDetail()
            ->renderAsHtml()
            ->formatValue(fn(mixed $value, Person $person): string => $this->formatAccount($person));
        yield TextField::new('usagePlayer', 'person.usage.player')
            ->setVirtual(true)
            ->setValue('')
            ->onlyOnDetail()
            ->renderAsHtml()
            ->formatValue(fn(mixed $value, Person $person): string => $this->formatPlayer($person));
        yield TextField::new('usageCaptain', 'person.usage.captain_of')
            ->setVirtual(true)
            ->setValue('')
            ->onlyOnDetail()
            ->renderAsHtml()
            ->formatValue(fn(mixed $value, Person $person): string => $this->formatCaptainOf($person));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->remove(Crud::PAGE_INDEX, Action::DELETE)
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_DETAIL, Action::DELETE, fn(Action $action): Action => $action->displayIf(
                fn(Person $person): bool => $this->usesOf($person)->deletable(),
            ));
    }

    #[Override]
    public function delete(AdminContext $context): KeyValueStore|Response
    {
        $person = $context->getEntity()->getInstance();

        if ($person instanceof Person) {
            $uses = $this->deletion->uses($person);

            if (!$uses->deletable()) {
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

    private function usesOf(Person $person): PersonUses
    {
        return $this->uses[$person->id->toRfc4122()] ??= $this->deletion->uses($person);
    }

    private function formatAccount(Person $person): string
    {
        $account = $this->usesOf($person)->account;

        if (null === $account) {
            return '–';
        }

        $roles = array_map(fn(Club $club): string => $this->translator->trans(
            'person.usage.club_admin_of',
            ['%club%' => $club->name],
            'admin',
        ), $account->administeredClubs());

        if ($account->tk) {
            array_unshift($roles, $this->translator->trans('person.usage.tk', [], 'admin'));
        }

        return sprintf(
            '<a href="%s">%s</a>%s',
            $this->generateUrl('admin_app_user_detail', ['entityId' => $account->id->toRfc4122()]),
            htmlspecialchars($account->email),
            [] === $roles ? '' : htmlspecialchars(' · ' . implode(', ', $roles)),
        );
    }

    private function formatPlayer(Person $person): string
    {
        $player = $this->usesOf($person)->player;

        if (null === $player) {
            return '–';
        }

        return sprintf(
            '<a href="%s">%s</a>',
            $this->generateUrl('admin_player_detail', ['entityId' => $player->id->toRfc4122()]),
            htmlspecialchars(
                null === $player->licenceNumber
                    ? $this->translator->trans('person.usage.without_licence', [], 'admin')
                    : $this->translator->trans(
                        'person.usage.licence',
                        ['%licence%' => $player->licenceNumber],
                        'admin',
                    ),
            ),
        );
    }

    private function formatCaptainOf(Person $person): string
    {
        $teams = $this->usesOf($person)->captainOf;

        if ([] === $teams) {
            return '–';
        }

        return (
            '<ul class="list-unstyled mb-0">'
            . implode('', array_map(fn(Team $team): string => sprintf(
                '<li><a href="%s">%s</a> (%s, %s)</li>',
                $this->generateUrl('admin_team_detail', ['entityId' => $team->id->toRfc4122()]),
                htmlspecialchars($team->name),
                htmlspecialchars($team->competition->name),
                htmlspecialchars($team->competition->season->label),
            ), $teams))
            . '</ul>'
        );
    }

    /**
     * @return list<TranslatableInterface>
     */
    private static function usesMessages(PersonUses $uses): array
    {
        $messages = [];

        if (null !== $uses->player && $uses->playerTookPart) {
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

        if ([] !== $uses->captainOf) {
            $messages[] = t('person.delete_refused.captain', ['%count%' => count($uses->captainOf)], domain: 'admin');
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
