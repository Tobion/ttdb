<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__) . '/.env');

// Also for test code that runs before a kernel is booted (e.g. mockTime() in setUp()).
date_default_timezone_set(App\Kernel::TIMEZONE);

if ((bool) ($_SERVER['APP_DEBUG'] ?? false)) {
    umask(0o000);
}
