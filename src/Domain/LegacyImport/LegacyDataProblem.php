<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * Legacy data that can't be imported as is (inconsistent or incomplete); the import reports and skips it.
 */
final class LegacyDataProblem extends \RuntimeException {}
