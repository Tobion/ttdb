<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Side;
use App\Entity\Player;
use App\Entity\TeamMatch;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form data of the match report. Players are referenced by id; "unknown" = "Unbekannter Spieler" (played,
 * but not in the list), "none" = "Nicht angetreten" (nobody played, the team appeared with fewer players).
 */
final class MatchReportData
{
    public const string UNKNOWN_PLAYER = 'unknown';
    public const string NO_PLAYER = 'none';

    /** @var array<string, string|null> position => player id */
    public array $lineup = [];

    /** @var array<string, string|null> home1, home2, away1, away2 => player id (league doubles) */
    public array $doubles = [];

    /** @var array<int, GameInputData> game number => input */
    public array $games = [];

    /** When the match was actually played (prefilled with the scheduled date; not in the future). */
    #[Assert\NotNull(message: 'match.played_at_required')]
    public ?\DateTimeImmutable $playedAt = null;

    public ?\DateTimeImmutable $startedAt = null;

    public ?\DateTimeImmutable $endedAt = null;

    public ?string $remarks = null;

    public static function forMatch(TeamMatch $match): self
    {
        $data = new self();
        $format = $match->competition->format;

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                $data->lineup[$position] = match (true) {
                    $match->games->isEmpty() => null,
                    $match->isPositionEmpty($side, $position) => self::NO_PLAYER,
                    default => self::choice($match->lineupPlayer($side, $position)),
                };
            }
        }

        foreach ($format->games() as $definition) {
            $data->games[$definition->number] = new GameInputData();
        }

        foreach ($match->games as $game) {
            $data->games[$game->number] = GameInputData::fromGame($game);

            if ($game->type->playersPerSide() === 2) {
                foreach ([Side::Home, Side::Away] as $side) {
                    $players = array_map(self::choice(...), $game->playersOf($side));
                    $data->doubles[$side->value . '1'] = $players[0] ?? self::NO_PLAYER;
                    $data->doubles[$side->value . '2'] = $players[1] ?? self::NO_PLAYER;
                }
            }
        }

        $data->playedAt = $match->scheduledAt;
        $data->startedAt = $match->startedAt;
        $data->endedAt = $match->endedAt;
        $data->remarks = $match->remarks;

        return $data;
    }

    /**
     * @return list<string|null> the two doubles choices of a side (league)
     */
    public function doublesPair(Side $side): array
    {
        return [$this->doubles[$side->value . '1'] ?? null, $this->doubles[$side->value . '2'] ?? null];
    }

    private static function choice(?Player $player): string
    {
        return null === $player ? self::UNKNOWN_PLAYER : $player->id->toRfc4122();
    }
}
