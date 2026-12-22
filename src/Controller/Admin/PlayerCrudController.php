<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Player\CurrentClassification;
use App\Entity\AppUser;
use App\Entity\Classification;
use App\Entity\Player;
use App\Form\Admin\ClassificationData;
use App\Form\Admin\ClassificationType;
use App\Query\PlayerRatingQuery;
use App\Repository\ClassificationRepository;
use App\Repository\SeasonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function Symfony\Component\Translation\t;

/**
 * Players with their classification history. Classifications are changed one by one (SPEC §2.5);
 * players and registrations are created by the clubs (M4).
 *
 * @extends AbstractCrudController<Player>
 */
final class PlayerCrudController extends AbstractCrudController
{
    /** @var ?array<string, Classification> player id => classification in the current season */
    private ?array $currentClassifications = null;

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly ClassificationRepository $classifications,
        private readonly CurrentClassification $currentClassification,
        private readonly SeasonRepository $seasons,
        private readonly EntityManagerInterface $entityManager,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly PlayerRatingQuery $ratings,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Player::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('player.singular')
            ->setEntityLabelInPlural('player.plural')
            ->setDefaultSort(['licenceNumber' => 'ASC'])
            ->setSearchFields(['person.lastName', 'person.firstName', 'licenceNumber']);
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
            ->addSelect('eagerPerson');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        // The name links to the person (contact data, player, account) in the admin.
        yield TextField::new('person.sortName', 'player.name')
            ->setSortable(false)
            ->renderAsHtml()
            ->formatValue(fn(mixed $value, Player $player): string => sprintf(
                '<a href="%s">%s</a>',
                $this->generateUrl('admin_person_detail', ['entityId' => $player->person->id->toRfc4122()]),
                htmlspecialchars($player->person->sortName),
            ));
        yield IntegerField::new('licenceNumber', 'player.licence_number');
        yield TextField::new('currentClassification', 'player.current_classification')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue($this->formatCurrentClassification(...));
        yield TextField::new('latestRating', 'player.latest_rating')
            ->setVirtual(true)
            ->setValue('')
            ->onlyOnDetail()
            ->formatValue($this->formatLatestRating(...));
        yield TextField::new('classificationHistory', 'player.classification_history')
            ->setVirtual(true)
            ->setValue('')
            ->onlyOnDetail()
            ->renderAsHtml()
            ->formatValue($this->formatClassificationHistory(...));
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(PlayerCurrentSeasonFilter::new('inCurrentSeason', 'player.filter_in_current_season'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $changeClassification = Action::new(
            'changeClassification',
            'player.change_classification',
            'fa fa-ranking-star',
        )->linkToRoute('admin_player_change_classification', static fn(Player $player): array => [
            'id' => $player->id->toRfc4122(),
        ]);

        $publicPage = Action::new(
            'publicPage',
            'action.public_page',
            'fa fa-arrow-up-right-from-square',
        )->linkToUrl(fn(Player $player): string => $this->generateUrl('app_player_show', [
            'id' => $player->id->toRfc4122(),
        ]))->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener']);

        $history = Action::new(
            'history',
            'audit.history',
            'fa fa-clock-rotate-left',
        )->linkToUrl(fn(Player $player): string => AuditLogCrudController::historyUrl(
            $this->adminUrlGenerator,
            $player->id,
        ));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $changeClassification)
            ->add(Crud::PAGE_DETAIL, $changeClassification)
            ->add(Crud::PAGE_INDEX, $publicPage)
            ->add(Crud::PAGE_DETAIL, $publicPage)
            ->add(Crud::PAGE_INDEX, $history)
            ->add(Crud::PAGE_DETAIL, $history);
    }

    #[AdminRoute('/{id}/classification', name: 'change_classification', options: ['methods' => ['GET', 'POST']])]
    public function changeClassification(#[MapEntity(id: 'id')] Player $player, Request $request): Response
    {
        $data = new ClassificationData();
        $data->validFrom = $this->clock->now()->setTime(hour: 0, minute: 0);
        $data->value = $this->classifications->findEffective($player, $data->validFrom)?->value;

        $form = $this->createForm(ClassificationType::class, $data, [
            'csrf_token_id' => DtoCrudController::CSRF_TOKEN_ID,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $data->validFrom) {
            $user = $this->getUser();
            // Every change is a new history row; confirming means setting it again without "provisional".
            $this->entityManager->persist(
                new Classification(
                    $player,
                    (int) $data->value,
                    $data->provisional,
                    $data->validFrom,
                    $this->clock->now(),
                    $user instanceof AppUser ? $user : null,
                    $data->resetsRating,
                ),
            );
            $this->entityManager->flush();
            $this->addFlash('success', t(
                'player.classification_changed',
                ['%player%' => $player->person->fullName],
                domain: 'admin',
            ));

            return $this->redirectToRoute('admin_player_index');
        }

        return $this->render(
            'admin/form.html.twig',
            [
                'form' => $form,
                'title' => t(
                    'player.change_classification_of',
                    ['%player%' => $player->person->fullName],
                    domain: 'admin',
                ),
                'back_url' => $this->generateUrl('admin_player_index'),
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    private function formatCurrentClassification(mixed $value, Player $player): string
    {
        // One query for the whole list instead of one per row.
        if (null === $this->currentClassifications) {
            // From the current season of every region (SPEC §2.9).
            $this->currentClassifications = [];

            foreach ($this->seasons->findAllCurrent() as $season) {
                $this->currentClassifications += $this->currentClassification->ofSeason($season);
            }
        }

        $classification = $this->currentClassifications[$player->id->toRfc4122()] ?? null;

        return null === $classification ? '–' : self::describe($classification);
    }

    private function formatLatestRating(mixed $value, Player $player): string
    {
        $latest = $this->ratings->latest($player);

        if (null === $latest) {
            return '–';
        }

        $range = match (true) {
            null === $latest['min'] && null === $latest['max'] => 'alle',
            null === $latest['min'] => sprintf('bis %d', (int) $latest['max']),
            null === $latest['max'] => sprintf('ab %d', $latest['min']),
            default => sprintf('%d–%d', $latest['min'], $latest['max']),
        };

        return sprintf(
            '%d (Stand %s, Saison %s) → Klassierung %d (Elo %s)',
            $latest['rating'],
            $latest['day']->format('d.m.Y'),
            $latest['season'],
            $latest['classification'],
            $range,
        );
    }

    private function formatClassificationHistory(mixed $value, Player $player): string
    {
        $history = $this->classifications->findBy(['player' => $player], ['setAt' => 'DESC', 'id' => 'DESC']);

        if ([] === $history) {
            return '–';
        }

        $items = array_map(static fn(Classification $classification): string => sprintf(
            '<li>%s (gültig ab %s, gesetzt %s)</li>',
            htmlspecialchars(self::describe($classification)),
            $classification->validFrom->format('d.m.Y'),
            $classification->setAt->format('d.m.Y H:i'),
        ), $history);

        return '<ul>' . implode('', $items) . '</ul>';
    }

    private static function describe(Classification $classification): string
    {
        return $classification->provisional
            ? $classification->value . ' (provisorisch)'
            : (string) $classification->value;
    }
}
