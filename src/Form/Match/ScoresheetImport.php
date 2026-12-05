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
use App\Entity\TeamMatch;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Upload of a scoresheet photo (SPEC §2.2.4): the photo is always kept with the match, then read and
 * mapped onto the report form. Nothing of the report is saved here.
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
     * @param array<string, array<string, array{player: Player, label: string}>> $players {@see MatchPlayerChoices::forMatch()}
     *
     * @throws ScoresheetUnreadable the photo is stored, the report must be entered by hand
     */
    public function import(
        TeamMatch $match,
        UploadedFile $file,
        ?AppUser $user,
        array $players,
    ): ScoresheetPrefillResult {
        $image = $file->getContent();
        $mediaType = (string) $file->getMimeType();
        $scoresheet = new MatchScoresheet(
            $match,
            $this->storage->store($image, $file->guessExtension() ?? 'jpg'),
            $user,
            $this->clock->now(),
        );
        $this->entityManager->persist($scoresheet);

        try {
            $reading = $this->reader->read($image, $mediaType, $this->context($match, $players));
        } catch (ScoresheetUnreadable $exception) {
            $this->entityManager->flush();
            $this->logger->warning('Scoresheet recognition failed: {message}', [
                'message' => $exception->getMessage(),
                'match' => $match->id->toRfc4122(),
            ]);

            throw $exception;
        }

        $scoresheet->markRecognized($reading->model, $reading->inputTokens, $reading->outputTokens);
        $this->entityManager->flush();

        return ScoresheetPrefill::map($match, $reading, $players);
    }

    /**
     * @param array<string, array<string, array{player: Player, label: string}>> $players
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
