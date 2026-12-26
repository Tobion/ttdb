<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Repository\AppUserRepository;
use App\Repository\ClubRepository;
use App\Repository\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates an account, e.g. the first TK account after deployment. Further accounts are created by the
 * TK in the admin area. An existing person with the email address (e.g. an imported player) gets the account.
 */
#[AsCommand(name: 'app:user:create', description: 'Create a user account (login via magic link)')]
final readonly class CreateUserCommand
{
    public function __construct(
        private AppUserRepository $users,
        private ClubRepository $clubs,
        private PersonRepository $persons,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] CreateUserInput $input): int
    {
        if (null !== $this->users->findOneByEmail($input->email)) {
            $io->error(sprintf('An account with the email address "%s" already exists.', $input->email));

            return Command::FAILURE;
        }

        $clubEntity = null;

        if (null !== $input->club) {
            $clubEntity = $this->clubs->findOneBySlug($input->club);

            if (null === $clubEntity) {
                $io->error(sprintf('There is no club with the slug "%s".', $input->club));

                return Command::FAILURE;
            }
        }

        // An existing person with this email (e.g. an imported player) gets the account, so it is linked to
        // their player profile; otherwise a new person is created.
        $person = $this->persons->findOneByEmail($input->email);

        if (null !== $person) {
            $account = $this->users->findOneBy(['person' => $person]);

            if (null !== $account) {
                $io->error(sprintf(
                    'The email address belongs to %s, who already has the account %s.',
                    $person->fullName,
                    $account->email,
                ));

                return Command::FAILURE;
            }

            $io->note(sprintf('The account belongs to the existing person %s.', $person->fullName));
        }

        if (null === $person) {
            $person = new Person($input->firstName, $input->lastName);
            $person->changeContact(email: $input->email);
        }

        $user = new AppUser($person, $input->email);
        $user->grantTk($input->tk);

        if (null !== $clubEntity) {
            $user->makeAdminOf($clubEntity);
        }

        $this->entityManager->persist($person);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(sprintf('Created account %s (%s).', $user->email, implode(', ', $user->getRoles())));

        return Command::SUCCESS;
    }
}
