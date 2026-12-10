<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route(path: '/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        // Déjà connecté : inutile d'afficher le formulaire
        if ($this->getUser()) {
            return $this->redirectToRoute('app_after_login');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    /**
     * Page d'arrivée après connexion (default_target_path) : l'admin va sur son
     * tableau de bord, le client sur son compte. Si l'utilisateur voulait une page
     * protégée avant de se connecter, le firewall l'y renvoie directement.
     */
    #[Route(path: '/apres-connexion', name: 'app_after_login', methods: ['GET'])]
    public function afterLogin(): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('admin_dashboard');
        }
        if ($this->isGranted('ROLE_USER')) {
            return $this->redirectToRoute('app_account');
        }

        return $this->redirectToRoute('app_login');
    }

    /**
     * Cette méthode n'est jamais exécutée : le firewall intercepte la requête.
     * La déconnexion se fait en POST avec un jeton CSRF (voir security.yaml).
     */
    #[Route(path: '/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par la clé "logout" du firewall.');
    }
}
