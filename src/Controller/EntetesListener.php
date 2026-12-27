<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Le navigateur n'exécute et n'affiche que ce qui vient d'ici. */
#[AsEventListener]
final class EntetesListener
{
    public function __invoke(ResponseEvent $e): void
    {
        if (!$e->isMainRequest()) {
            return;
        }
        $h = $e->getResponse()->headers;
        $h->set('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($e->getRequest()->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if (preg_match('~^/(console|mes-demandes|entrer|entree|connexion)(/|$)~', $e->getRequest()->getPathInfo())) {
            $h->set('X-Robots-Tag', 'noindex, nofollow');
            $h->set('Cache-Control', 'no-store, private');
        }
    }
}
