<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Enregistre les images envoyées de façon sécurisée :
 *  - le type est vérifié AVANT (contrainte Image du formulaire, basée sur le vrai contenu du fichier) ;
 *  - le nom d'origine est ignoré : nouveau nom = UUID aléatoire ;
 *  - l'extension vient du type MIME réel détecté, pas de ce qu'a envoyé l'utilisateur ;
 *  - le dossier est hors de public/.
 */
final class ImageUploader
{
    /** Seules extensions possibles pour un fichier enregistré. */
    public const ALLOWED_EXTENSIONS = ['jpg', 'png', 'webp'];

    /** Format exact d'un nom généré : sert aussi à refuser tout autre nom (ex. "../../.env"). */
    public const FILENAME_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(jpg|png|webp)';

    private const MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        #[Autowire('%app.service_images_dir%')]
        private readonly string $targetDirectory,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function upload(UploadedFile $file): string
    {
        // getMimeType() lit le contenu du fichier (finfo), contrairement à getClientMimeType()
        $mimeType = $file->getMimeType();
        $extension = self::MIME_TO_EXTENSION[$mimeType] ?? null;
        if (null === $extension) {
            throw new \InvalidArgumentException('Type de fichier non autorisé.');
        }

        $filename = Uuid::v4()->toRfc4122().'.'.$extension;

        $this->filesystem->mkdir($this->targetDirectory, 0750);
        $file->move($this->targetDirectory, $filename);

        return $filename;
    }

    public function remove(?string $filename): void
    {
        if (null === $filename || !self::isValidFilename($filename)) {
            return;
        }

        $this->filesystem->remove($this->getPath($filename));
    }

    public function getPath(string $filename): string
    {
        return $this->targetDirectory.'/'.$filename;
    }

    public static function isValidFilename(string $filename): bool
    {
        return 1 === preg_match('#^'.self::FILENAME_PATTERN.'$#', $filename);
    }
}
