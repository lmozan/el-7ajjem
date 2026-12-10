<?php

namespace App\EventSubscriber;

use App\Security\CspNonceGenerator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Ajoute des en-têtes HTTP de sécurité à chaque réponse.
 *
 * - Content-Security-Policy : n'autorise que les ressources de notre propre site
 *   et les scripts portant le nonce de la requête (protection XSS en profondeur).
 * - X-Frame-Options / frame-ancestors : interdit d'afficher le site dans une iframe (clickjacking).
 * - X-Content-Type-Options : empêche le navigateur de "deviner" le type d'un fichier.
 * - Referrer-Policy : ne transmet pas l'URL complète aux sites externes.
 * - Permissions-Policy : coupe l'accès caméra / micro / géolocalisation.
 * - Strict-Transport-Security : force le HTTPS (uniquement si la requête est déjà en HTTPS).
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly CspNonceGenerator $nonceGenerator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Priorité positive : nos en-têtes existent avant que la barre de debug (dev) ne les complète.
        return [KernelEvents::RESPONSE => ['onKernelResponse', 10]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        $headers = $response->headers;
        $nonce = $this->nonceGenerator->getNonce();

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);

        if (!$headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $csp);
        }
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Ne pas révéler la version de PHP (en-tête ajouté par PHP lui-même)
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }

        if ($event->getRequest()->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }
}
