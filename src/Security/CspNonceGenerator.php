<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Génère un "nonce" CSP aléatoire, unique pour chaque requête.
 *
 * Seuls les <script> qui portent ce nonce sont autorisés par la
 * Content-Security-Policy : un script injecté par un attaquant (XSS)
 * ne le connaît pas et sera donc bloqué par le navigateur.
 */
final class CspNonceGenerator
{
    private const ATTRIBUTE = '_csp_nonce';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function getNonce(): string
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request) {
            return base64_encode(random_bytes(16));
        }

        if (!$request->attributes->has(self::ATTRIBUTE)) {
            $request->attributes->set(self::ATTRIBUTE, base64_encode(random_bytes(16)));
        }

        return $request->attributes->get(self::ATTRIBUTE);
    }
}
