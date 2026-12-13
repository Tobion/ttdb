<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Region;
use App\Repository\RegionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates a region (SPEC §2.9) – e.g. before importing its old seasons into a database without the admin running.
 * An existing region of that slug is left as it is.
 */
#[AsCommand(name: 'app:region:create', description: 'Create a region (seasons and clubs belong to one)')]
final readonly class CreateRegionCommand
{
    public function __construct(
        private RegionRepository $regions,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] CreateRegionInput $input): int
    {
        $existing = $this->regions->findOneBySlug($input->slug);

        if (null !== $existing) {
            $io->note(sprintf('The region "%s" exists already: %s.', $existing->slug, $existing->name));

            return Command::SUCCESS;
        }

        try {
            $region = new Region($input->name, $input->shortName, $input->slug);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->persist($region);
        $this->entityManager->flush();
        $io->success(sprintf('Region "%s" created: %s.', $region->slug, $region->name));

        return Command::SUCCESS;
    }
}
