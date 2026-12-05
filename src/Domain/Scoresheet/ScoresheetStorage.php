<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Entity\MatchScoresheet;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Scoresheet photos in a private directory (not served by the web server: they show names and
 * handwriting and are only for logged-in users, see the match controller). Must persist across
 * deployments and be in the backups.
 */
final readonly class ScoresheetStorage
{
    private Filesystem $filesystem;

    public function __construct(
        #[Autowire(param: 'app.scoresheet_dir')]
        private string $directory,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @return string the new file name
     */
    public function store(string $image, string $extension): string
    {
        $name = sprintf('%s.%s', bin2hex(random_bytes(16)), $extension);
        $this->filesystem->dumpFile($this->directory . '/' . $name, $image);

        return $name;
    }

    public function path(MatchScoresheet $scoresheet): string
    {
        return $this->directory . '/' . basename($scoresheet->fileName);
    }
}
