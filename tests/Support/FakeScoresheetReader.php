<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Scoresheet\GroupSheetContext;
use App\Domain\Scoresheet\GroupSheetReading;
use App\Domain\Scoresheet\ScoresheetContext;
use App\Domain\Scoresheet\ScoresheetReader;
use App\Domain\Scoresheet\ScoresheetReading;
use App\Domain\Scoresheet\ScoresheetUnreadable;

/**
 * Replaces the Claude reader in tests (config/services_test.yaml): returns a prepared reading and
 * remembers what it was asked. State is static because the test client reboots the kernel per request.
 */
final class FakeScoresheetReader implements ScoresheetReader
{
    public static bool $available = true;
    public static ?ScoresheetReading $reading = null;
    public static ?ScoresheetContext $lastContext = null;
    public static ?string $lastMediaType = null;
    public static ?GroupSheetReading $groupReading = null;
    public static ?GroupSheetContext $lastGroupContext = null;

    public static function reset(): void
    {
        self::$available = true;
        self::$reading = null;
        self::$lastContext = null;
        self::$lastMediaType = null;
        self::$groupReading = null;
        self::$lastGroupContext = null;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return self::$available;
    }

    #[\Override]
    public function read(string $image, string $mediaType, ScoresheetContext $context): ScoresheetReading
    {
        self::$lastContext = $context;
        self::$lastMediaType = $mediaType;

        return self::$reading ?? throw new ScoresheetUnreadable('No reading prepared.');
    }

    #[\Override]
    public function readGroup(string $image, string $mediaType, GroupSheetContext $context): GroupSheetReading
    {
        self::$lastGroupContext = $context;

        return self::$groupReading ?? throw new ScoresheetUnreadable('No reading prepared.');
    }
}
