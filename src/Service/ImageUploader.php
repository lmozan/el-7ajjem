<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Enregistre les images envoyées de façon sécurisée :
 *  - le type est vérifié AVANT (contrainte Image du formulaire, basée sur le vrai contenu du fichier) ;
 *  - l'image est RÉ-ENCODÉE par GD : on ne garde jamais le fichier d'origine.
 *    Tout ce qui n'est pas de l'image (code caché, métadonnées EXIF, GPS...) disparaît,
 *    et l'image est réduite à $maxDimension pixels (fichier léger, page rapide) ;
 *  - le nom d'origine est ignoré : nouveau nom = UUID aléatoire ;
 *  - le dossier est hors de public/.
 */
final class ImageUploader
{
    /** Seules extensions possibles pour un fichier enregistré. */
    public const ALLOWED_EXTENSIONS = ['jpg', 'png', 'webp'];

    /** Format exact d'un nom généré : sert aussi à refuser tout autre nom (ex. "../../.env"). */
    public const FILENAME_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(jpg|png|webp)';

    private const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Qualité de compression (0-100) : bon compromis poids / netteté. */
    private const QUALITY = 82;

    public function __construct(
        #[Autowire('%app.service_images_dir%')]
        private readonly string $targetDirectory,
        private readonly int $maxDimension = 1600,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function upload(UploadedFile $file): string
    {
        // getMimeType() lit le contenu du fichier (finfo), contrairement à getClientMimeType()
        if (!\in_array($file->getMimeType(), self::ALLOWED_MIME_TYPES, true)) {
            throw new \InvalidArgumentException('Type de fichier non autorisé.');
        }

        $image = @imagecreatefromstring((string) file_get_contents($file->getPathname()));
        if (false === $image) {
            throw new \InvalidArgumentException('Image illisible ou corrompue.');
        }

        $image = $this->fixOrientation($image, $file);
        $image = $this->shrink($image);

        // WEBP (léger, garde la transparence) si le serveur sait l'écrire, sinon JPEG
        $useWebp = \function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
        $filename = Uuid::v4()->toRfc4122().($useWebp ? '.webp' : '.jpg');

        $this->filesystem->mkdir($this->targetDirectory, 0750);
        $path = $this->getPath($filename);

        if ($useWebp) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $ok = imagewebp($image, $path, self::QUALITY);
        } else {
            $ok = imagejpeg($this->flattenOnWhite($image), $path, self::QUALITY);
        }
        imagedestroy($image);

        if (!$ok) {
            $this->filesystem->remove($path);
            throw new \RuntimeException("Impossible d'enregistrer l'image.");
        }

        // Le fichier temporaire d'origine n'est plus utile
        $this->filesystem->remove($file->getPathname());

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

    /** Réduit l'image pour que son plus grand côté fasse au plus $maxDimension pixels. */
    private function shrink(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $largest = max($width, $height);
        if ($largest <= $this->maxDimension) {
            return $image;
        }

        $ratio = $this->maxDimension / $largest;
        $resized = imagecreatetruecolor(max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $width, $height);
        imagedestroy($image);

        return $resized;
    }

    /** Photos de téléphone : l'orientation est stockée dans l'EXIF, qu'on va supprimer. On l'applique d'abord. */
    private function fixOrientation(\GdImage $image, UploadedFile $file): \GdImage
    {
        if ('image/jpeg' !== $file->getMimeType() || !\function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($file->getPathname());
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if (0 === $angle) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if (false === $rotated) {
            return $image;
        }
        imagedestroy($image);

        return $rotated;
    }

    /** JPEG n'a pas de transparence : on pose l'image sur un fond blanc. */
    private function flattenOnWhite(\GdImage $image): \GdImage
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }
}
