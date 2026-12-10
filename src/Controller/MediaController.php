<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\ImageUploader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Sert les images stockées hors de public/.
 * La route n'accepte QUE le format de nom généré par ImageUploader (UUID + jpg/png/webp) :
 * impossible de demander "../.env" ou un autre fichier du serveur.
 */
final class MediaController extends AbstractController
{
    private const MIME_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    #[Route('/media/services/{filename}', name: 'media_service_image', requirements: ['filename' => ImageUploader::FILENAME_PATTERN], methods: ['GET'])]
    public function serviceImage(string $filename, ImageUploader $imageUploader): BinaryFileResponse
    {
        $path = $imageUploader->getPath($filename);
        if (!is_file($path)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', self::MIME_TYPES[pathinfo($filename, \PATHINFO_EXTENSION)]);
        // Le navigateur ne doit pas "deviner" un autre type (ex. HTML caché dans une image)
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename);
        $response->setPublic();
        $response->setMaxAge(86400);

        return $response;
    }

    /**
     * Photo de profil : visible uniquement par son propriétaire et par l'admin.
     * Un autre client qui devine le nom (UUID) reçoit une 404, comme si elle n'existait pas.
     */
    #[Route('/media/avatars/{filename}', name: 'media_avatar', requirements: ['filename' => ImageUploader::FILENAME_PATTERN], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function avatar(string $filename, ImageUploader $avatarUploader): BinaryFileResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        if ($user->getAvatarFilename() !== $filename && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createNotFoundException();
        }

        $path = $avatarUploader->getPath($filename);
        if (!is_file($path)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', self::MIME_TYPES[pathinfo($filename, \PATHINFO_EXTENSION)]);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename);
        // Donnée personnelle : jamais en cache partagé (proxy, CDN)
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }
}
