<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Account\AccountManager;
use App\Domain\Authentication\LoginLinkSender;
use App\Entity\AppUser;
use App\Entity\Club;
use App\Form\Admin\AccountData;
use App\Form\Admin\AccountType;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Login accounts (SPEC §3): the TK creates those with a role, players and captains get theirs at the first login. "Anmeldelink senden" emails a login link, e.g. to
 * onboard a new club admin.
 *
 * @extends DtoCrudController<AppUser, AccountData>
 */
final class AppUserCrudController extends DtoCrudController
{
    public function __construct(
        private readonly AccountManager $accountManager,
        private readonly LoginLinkSender $loginLinkSender,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return AppUser::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('account.singular')
            ->setEntityLabelInPlural('account.plural')
            ->setDefaultSort(['email' => 'ASC'])
            ->setSearchFields(['email', 'person.lastName', 'person.firstName']);
    }

    /**
     * The list's associations in one query instead of one per row.
     */
    #[\Override]
    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->leftJoin('entity.person', 'eagerPerson')
            ->leftJoin('entity.clubAdmins', 'eagerClubAdmin')
            ->leftJoin('eagerClubAdmin.club', 'eagerClub')
            ->addSelect('eagerPerson', 'eagerClubAdmin', 'eagerClub');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        // The login e-mail and, if it differs, the person's (contact) e-mail: they are independent (SPEC §3).
        yield TextField::new('email', 'account.email')->renderAsHtml()->formatValue(
            fn(mixed $value, AppUser $user): string => $this->formatEmail($user),
        );
        // The name links to the person (contact data, player, account) in the admin.
        yield TextField::new('person.sortName', 'account.person')
            ->setSortable(false)
            ->renderAsHtml()
            ->formatValue(fn(mixed $value, AppUser $user): string => sprintf(
                '<a href="%s">%s</a>',
                $this->generateUrl('admin_person_detail', ['entityId' => $user->person->id->toRfc4122()]),
                htmlspecialchars($user->person->sortName),
            ));
        yield BooleanField::new('tk', 'account.tk')->renderAsSwitch(false);
        yield TextField::new('clubs', 'account.clubs')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(mixed $value, AppUser $user): string => implode(', ', array_map(
                static fn(Club $club): string => $club->name,
                $user->administeredClubs(),
            )));
        yield DateTimeField::new('lastLoginAt', 'account.last_login');
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $sendLoginLink = Action::new(
            'sendLoginLink',
            'account.send_login_link',
            'fa fa-envelope',
        )->linkToRoute('admin_app_user_send_login_link', fn(AppUser $user): array => [
            'id' => $user->id->toRfc4122(),
            'token' => $this->csrfTokenManager->getToken('send-login-link-' . $user->id->toRfc4122())->getValue(),
        ])->renderAsForm();

        return $actions->add(Crud::PAGE_INDEX, $sendLoginLink)->disable(Action::BATCH_DELETE);
    }

    #[AdminRoute('/{id}/send-login-link', name: 'send_login_link', options: ['methods' => ['POST']])]
    public function sendLoginLink(#[MapEntity(id: 'id')] AppUser $user, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(
            'send-login-link-' . $user->id->toRfc4122(),
            $request->query->getString('token'),
        )) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->loginLinkSender->send($user->email, $request);
        $this->addFlash('success', t('account.login_link_sent', ['%email%' => $user->email], domain: 'admin'));

        return $this->redirect($this->indexUrl());
    }

    private function formatEmail(AppUser $user): string
    {
        $login = htmlspecialchars($user->email);
        $html = sprintf('<a href="mailto:%s">%s</a>', $login, $login);
        $contact = $user->person->email;

        if ($contact === $user->email) {
            return $html;
        }

        $hint = null === $contact
            ? $this->translator->trans('account.no_contact_email', [], 'admin')
            : $this->translator->trans('account.other_contact_email', ['%email%' => $contact], 'admin');

        return sprintf('%s<br><span class="badge badge-warning">%s</span>', $html, htmlspecialchars($hint));
    }

    #[Override]
    protected function formType(): string
    {
        return AccountType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new AccountData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return AccountData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        return $this->accountManager->create($data->personToUse(), (string) $data->email, $data->tk, $data->clubs);
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $this->accountManager->update($entity, (string) $data->email, $data->tk, $data->clubs);
    }
}
