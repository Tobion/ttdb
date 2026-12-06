<?php

declare(strict_types=1);

namespace App\Domain\Club;

use App\Entity\Club;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Club logos as files in a public directory (served by the web server under {@see PUBLIC_PATH}). Every
 * upload gets a new file name, so browsers never show a cached old logo; the old file is deleted.
 * The caller flushes.
 */
final readonly class ClubLogoStorage
{
    public const string PUBLIC_PATH = '/uploads/club-logos/';

    private Filesystem $filesystem;

    public function __construct(
        #[Autowire(param: 'app.club_logo_dir')]
        private string $directory,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @param UploadedFile $file validated image (see {@see \App\Form\Club\ClubProfileData})
     */
    public function replace(Club $club, UploadedFile $file): void
    {
        $name = sprintf('%s-%s.%s', $club->slug, bin2hex(random_bytes(4)), $file->guessExtension() ?? 'png');
        $file->move($this->directory, $name);
        $this->deleteFile($club->logo);
        $club->changeLogo($name);
    }

    public function remove(Club $club): void
    {
        $this->deleteFile($club->logo);
        $club->changeLogo(null);
    }

    public function url(Club $club): ?string
    {
        return null === $club->logo ? null : self::publicUrl($club->logo);
    }

    /**
     * URL of a stored logo by its file name (for read models without the entity).
     */
    public static function publicUrl(string $fileName): string
    {
        return self::PUBLIC_PATH . rawurlencode($fileName);
    }

    public function path(Club $club): ?string
    {
        return null === $club->logo ? null : $this->directory . '/' . $club->logo;
    }

    private function deleteFile(?string $name): void
    {
        if (null !== $name && '' !== basename($name)) {
            $this->filesystem->remove($this->directory . '/' . basename($name));
        }
    }
}
