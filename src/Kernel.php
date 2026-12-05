<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * All dates are local Swiss times. Set here instead of in php.ini so it holds wherever the app runs
     * (Docker, CI, hosting); forms and {@see Doctrine\LocalDateTimeTzImmutableType} rely on it.
     */
    public const string TIMEZONE = 'Europe/Zurich';

    #[\Override]
    public function boot(): void
    {
        date_default_timezone_set(self::TIMEZONE);

        parent::boot();
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
