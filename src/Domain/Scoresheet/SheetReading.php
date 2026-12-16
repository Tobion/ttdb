<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * What every answer of a {@see ScoresheetReader} tells about its request (usage log).
 */
interface SheetReading
{
    /** Model that answered */
    public string $model { get; }
    public int $inputTokens { get; }
    public int $outputTokens { get; }
}
