<?php

declare(strict_types=1);

namespace App\Controller\Security;

use App\Domain\Authentication\LoginLinkSender;
use App\Form\LoginLinkRequestType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Passwordless login: the user enters their email address and receives a login link (magic link).
 */
final class LoginController extends AbstractController
{
    public function __construct(
        private readonly LoginLinkSender $loginLinkSender,
        #[Autowire(service: 'limiter.login_link_per_email')]
        private readonly RateLimiterFactoryInterface $perEmailLimiter,
        #[Autowire(service: 'limiter.login_link_per_ip')]
        private readonly RateLimiterFactoryInterface $perIpLimiter,
    ) {}

    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $authentication): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $form = $this->createForm(LoginLinkRequestType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('security/login.html.twig', [
                'form' => $form,
                // A login link that failed (expired, already used, incomplete) leads here: say so, once.
                'link_failed' => !$form->isSubmitted() && null !== $authentication->getLastAuthenticationError(),
            ]);
        }

        /** @var array{email: string} $data */
        $data = $form->getData();
        $email = mb_strtolower(trim($data['email']));

        $limits = [
            $this->perEmailLimiter->create($email)->consume(),
            $this->perIpLimiter->create($request->getClientIp())->consume(),
        ];

        foreach ($limits as $limit) {
            if (!$limit->isAccepted()) {
                return $this->render(
                    'security/login.html.twig',
                    ['form' => $form, 'rate_limited' => true],
                    new Response(status: Response::HTTP_TOO_MANY_REQUESTS),
                );
            }
        }

        $this->loginLinkSender->send($email, $request);

        return $this->redirectToRoute('app_login_sent');
    }

    #[Route('/login/sent', name: 'app_login_sent', methods: ['GET'])]
    public function sent(): Response
    {
        return $this->render('security/login_sent.html.twig');
    }

    /**
     * Target of the login link; handled by the login_link authenticator of the firewall.
     */
    #[Route('/login/check', name: 'app_login_check', methods: ['GET'])]
    public function check(): never
    {
        throw new \LogicException('This code is never reached: the firewall handles the login link.');
    }

    /**
     * Handled by the firewall's logout listener (with session CSRF token: POST from the site's logout
     * button, GET from EasyAdmin's logout link).
     */
    #[Route('/logout', name: 'app_logout', methods: ['GET', 'POST'])]
    public function logout(): never
    {
        throw new \LogicException('This code is never reached: the firewall handles the logout.');
    }
}
