<?php

declare(strict_types=1);

namespace App\Client;

use App\Liaison\Portail;
use App\Liaison\Refus;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Le retour d'axishumain.fr, où le client vient de se connecter.
 *
 * Il revient avec un code à usage unique et « l'état » que nous avions tiré au
 * sort au départ. Sans cet état dans sa session, il n'est pas parti d'ici : on
 * refuse, sinon quelqu'un pourrait lui faire ouvrir le compte d'un autre.
 */
final class Entree extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const DEPARTS = 'client_departs';

    public function __construct(private readonly Portail $portail, private readonly UrlGeneratorInterface $liens)
    {
    }

    /** Note où le client voulait aller et rend l'état à présenter au retour. */
    public static function partir(SessionInterface $s, string $vers): string
    {
        $etat = bin2hex(random_bytes(16));
        // Plusieurs onglets peuvent partir en même temps ; on garde les cinq derniers.
        $s->set(self::DEPARTS, \array_slice([...(array) $s->get(self::DEPARTS, []), $etat => self::chemin($vers)], -5, null, true));

        return $etat;
    }

    /** Seulement une page de l'espace client : jamais une adresse extérieure. */
    public static function chemin(string $vers): string
    {
        return preg_match('~^/mes-demandes(/(nouvelle|(aide|ticket)/[0-9a-f-]{36}))?$~D', $vers) ? $vers : '/mes-demandes';
    }

    public function supports(Request $request): ?bool
    {
        return 'client_entree' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        $etat = $request->query->getString('etat');
        $departs = (array) $request->getSession()->get(self::DEPARTS, []);
        if ('' === $etat || !isset($departs[$etat])) {
            throw new CustomUserMessageAuthenticationException('Cette connexion a expiré. Recommencez, cela prend une seconde.');
        }
        $request->attributes->set('_vers', $departs[$etat]);
        unset($departs[$etat]);
        $request->getSession()->set(self::DEPARTS, $departs);
        try {
            $c = $this->portail->entree($request->query->getString('code'));
        } catch (Refus $r) {
            throw new CustomUserMessageAuthenticationException(404 === $r->statut ? 'Cette connexion a expiré. Recommencez, cela prend une seconde.' : 'axishumain.fr ne répond pas pour le moment. Réessayez dans quelques minutes.', [], 0, $r);
        }

        return new SelfValidatingPassport(new UserBadge($c->ref, static fn () => $c));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new RedirectResponse(self::chemin((string) $request->attributes->get('_vers')));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $request->getSession()->getFlashBag()->add('entree', $exception->getMessageKey());

        return new RedirectResponse($this->liens->generate('client_porte'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->liens->generate('client_entrer', ['vers' => self::chemin($request->getPathInfo())]));
    }
}
