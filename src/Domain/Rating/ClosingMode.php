<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * What closing a season's Elo ratings does besides marking it closed (SPEC §2.5, §2.9).
 */
enum ClosingMode
{
    /** Classify the next season and freeze the ratings up to the season's end (the normal case). */
    case ClassifyAndFreeze;

    /** Only classify (e.g. the ratings are already frozen beyond the season's end by another region). */
    case ClassifyOnly;

    /** Only freeze (e.g. the legacy seasons after warming up the ratings). */
    case FreezeOnly;

    /** Neither: only mark the season closed (nothing to classify or to freeze any more). */
    case MarkOnly;

    public function classifies(): bool
    {
        return self::ClassifyAndFreeze === $this || self::ClassifyOnly === $this;
    }

    public function freezes(): bool
    {
        return self::ClassifyAndFreeze === $this || self::FreezeOnly === $this;
    }
}
