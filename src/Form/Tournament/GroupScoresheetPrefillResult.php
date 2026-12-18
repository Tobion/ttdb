<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Scoresheet\PendingScoresheet;
use App\Entity\AppUser;
use App\Form\Match\GameInputData;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The games read from a photo of the group's sheet, with those the user must check. Kept in the session until the
 * results are saved ({@see \App\Domain\Scoresheet\PendingScoresheets}).
 */
final readonly class GroupScoresheetPrefillResult implements PendingScoresheet
{
    /**
     * @param array<int, GameInputData> $games the games found on the photo, by game number
     * @param array<int, non-empty-list<TranslatableMessage>> $doubts why a game must be checked, by game number
     * @param list<TranslatableMessage> $warnings
     */
    public function __construct(
        public array $games,
        public array $doubts,
        public array $warnings,
        public ?string $photo = null,
        public ?string $userId = null,
    ) {}

    public function withPhoto(string $photo, AppUser $user): self
    {
        return new self($this->games, $this->doubts, $this->warnings, $photo, $user->id->toRfc4122());
    }

    /**
     * Puts the games found on the photo into the form data (the user checks them before saving), except those
     * to keep: games already entered stay unless the TK corrects (SPEC §2.3).
     *
     * @param list<int> $keep game numbers
     */
    public function applyTo(GroupResultData $data, array $keep): void
    {
        foreach ($this->games as $number => $input) {
            if (!array_key_exists($number, $data->games) || in_array($number, $keep, strict: true)) {
                continue;
            }

            $data->games[$number] = clone $input;
        }
    }
}
