<?php

namespace App\Service;

use App\Enum\ServiceCategory;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Image provisoire d'un service de démonstration : bandes en biais aux couleurs de sa catégorie.
 * L'image passe par le même ImageUploader que le formulaire admin (vérification du type réel + nom UUID).
 * L'administrateur la remplace ensuite par une vraie photo.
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

    public function __construct(private readonly ImageUploader $uploader)
    {
    }

    public function create(ServiceCategory $category, int $variant): string
    {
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
}
