<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Websites and generated logos for some clubs of the development data ({@see AppStory}): clubs 1–3
 * have both, club 4 only a website, club 5 only a logo, the others nothing.
 */
final readonly class ClubProfileFixture
{
    private const array WITH_HOMEPAGE = [1, 2, 3, 4];
    private const array WITH_LOGO = [1, 2, 3, 5];

    public function __construct(
        private ClubLogoStorage $logos,
        #[Autowire(param: 'app.club_logo_dir')]
        private string $logoDirectory,
    ) {}

    /**
     * @param array<int, Club> $clubs by number
     */
    public function apply(array $clubs): void
    {
        // Logos of earlier fixture runs (the database was reset, the files were not).
        new Filesystem()->remove($this->logoDirectory);

        foreach ($clubs as $number => $club) {
            if (in_array($number, self::WITH_HOMEPAGE, strict: true)) {
                // ".example" is reserved: no real club's website is linked.
                $club->changeHomepage(sprintf('https://www.%s.example', $club->slug));
            }

            if (in_array($number, self::WITH_LOGO, strict: true)) {
                $this->logos->replace($club, self::upload($club, $number));
            }
        }
    }

    private static function upload(Club $club, int $number): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), prefix: 'club-logo');
        file_put_contents($path, FakeClubLogo::png($club->shortName, ($number * 67) % 360));

        return new UploadedFile($path, 'logo.png', 'image/png', test: true);
    }
}
