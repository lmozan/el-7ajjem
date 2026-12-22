<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Photos de profil des comptes de démonstration (animaux « riches » en costume).
 *
 * Les images sources sont dans resources/demo-avatars/ (hors de public/).
 * Chaque image est copiée puis passe par l'ImageUploader des avatars, exactement
 * comme une photo envoyée par un client : ré-encodage, nom UUID, dossier privé.
 */
final class DemoAvatarProvider
{
    private int $next = 0;

    public function __construct(
        private readonly ImageUploader $avatarUploader,
        #[Autowire('%kernel.project_dir%/resources/demo-avatars')]
        private readonly string $sourceDir,
    ) {
    }

    /** Enregistre une photo pour ce compte et renvoie le nom du fichier créé. */
    public function createFor(User $user): string
    {
        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $source = $this->sourceDir.'/admin.jpg';
        } else {
            $clients = glob($this->sourceDir.'/client-*.jpg') ?: [];
            sort($clients);
            if ([] === $clients) {
                throw new \RuntimeException('Aucune image dans '.$this->sourceDir);
            }
            $source = $clients[$this->next++ % \count($clients)]; // chacun son animal, puis on recommence
        }

        // Copie temporaire : l'original dans resources/ n'est jamais modifié
        $tmp = tempnam(sys_get_temp_dir(), 'avatar');
        copy($source, $tmp);

        try {
            return $this->avatarUploader->upload(new UploadedFile($tmp, basename($source), 'image/jpeg', null, true));
        } finally {
            @unlink($tmp);
        }
    }
}
