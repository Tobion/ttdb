<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Entity\MatchScoresheet;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Scoresheet photos in a private directory (not served by the web server: they show names and
 * handwriting and are only for logged-in users). An upload is first kept temporarily; only when the
 * report is saved does it become the match's photo ({@see promote()}). Temporary photos older than a
 * day are deleted. Must persist across deployments and be in the backups.
 */
final readonly class ScoresheetStorage
{
    private const string TEMPORARY = 'tmp';
    private const int TEMPORARY_LIFETIME = 86_400;
    private const string NAME_PATTERN = '/^[0-9a-f]{32}\.(jpg|jpeg|png|webp)$/';

    private Filesystem $filesystem;

    public function __construct(
        #[Autowire(param: 'app.scoresheet_dir')]
        private string $directory,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @return string the file name of the temporary photo
     */
    public function storeTemporary(string $image, string $extension): string
    {
        $this->purgeTemporary();
        $name = sprintf('%s.%s', bin2hex(random_bytes(16)), $extension);
        $this->filesystem->dumpFile($this->temporaryPath($name), $image);

        return $name;
    }

    public function temporaryPath(string $name): string
    {
        return sprintf('%s/%s/%s', $this->directory, self::TEMPORARY, self::validName($name));
    }

    public function hasTemporary(string $name): bool
    {
        return 1 === preg_match(self::NAME_PATTERN, $name) && is_file($this->temporaryPath($name));
    }

    public function deleteTemporary(string $name): void
    {
        if (1 === preg_match(self::NAME_PATTERN, $name)) {
            $this->filesystem->remove($this->temporaryPath($name));
        }
    }

    /**
     * Moves a temporary photo to the permanent photos (the report was saved with it).
     *
     * @return string the file name of the permanent photo
     */
    public function promote(string $name): string
    {
        $this->filesystem->rename($this->temporaryPath($name), $this->directory . '/' . self::validName($name));

        return $name;
    }

    public function path(MatchScoresheet $scoresheet): string
    {
        return $this->directory . '/' . basename($scoresheet->fileName);
    }

    public function delete(MatchScoresheet $scoresheet): void
    {
        $this->filesystem->remove($this->path($scoresheet));
    }

    private function purgeTemporary(): void
    {
        $limit = time() - self::TEMPORARY_LIFETIME;

        $files = glob(sprintf('%s/%s/*', $this->directory, self::TEMPORARY));

        foreach (false === $files ? [] : $files as $file) {
            if ((int) filemtime($file) >= $limit) {
                continue;
            }

            $this->filesystem->remove($file);
        }
    }

    /**
     * File names come from the session: never let them leave the directory.
     */
    private static function validName(string $name): string
    {
        return 1 === preg_match(self::NAME_PATTERN, $name)
            ? $name
            : throw new \InvalidArgumentException('Invalid scoresheet file name.');
    }
}
