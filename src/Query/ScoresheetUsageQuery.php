<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Scoresheet\ClaudeScoresheetReader;
use App\Domain\Scoresheet\ScoresheetStatus;
use Doctrine\DBAL\Connection;

/**
 * Usage of the scoresheet photo recognition from the recognition log – every Claude request, also for
 * photos that were never saved (cost overview on the admin dashboard).
 */
final readonly class ScoresheetUsageQuery
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return array{photos: int, recognized: int, inputTokens: int, outputTokens: int, cost: float}
     */
    public function since(?\DateTimeImmutable $from): array
    {
        $row = $this->connection->fetchAssociative('SELECT COUNT(*) AS photos, COUNT(*) FILTER (WHERE status = :recognized) AS recognized,'
        . ' COALESCE(SUM(input_tokens), 0) AS input_tokens, COALESCE(SUM(output_tokens), 0) AS output_tokens'
        . ' FROM scoresheet_recognition WHERE recognized_at >= :from', [
            'recognized' => ScoresheetStatus::Recognized->value,
            'from' => ($from ?? new \DateTimeImmutable('@0'))->format('Y-m-d H:i:sP'),
        ]);
        $row = false === $row ? [] : $row;
        $input = (int) ($row['input_tokens'] ?? 0);
        $output = (int) ($row['output_tokens'] ?? 0);

        return [
            'photos' => (int) ($row['photos'] ?? 0),
            'recognized' => (int) ($row['recognized'] ?? 0),
            'inputTokens' => $input,
            'outputTokens' => $output,
            'cost' => ClaudeScoresheetReader::estimatedCost($input, $output),
        ];
    }
}
