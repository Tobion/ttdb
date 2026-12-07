<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Side;
use App\Domain\Player\CurrentClassification;
use App\Domain\Scoresheet\RosterPlayer;
use App\Domain\Scoresheet\ScoresheetContext;
use App\Domain\Scoresheet\ScoresheetReader;
use App\Domain\Scoresheet\ScoresheetStorage;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use App\Entity\AppUser;
use App\Entity\MatchScoresheet;
use App\Entity\Player;
use App\Entity\ScoresheetRecognition;
use App\Entity\TeamMatch;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Upload of a scoresheet photo (SPEC §2.2.4): the photo is kept temporarily, read and mapped onto the
 * report form; every recognition is logged (usage, cost). Only when the report is saved is the photo
 * attached to the match ({@see attach()}). Nothing of the report is saved here.
 */
final readonly class ScoresheetImport
{
    public function __construct(
        private ScoresheetReader $reader,
        private ScoresheetStorage $storage,
        private CurrentClassification $classifications,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function isAvailable(): bool
    {
        return $this->reader->isAvailable();
    }

    /**
     * @param UploadedFile $file validated image ({@see ScoresheetUploadType})
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players {@see MatchPlayerChoices::forMatch()}
     *
     * @throws ScoresheetUnreadable the photo is discarded, the report must be entered by hand
     */
    public function import(TeamMatch $match, UploadedFile $file, AppUser $user, array $players): ScoresheetPrefillResult
    {
        $image = $file->getContent();
        $photo = $this->storage->storeTemporary($image, $file->guessExtension() ?? 'jpg');
        $recognition = new ScoresheetRecognition($match, $user, $this->clock->now());
        $this->entityManager->persist($recognition);

        try {
            $reading = $this->reader->read($image, (string) $file->getMimeType(), $this->context($match, $players));
        } catch (ScoresheetUnreadable $exception) {
            $this->entityManager->flush();
            $this->storage->deleteTemporary($photo);
            $this->logger->warning('Scoresheet recognition failed: {message}', [
                'message' => $exception->getMessage(),
                'match' => $match->id->toRfc4122(),
            ]);

            throw $exception;
        }

        $recognition->markRecognized($reading->model, $reading->inputTokens, $reading->outputTokens);
        $this->entityManager->flush();

        return ScoresheetPrefill::map($match, $reading, $players)->withPhoto($photo, $user);
    }

    /**
     * The report was saved from this prefill: its photo becomes the match's photo. The caller flushes.
     */
    public function attach(TeamMatch $match, ScoresheetPrefillResult $prefill, ?AppUser $user): void
    {
        if (null === $prefill->photo || !$this->storage->hasTemporary($prefill->photo)) {
            return;
        }

        $this->entityManager->persist(
            new MatchScoresheet($match, $this->storage->promote($prefill->photo), $user, $this->clock->now()),
        );
    }

    /**
     * A prefill that won't be saved (replaced by another upload): its temporary photo is deleted.
     */
    public function discard(ScoresheetPrefillResult $prefill): void
    {
        if (null !== $prefill->photo) {
            $this->storage->deleteTemporary($prefill->photo);
        }
    }

    /**
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players
     */
    private function context(TeamMatch $match, array $players): ScoresheetContext
    {
        $season = $match->competition->season;
        $roster = fn(Side $side): array => array_values(array_map(
            fn(array $entry): RosterPlayer => new RosterPlayer(
                $entry['player']->id->toRfc4122(),
                $entry['player']->person->fullName,
                $entry['player']->licenceNumber,
                $this->classifications->of($entry['player'], $season)?->value,
            ),
            $players[$side->value] ?? [],
        ));

        return new ScoresheetContext(
            $match->competition->format,
            $match->homeTeam->name ?? '',
            $match->awayTeam->name ?? '',
            $match->group?->category->name ?? $match->homeTeam?->category?->name,
            $match->scheduledAt,
            $roster(Side::Home),
            $roster(Side::Away),
        );
    }
}
