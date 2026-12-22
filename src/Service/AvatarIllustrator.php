<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Dessine (avec GD, sans service externe ni photo réelle) un portrait illustré pour un compte :
 * couleur de fond, teint, coiffure et barbe sont choisis à partir de l'email,
 * donc un même compte obtient toujours le même portrait.
 *
 * L'image passe ensuite par l'ImageUploader des avatars, exactement comme une photo
 * envoyée par un client (ré-encodage, nom UUID, dossier hors de public/).
 */
final class AvatarIllustrator
{
    private const SIZE = 1024; // dessin en grand puis réduction : bords lissés

    private const BACKGROUNDS = [
        [33, 37, 41], [94, 37, 46], [28, 66, 56], [40, 56, 92], [84, 62, 30], [52, 46, 82], [24, 80, 92], [92, 52, 32],
    ];
    private const SKINS = [
        [241, 204, 178], [224, 177, 140], [198, 146, 106], [161, 110, 75], [120, 80, 54], [236, 192, 160],
    ];
    private const HAIRS = [
        [28, 24, 22], [58, 40, 30], [92, 62, 38], [20, 20, 20], [120, 84, 50], [70, 70, 72],
    ];
    private const SHIRTS = [
        [240, 240, 240], [201, 162, 39], [52, 58, 64], [173, 181, 189], [130, 30, 40], [33, 90, 140],
    ];

    public function __construct(private readonly ImageUploader $avatarUploader)
    {
    }

    /** Crée le portrait et renvoie le nom du fichier enregistré. */
    public function createFor(User $user): string
    {
        $seed = crc32(strtolower((string) $user->getEmail()));
        $pick = static fn (array $list, int $shift) => $list[($seed >> $shift) % \count($list)];
        $isAdmin = \in_array('ROLE_ADMIN', $user->getRoles(), true);

        $s = self::SIZE;
        $img = imagecreatetruecolor($s, $s);
        imagealphablending($img, true);

        // Fond + halo plus clair derrière la tête
        [$r, $g, $b] = $isAdmin ? [20, 20, 20] : $pick(self::BACKGROUNDS, 0);
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
        imagefilledellipse($img, $s / 2, (int) ($s * .45), (int) ($s * .95), (int) ($s * .95), imagecolorallocatealpha($img, 255, 255, 255, 116));

        $skin = $pick(self::SKINS, 3);
        $hairRgb = $pick(self::HAIRS, 6);
        $shirtRgb = $isAdmin ? [201, 162, 39] : $pick(self::SHIRTS, 9);
        $hairStyle = $isAdmin ? 1 : ($seed >> 12) % 5;   // 0 court, 1 dégradé, 2 banane, 3 bouclé, 4 chauve
        $beardStyle = $isAdmin ? 2 : ($seed >> 15) % 4;  // 0 aucune, 1 courte, 2 pleine, 3 bouc

        $c = fn (array $rgb, int $alpha = 0) => imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $alpha);
        $shade = fn (array $rgb, float $k) => [(int) ($rgb[0] * $k), (int) ($rgb[1] * $k), (int) ($rgb[2] * $k)];

        $cx = (int) ($s / 2);
        $headY = (int) ($s * .43);
        $headW = (int) ($s * .40);
        $headH = (int) ($s * .50);

        // Épaules, col en V, cou
        imagefilledellipse($img, $cx, (int) ($s * 1.08), (int) ($s * .95), (int) ($s * .62), $c($shirtRgb));
        imagefilledrectangle($img, $cx - (int) ($s * .075), (int) ($s * .60), $cx + (int) ($s * .075), (int) ($s * .82), $c($shade($skin, .86)));
        imagefilledpolygon($img, [$cx - (int) ($s * .11), (int) ($s * .79), $cx + (int) ($s * .11), (int) ($s * .79), $cx, (int) ($s * .90)], $c($shade($skin, .86)));
        if ($isAdmin) { // tablier de barbier sombre sur chemise dorée
            imagefilledpolygon($img, [$cx - (int) ($s * .2), $s, $cx - (int) ($s * .12), (int) ($s * .86), $cx + (int) ($s * .12), (int) ($s * .86), $cx + (int) ($s * .2), $s], $c([30, 30, 30]));
        }

        // Cheveux arrière (volume) avant la tête
        if (3 === $hairStyle) {
            for ($i = 0; $i < 14; ++$i) {
                $a = M_PI + $i * M_PI / 13;
                imagefilledellipse($img, $cx + (int) (cos($a) * $headW * .52), $headY - (int) ($headH * .12) + (int) (sin($a) * $headH * .48), (int) ($s * .16), (int) ($s * .16), $c($hairRgb));
            }
        }

