<?php

declare(strict_types=1);

namespace App\Domain\Print;

use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Turns an HTML document into an A4 PDF (Dompdf: CSS 2.1, so tables instead of flex or grid). Images are files
 * of the public directory (relative path) or data URIs: nothing is loaded from the network.
 */
final readonly class PdfRenderer
{
    public function __construct(
        #[Autowire('%kernel.cache_dir%/dompdf')]
        private string $cacheDir,
        #[Autowire('%kernel.project_dir%/public')]
        private string $publicDir,
        private Filesystem $filesystem,
    ) {}

    public function render(string $html): string
    {
        $this->filesystem->mkdir($this->cacheDir);

        $options = new Options();
        $options->setFontCache($this->cacheDir);
        $options->setTempDir($this->cacheDir);
        $options->setChroot($this->publicDir);
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsFontSubsettingEnabled(true);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->setBasePath($this->publicDir);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }
}
