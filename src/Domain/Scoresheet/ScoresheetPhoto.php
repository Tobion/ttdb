<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * A saved photo of a paper form; its file lives in {@see ScoresheetStorage}.
 */
interface ScoresheetPhoto
{
    public string $fileName { get; }
}
