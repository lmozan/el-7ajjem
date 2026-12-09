<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class AccountController extends AbstractController
{
    #[Route('/compte', name: 'app_account', methods: ['GET'])]
    public function index(): Response
    {
        // Le client ne voit que SON compte : on prend l'utilisateur connecté,
        // jamais un id passé dans l'URL.
        return $this->render('account/index.html.twig', [
            'user' => $this->getUser(),
        ]);
    }
}
