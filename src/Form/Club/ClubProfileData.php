<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Homepage and logo of a club – edited by the club admins (club admin area) and the TK (admin).
 */
final class ClubProfileData
{
    #[Assert\Url(protocols: ['http', 'https'], requireTld: true, message: 'club.homepage_invalid')]
    #[Assert\Length(max: 255)]
    public ?string $homepage = null;

    /**
     * PNG, JPEG, WebP or SVG. An SVG may contain scripts: they never run in an <img>, and the web server
     * sends a sandboxing Content-Security-Policy for uploads (docker/frankenphp/Caddyfile), so they don't
     * run either when the file is opened directly. The pixel limits don't apply to SVG.
     */
    #[Assert\Image(
        maxSize: '1M',
        mimeTypes: ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'],
        maxWidth: 2000,
        maxHeight: 2000,
        mimeTypesMessage: 'club.logo_type',
    )]
    public ?UploadedFile $logo = null;

    public bool $removeLogo = false;

    public static function fromEntity(Club $club): self
    {
        $data = new self();
        $data->homepage = $club->homepage;

        return $data;
    }

    public function applyTo(Club $club, ClubLogoStorage $logos): void
    {
        $club->changeHomepage($this->homepage);

        if (null !== $this->logo) {
            $logos->replace($club, $this->logo);

            return;
        }

        if ($this->removeLogo) {
            $logos->remove($club);
        }
    }
}
