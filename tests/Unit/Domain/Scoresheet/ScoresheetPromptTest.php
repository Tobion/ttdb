<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Scoresheet;

use App\Domain\Match\MatchFormat;
use App\Domain\Scoresheet\GroupSheetPrompt;
use App\Domain\Scoresheet\RosterPlayer;
use App\Domain\Scoresheet\ScoresheetContext;
use App\Domain\Scoresheet\ScoresheetPrompt;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScoresheetPromptTest extends TestCase
{
    #[Test]
    public function contextListsTheGameOrderAndTheRegisteredPlayers(): void
    {
        $text = ScoresheetPrompt::context(
            new ScoresheetContext(
                MatchFormat::League3v3,
                'Swiss Life 2',
                'ZKB 2',
                'Kategorie B',
                new \DateTimeImmutable('2026-12-03 19:30'),
                [new RosterPlayer('p1', 'Torsten Steiger', 4145, 6)],
                [],
            ),
        );

        self::assertStringContainsString('Home team (Platzclub): Swiss Life 2', $text);
        self::assertStringContainsString('Scheduled date: 03.12.2026', $text);
        self::assertStringContainsString(
            '1. A-X, 2. B-Y, 3. C-Z, 4. B-X, 5. A-Z, 6. C-Y, 7. Doppel, 8. B-Z, 9. C-X, 10. A-Y',
            $text,
        );
        self::assertStringContainsString('- p1 | Torsten Steiger | 4145 | 6', $text);
        self::assertStringContainsString('(none)', $text, 'An empty roster is stated, not omitted');
    }

    #[Test]
    public function schemaIsStrict(): void
    {
        self::assertStrict(ScoresheetPrompt::schema(), 'root');
        self::assertStrict(GroupSheetPrompt::schema(), 'group');
    }

    /**
     * Structured outputs need every object to list all properties as required and forbid others.
     *
     * @param array<array-key, mixed> $schema
     */
    private static function assertStrict(array $schema, string $path): void
    {
        if ('object' === ($schema['type'] ?? null)) {
            self::assertFalse($schema['additionalProperties'] ?? true, $path);
            self::assertIsArray($schema['properties'] ?? null, $path);
            self::assertSame(array_keys($schema['properties']), $schema['required'] ?? null, $path);

            foreach (array_keys($schema['properties']) as $name) {
                self::assertIsArray($schema['properties'][$name]);
                self::assertStrict($schema['properties'][$name], $path . '.' . $name);
            }
        }

        if (is_array($schema['items'] ?? null)) {
            self::assertStrict($schema['items'], $path . '[]');
        }
    }
}
