<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * The photo could not be read (API error, refusal, unusable answer); the user enters the report by hand.
 */
final class ScoresheetUnreadable extends \RuntimeException {}
