<?php

declare(strict_types=1);

namespace App\Controller\Public;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * A scoresheet photo from the private storage, shown in the browser and not cached by proxies.
 */
final class ScoresheetPhotoResponse extends BinaryFileResponse
{
    public function __construct(string $path)
    {
        parent::__construct($path, public: false);
        $this->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            'spielbericht.' . pathinfo($path, PATHINFO_EXTENSION),
        );
        $this->headers->set('X-Content-Type-Options', 'nosniff');
    }
}
