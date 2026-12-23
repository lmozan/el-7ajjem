<?php

namespace App\Service;

use App\Enum\ServiceCategory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Photo d'un service de démonstration.
 * Si resources/demo-services/<nom-du-service>.webp existe, c'est cette photo qui est utilisée ;
 * sinon, image provisoire : bandes en biais aux couleurs de la catégorie.
 * Dans les deux cas l'image passe par le même ImageUploader que le formulaire admin
 * (vérification du type réel + nom UUID).
 */
final class DemoServiceImage
{
    /** Couleur d'accent de l'image selon la catégorie */
    private const COLORS = [
        'coupe' => [37, 125, 224],
        'barbe' => [176, 58, 46],
        'soin' => [46, 139, 87],
        'forfait' => [200, 150, 40],
    ];

    public function __construct(
        private readonly ImageUploader $uploader,
        #[Autowire('%kernel.project_dir%/resources/demo-services')]
        private readonly string $photoDir,
    ) {
    }

    public function create(ServiceCategory $category, int $variant, ?string $name = null): string
    {
        if (null !== $name) {
            $photo = $this->photoDir.'/'.(new AsciiSlugger())->slug($name)->lower().'.webp';
            if (is_file($photo)) {
                return $this->uploadCopy($photo, 'image/webp');
            }
        }

        [$r, $g, $b] = self::COLORS[$category->value];
        $w = 800;
        $h = 500;
        $img = imagecreatetruecolor($w, $h);

        for ($y = 0; $y < $h; ++$y) {
            $t = $y / $h;
            imageline($img, 0, $y, $w, $y, imagecolorallocate($img, (int) (30 + 20 * $t), (int) (32 + 20 * $t), (int) (38 + 22 * $t)));
        }

        $accent = imagecolorallocate($img, $r, $g, $b);
        $white = imagecolorallocate($img, 240, 240, 240);
        $stripeX = 120 + ($variant % 8) * 90;
        for ($k = -6; $k < 14; ++$k) {
            $x = $stripeX + $k * 60;
            imagefilledpolygon($img, [$x, 0, $x + 30, 0, $x + 30 - $h, $h, $x - $h, $h], 0 === $k % 2 ? $accent : $white);
        }
        // Bande sombre en bas pour donner du relief
        imagefilledrectangle($img, 0, 360, $w, $h, imagecolorallocatealpha($img, 20, 20, 24, 20));

        $tmp = tempnam(sys_get_temp_dir(), 'demo');
        imagepng($img, $tmp);
        imagedestroy($img);

        try {
            return $this->uploader->upload(new UploadedFile($tmp, 'demo.png', 'image/png', null, true));
        } finally {
            @unlink($tmp);
        }
    }

    /** Copie temporaire : l'uploader déplace le fichier, l'original du dépôt reste intact. */
    private function uploadCopy(string $path, string $mime): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'demo');
        copy($path, $tmp);
        try {
            return $this->uploader->upload(new UploadedFile($tmp, basename($path), $mime, null, true));
        } finally {
            @unlink($tmp);
        }
    }
}
