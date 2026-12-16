<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Side;
use App\Domain\Player\CurrentClassification;
use App\Domain\Scoresheet\PhotoRecognizer;
use App\Domain\Scoresheet\RosterPlayer;
use App\Domain\Scoresheet\ScoresheetContext;
use App\Domain\Scoresheet\ScoresheetReader;
use App\Domain\Scoresheet\ScoresheetReading;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use App\Entity\AppUser;
use App\Entity\Player;
use App\Entity\TeamMatch;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Upload of a match's scoresheet photo (SPEC §2.2.4): the photo is kept temporarily, read and mapped onto
 * the report form. Nothing of the report is saved here.
 */
final readonly class ScoresheetImport
{
    public function __construct(
        private ScoresheetReader $reader,
        private PhotoRecognizer $recognizer,
        private CurrentClassification $classifications,
    ) {}

    /**
     * @param UploadedFile $file validated image ({@see ScoresheetUploadType})
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players {@see MatchPlayerChoices::forMatch()}
     *
     * @throws ScoresheetUnreadable the photo is discarded, the report must be entered by hand
     */
    public function import(TeamMatch $match, UploadedFile $file, AppUser $user, array $players): ScoresheetPrefillResult
    {
        $context = $this->context($match, $players);
        [$reading, $photo] = $this->recognizer->recognize($file, $match, $user, fn(
            string $image,
            string $mediaType,
        ): ScoresheetReading => $this->reader->read($image, $mediaType, $context));

        return ScoresheetPrefill::map($match, $reading, $players)->withPhoto($photo, $user);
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
