<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Scoresheet\GroupSheetContext;
use App\Domain\Scoresheet\GroupSheetReading;
use App\Domain\Scoresheet\PhotoRecognizer;
use App\Domain\Scoresheet\ScoresheetReader;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use App\Domain\Tournament\GroupGameOrder;
use App\Entity\AppUser;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Upload of a photo of a tournament group's sheet (SPEC §2.3), like {@see \App\Form\Match\ScoresheetImport}:
 * read and mapped onto the result form, nothing is saved here.
 */
final readonly class GroupScoresheetImport
{
    public function __construct(
        private ScoresheetReader $reader,
        private PhotoRecognizer $recognizer,
        private GroupGameOrder $gameOrder,
    ) {}

    /**
     * @param UploadedFile $file validated image ({@see \App\Form\Match\ScoresheetUploadType})
     *
     * @throws ScoresheetUnreadable the photo is discarded, the results must be entered by hand
     */
    public function import(TournamentGroup $group, UploadedFile $file, AppUser $user): GroupScoresheetPrefillResult
    {
        // The same order as on the printed sheet
        $order = $this->gameOrder->of($group);
        $context = self::context($group, $order);
        [$reading, $photo] = $this->recognizer->recognize($file, $group, $user, fn(
            string $image,
            string $mediaType,
        ): GroupSheetReading => $this->reader->readGroup($image, $mediaType, $context));

        return GroupScoresheetPrefill::map($group, $reading, $order)->withPhoto($photo, $user);
    }

    /**
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order
     */
    private static function context(TournamentGroup $group, array $order): GroupSheetContext
    {
        $players = [];
        $positions = [];

        foreach ($group->byPosition() as $membership) {
            $players[$membership->position] = $membership->entry->player->person->fullName;
            $positions[$membership->entry->id->toRfc4122()] = $membership->position;
        }

        return new GroupSheetContext(
            $group->category->name,
            $group->round->name,
            $group->name,
            $group->scheduledAt,
            $players,
            array_map(static fn(array $game): array => [
                $positions[$game[1]->id->toRfc4122()],
                $positions[$game[2]->id->toRfc4122()],
            ], $order),
        );
    }
}
