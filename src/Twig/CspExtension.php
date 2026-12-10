<?php

namespace App\Twig;

use App\Security\CspNonceGenerator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fonction Twig csp_nonce() : donne le nonce de la requête courante
 * pour l'ajouter aux balises <script> autorisées.
 */
final class CspExtension extends AbstractExtension
{
    public function __construct(private readonly CspNonceGenerator $nonceGenerator)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('csp_nonce', $this->nonceGenerator->getNonce(...)),
        ];
    }
}
