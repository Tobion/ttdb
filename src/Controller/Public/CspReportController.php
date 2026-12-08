<?php

declare(strict_types=1);

namespace App\Controller\Public;

use Nelmio\SecurityBundle\Controller\ContentSecurityPolicyController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives the browsers' Content Security Policy violation reports; NelmioSecurityBundle filters them
 * (browser extensions, known browser bugs) and logs them in the "csp" channel.
 */
final readonly class CspReportController
{
    public function __construct(
        #[Autowire(service: 'nelmio_security.csp_reporter_controller')]
        private ContentSecurityPolicyController $reporter,
    ) {}

    #[Route('/csp-report', name: 'app_csp_report', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        return $this->reporter->indexAction($request);
    }
}
