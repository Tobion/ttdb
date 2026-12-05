<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Scoresheet\ClaudeScoresheetReader;
use App\Domain\Scoresheet\ScoresheetEvaluation;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Measures the scoresheet recognition against the evaluation set (PLAN M13). Calls the real Claude API –
 * costs money, run manually, never in CI.
 */
#[AsCommand(
    name: 'app:scoresheet:evaluate',
    description: 'Measure the scoresheet photo recognition against an evaluation set (calls the Claude API)',
)]
final readonly class EvaluateScoresheetsCommand
{
    public function __construct(
        private ClaudeScoresheetReader $reader,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Directory with case files (*.json, see ScoresheetEvaluation)')]
        string $directory,
    ): int {
        if (!$this->reader->isAvailable()) {
            $io->error('ANTHROPIC_API_KEY is not set (e.g. in .env.local).');

            return Command::FAILURE;
        }

        $files = glob(rtrim($directory, characters: '/') . '/*.json');
        $files = false === $files ? [] : $files;

        if ([] === $files) {
            $io->error(sprintf('No case files (*.json) in %s.', $directory));

            return Command::FAILURE;
        }

        // Always asked (--no-interaction answers "no"): every run costs money.
        if (!$io->confirm(
            sprintf('Run %d recognition(s) with %s? This costs money.', count($files), ClaudeScoresheetReader::MODEL),
            default: false,
        )) {
            return Command::SUCCESS;
        }

        $byType = [];
        $tokens = [0, 0];

        foreach ($files as $file) {
            $run = $this->evaluate($io, ScoresheetEvaluation::fromFile($file));

            if (null === $run) {
                continue;
            }

            foreach ($run['results'] as $result) {
                $byType[$result['type']][] = $result['expected'] === $result['actual'];
            }

            $tokens[0] += $run['inputTokens'];
            $tokens[1] += $run['outputTokens'];
        }

        self::summary($io, $byType, $tokens);

        return Command::SUCCESS;
    }

    /**
     * @return array{results: list<array{type: string, field: string, expected: string, actual: string}>, inputTokens: int, outputTokens: int}|null
     */
    private function evaluate(SymfonyStyle $io, ScoresheetEvaluation $case): ?array
    {
        $start = microtime(true);

        try {
            $reading = $this->reader->read($case->image, $case->mediaType, $case->context);
        } catch (ScoresheetUnreadable $exception) {
            $io->error(sprintf('%s: %s', $case->name, $exception->getMessage()));

            return null;
        }

        $results = $case->compare($reading);
        $wrong = array_filter($results, static fn(array $result): bool => $result['expected'] !== $result['actual']);
        $io->section(sprintf(
            '%s – %d/%d correct, %.1f s, %s',
            $case->name,
            count($results) - count($wrong),
            count($results),
            microtime(true) - $start,
            $reading->model,
        ));

        if ([] !== $wrong) {
            $io->table(['Type', 'Field', 'Expected', 'Read'], array_map(array_values(...), $wrong));
        }

        return [
            'results' => $results,
            'inputTokens' => $reading->inputTokens,
            'outputTokens' => $reading->outputTokens,
        ];
    }

    /**
     * @param array<string, list<bool>> $byType
     * @param array{int, int} $tokens
     */
    private static function summary(SymfonyStyle $io, array $byType, array $tokens): void
    {
        $io->section('Summary');
        $io->table(
            ['Type', 'Correct', 'Accuracy'],
            array_map(
                static fn(string $type, array $ok): array => [
                    $type,
                    sprintf('%d/%d', count(array_filter($ok)), count($ok)),
                    sprintf('%.0f %%', (100 * count(array_filter($ok))) / max(1, count($ok))),
                ],
                array_keys($byType),
                $byType,
            ),
        );
        $io->text(sprintf(
            'Tokens: %d input, %d output – about USD %.3f',
            $tokens[0],
            $tokens[1],
            ClaudeScoresheetReader::estimatedCost($tokens[0], $tokens[1]),
        ));
    }
}
