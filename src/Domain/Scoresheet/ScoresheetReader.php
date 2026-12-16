<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Reads a photo of a filled-in paper match form (SPEC §2.2.4).
 */
interface ScoresheetReader
{
    /**
     * False when the feature is not configured (no API key): the upload is not offered.
     */
    public function isAvailable(): bool;

    /**
     * @param string $image JPEG, PNG or WebP data
     *
     * @throws ScoresheetUnreadable
     */
    public function read(string $image, string $mediaType, ScoresheetContext $context): ScoresheetReading;

    /**
     * The sheet of a tournament group (SPEC §2.3).
     *
     * @param string $image JPEG, PNG or WebP data
     *
     * @throws ScoresheetUnreadable
     */
    public function readGroup(string $image, string $mediaType, GroupSheetContext $context): GroupSheetReading;
}
