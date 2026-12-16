<?php

declare(strict_types=1);

namespace App\Form\Match;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The uploaded file is not a usable photo, or the user uploaded too many ({@see ScoresheetUploadForm::receive()}).
 */
final class UploadRejected extends \RuntimeException
{
    /**
     * @param list<string|TranslatableInterface> $messages to show to the user
     */
    public function __construct(
        public readonly array $messages,
    ) {
        parent::__construct('The scoresheet photo was rejected.');
    }
}
