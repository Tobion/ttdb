<?php

declare(strict_types=1);

use App\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return (
    /**
     * @param array{APP_ENV: string, APP_DEBUG: bool|string} $context
     */
    static fn(array $context): Kernel => new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG'])
);
