<?php

declare(strict_types=1);

namespace App\Domain\Cup;

/**
 * The bracket can't be (re)built: published, results entered, or fewer than two teams.
 */
final class CupDrawImpossible extends \RuntimeException {}
