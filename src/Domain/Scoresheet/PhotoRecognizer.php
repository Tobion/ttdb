<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Entity\AppUser;
use App\Entity\ScoresheetRecognition;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Keeps an uploaded photo temporarily, has it read and logs the recognition (usage, cost) – whether or not
 * the result is saved later.
 */
final readonly class PhotoRecognizer
{
    public function __construct(
        private ScoresheetStorage $storage,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @template T of SheetReading
     *
     * @param File $file validated image ({@see \App\Form\Match\ScoresheetUploadType})
     * @param \Closure(string, string): T $read reads the image data of a media type
     *
     * @return array{T, string} the reading and the name of the temporary photo
     *
     * @throws ScoresheetUnreadable the photo is discarded, the results must be entered by hand
     */
    public function recognize(File $file, TeamMatch|TournamentGroup $sheetOf, AppUser $user, \Closure $read): array
    {
        $image = $file->getContent();
        $photo = $this->storage->storeTemporary($image, $file->guessExtension() ?? 'jpg');
        $recognition = new ScoresheetRecognition($sheetOf, $user, $this->clock->now());
        $this->entityManager->persist($recognition);

        try {
            $reading = $read($image, (string) $file->getMimeType());
        } catch (ScoresheetUnreadable $exception) {
            $this->entityManager->flush();
            $this->storage->deleteTemporary($photo);
            $this->logger->warning('Scoresheet recognition failed: {message}', [
                'message' => $exception->getMessage(),
                $sheetOf instanceof TeamMatch ? 'match' : 'tournamentGroup' => $sheetOf->id->toRfc4122(),
            ]);

            throw $exception;
        }

        $recognition->markRecognized($reading->model, $reading->inputTokens, $reading->outputTokens);
        $this->entityManager->flush();

        return [$reading, $photo];
    }
}