        // Oreilles et tête
        foreach ([-1, 1] as $side) {
            imagefilledellipse($img, $cx + $side * (int) ($headW * .5), $headY + (int) ($headH * .04), (int) ($s * .08), (int) ($s * .12), $c($shade($skin, .93)));
        }
        imagefilledellipse($img, $cx, $headY, $headW, $headH, $c($skin));

        // Coiffure
        $top = $headY - (int) ($headH * .5);
        match ($hairStyle) {
            0 => imagefilledarc($img, $cx, $headY - (int) ($headH * .2), (int) ($headW * 1.04), (int) ($headH * .7), 180, 360, $c($hairRgb), IMG_ARC_PIE),
            1 => imagefilledarc($img, $cx, $headY - (int) ($headH * .22), (int) ($headW * 1.0), (int) ($headH * .6), 180, 360, $c($hairRgb, 20), IMG_ARC_PIE),
            2 => (function () use ($img, $cx, $headY, $headW, $headH, $top, $c, $hairRgb) {
                imagefilledarc($img, $cx, $headY - (int) ($headH * .2), (int) ($headW * 1.02), (int) ($headH * .7), 180, 360, $c($hairRgb), IMG_ARC_PIE);
                imagefilledellipse($img, $cx + (int) ($headW * .06), $top + (int) ($headH * .02), (int) ($headW * .9), (int) ($headH * .34), $c($hairRgb));
            })(),
            3 => imagefilledarc($img, $cx, $headY - (int) ($headH * .2), (int) ($headW * 1.02), (int) ($headH * .66), 180, 360, $c($hairRgb), IMG_ARC_PIE),
            default => imagefilledarc($img, $cx, $headY - (int) ($headH * .1), (int) ($headW * .9), (int) ($headH * .7), 200, 340, $c([255, 255, 255], 110), IMG_ARC_PIE),
        };

        // Barbe
        $jawY = $headY + (int) ($headH * .18);
        if (1 === $beardStyle) {
            imagefilledarc($img, $cx, $headY + (int) ($headH * .12), $headW, (int) ($headH * .78), 0, 180, $c($hairRgb, 85), IMG_ARC_PIE);
        } elseif (2 === $beardStyle) {
            imagefilledarc($img, $cx, $headY + (int) ($headH * .12), (int) ($headW * 1.02), (int) ($headH * .84), 0, 180, $c($hairRgb), IMG_ARC_PIE);
            imagefilledellipse($img, $cx, $jawY + (int) ($headH * .08), (int) ($headW * .42), (int) ($headH * .14), $c($skin)); // bouche dégagée
        } elseif (3 === $beardStyle) {
            imagefilledellipse($img, $cx, $jawY + (int) ($headH * .2), (int) ($headW * .34), (int) ($headH * .2), $c($hairRgb));
        }
        if ($beardStyle >= 2) { // moustache
            imagefilledellipse($img, $cx, $jawY + (int) ($headH * .01), (int) ($headW * .42), (int) ($headH * .07), $c($hairRgb));
        }

        // Yeux, sourcils, nez, bouche
        $eyeY = $headY - (int) ($headH * .02);
        foreach ([-1, 1] as $side) {
            $ex = $cx + $side * (int) ($headW * .19);
            imagefilledellipse($img, $ex, $eyeY, (int) ($s * .045), (int) ($s * .05), $c([30, 30, 30]));
            imagefilledellipse($img, $ex + (int) ($s * .008), $eyeY - (int) ($s * .01), (int) ($s * .012), (int) ($s * .012), $c([255, 255, 255], 30));
            imagesetthickness($img, (int) ($s * .018));
            imageline($img, $ex - (int) ($s * .04), $eyeY - (int) ($s * .055) + $side * 0, $ex + (int) ($s * .04), $eyeY - (int) ($s * .062), $c($shade($hairRgb, 1.0)));
        }
        imagesetthickness($img, (int) ($s * .012));
        imagearc($img, $cx, $headY + (int) ($headH * .08), (int) ($s * .05), (int) ($s * .05), 20, 160, $c($shade($skin, .72)));
        imagearc($img, $cx, $jawY + (int) ($headH * .05), (int) ($headW * .26), (int) ($headH * .09), 15, 165, $c([110, 50, 50]));
        imagesetthickness($img, 1);

        // Réduction à 512 px (lissage) puis enregistrement via l'uploader sécurisé
        $out = imagecreatetruecolor(512, 512);
        imagecopyresampled($out, $img, 0, 0, 0, 0, 512, 512, $s, $s);
        imagedestroy($img);

        $tmp = tempnam(sys_get_temp_dir(), 'avatar');
        imagepng($out, $tmp);
        imagedestroy($out);

        try {
            return $this->avatarUploader->upload(new UploadedFile($tmp, 'avatar.png', 'image/png', null, true));
        } finally {
            @unlink($tmp);
        }
    }
}
