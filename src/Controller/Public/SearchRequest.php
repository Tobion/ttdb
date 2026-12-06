<?php

declare(strict_types=1);

namespace App\Controller\Public;

/**
 * Query string of the search (`?q=…`).
 */
final readonly class SearchRequest
{
    public function __construct(
        public string $q = '',
    ) {}
}
