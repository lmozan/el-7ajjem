<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion des clients par l'admin : recherche, fiche avec historique, suppression.
 */
#[Route('/admin/clients')]
#[IsGranted('ROLE_ADMIN')]
final class ClientController extends AbstractController
{
    #[Route('', name: 'admin_client_index', methods: ['GET'])]
    public function index(Request $request, UserRepository $userRepository): Response
    {
        $term = mb_substr($request->query->getString('q'), 0, 100);

        return $this->render('admin/client/index.html.twig', [
            'users' => $userRepository->search($term),
            'q' => $term,
        ]);
    }

    #[Route('/{id}', name: 'admin_client_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(User $user, ReservationRepository $reservationRepository): Response
    {
        return $this->render('admin/client/show.html.twig', [
            'client' => $user,
            'reservations' => $reservationRepository->findForClient($user),
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_client_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, User $user, EntityManagerInterface $entityManager, ImageUploader $avatarUploader): Response
    {
        if (!$this->isCsrfTokenValid('delete-client-'.$user->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, suppression annulée.');

            return $this->redirectToRoute('admin_client_show', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
        }

        // Un administrateur (dont soi-même) ne se supprime pas depuis le site
        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $this->addFlash('danger', 'Impossible de supprimer un compte administrateur depuis le site.');

            return $this->redirectToRoute('admin_client_show', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
        }

        $name = $user->getFullName();
        $avatar = $user->getAvatarFilename();
        // Ses réservations sont supprimées aussi (ON DELETE CASCADE)
        $entityManager->remove($user);
        $entityManager->flush();
        // Puis sa photo de profil sur le disque
        $avatarUploader->remove($avatar);

        $this->addFlash('success', sprintf('Le compte de %s a été supprimé.', $name));

        return $this->redirectToRoute('admin_client_index', [], Response::HTTP_SEE_OTHER);
    }
}
