<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ProfileType;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class AccountController extends AbstractController
{
    public function __construct(
        private readonly ImageUploader $avatarUploader,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/compte', name: 'app_account', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        // Le client ne modifie que SON compte : on prend l'utilisateur connecté,
        // jamais un id passé dans l'URL.
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(ProfileType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $avatarFile */
            $avatarFile = $form->get('avatarFile')->getData();
            if ($avatarFile) {
                $oldFilename = $user->getAvatarFilename();
                $user->setAvatarFilename($this->avatarUploader->upload($avatarFile));
                $this->avatarUploader->remove($oldFilename);
            }
            $this->entityManager->flush();

            $this->addFlash('success', 'Votre profil a été mis à jour.');

            return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
        }

        if ($form->isSubmitted()) {
            // Formulaire invalide : on recharge l'utilisateur pour ne pas garder
            // en mémoire (et en session) des valeurs refusées.
            $this->entityManager->refresh($user);
        }

        return $this->render('account/index.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    #[Route('/compte/photo/supprimer', name: 'app_account_avatar_delete', methods: ['POST'])]
    public function deleteAvatar(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('delete-avatar', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, photo conservée.');

            return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
        }

        $filename = $user->getAvatarFilename();
        $user->setAvatarFilename(null);
        $this->entityManager->flush();
        $this->avatarUploader->remove($filename);

        $this->addFlash('success', 'Votre photo de profil a été supprimée.');

        return $this->redirectToRoute('app_account', [], Response::HTTP_SEE_OTHER);
    }
}
