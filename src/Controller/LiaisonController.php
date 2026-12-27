<?php

declare(strict_types=1);

namespace App\Controller;

use App\Liaison\Signature;
use App\Liaison\Synchro;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Attribute\Route;

/**
 * axishumain.fr passe la tête : « il y a du nouveau ».
 *
 * Il ne dit pas quoi. Le support répond tout de suite, puis va lire lui-même :
 * le site principal n'attend jamais le support.
 */
#[AsController]
final class LiaisonController
{
    public function __construct(private readonly Signature $signature, private readonly Synchro $synchro)
    {
    }

    #[Route('/liaison/signe', name: 'liaison_signe', methods: ['POST'], stateless: true)]
    public function signe(Request $r): Response
    {
        if (!$this->signature->valide($r)) {
            return new Response('', $this->signature->active() ? 401 : 404);
        }
        $r->attributes->set('_a_relever', true);

        return new Response('', 202, ['Cache-Control' => 'no-store']);
    }

    #[AsEventListener(KernelEvents::TERMINATE)]
    public function apres(TerminateEvent $e): void
    {
        if ($e->getRequest()->attributes->get('_a_relever')) {
            $this->synchro->relever();
        }
    }
}
