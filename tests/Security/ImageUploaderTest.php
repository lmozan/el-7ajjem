<?php

namespace App\Tests\Security;

use App\Service\ImageUploader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Upload sécurisé : type réel vérifié (pas l'extension), image ré-encodée, nom UUID.
 */
final class ImageUploaderTest extends TestCase
{
    private string $dir;
    private ImageUploader $uploader;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/uploader-test-'.bin2hex(random_bytes(4));
        $this->uploader = new ImageUploader($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testScriptPhpDeguiseEnImageRefuse(): void
    {
        // Un script PHP inoffensif, mais envoyé sous un nom et un type d'image
        $fake = $this->tempFile("<?php\necho 'ceci est un script, pas une image';\n");

        $this->expectException(\InvalidArgumentException::class);
        // Le navigateur prétend "image/jpeg" et le nom finit par .jpg : c'est le contenu qui compte
        $this->uploader->upload(new UploadedFile($fake, 'photo.jpg', 'image/jpeg', null, true));
    }

    public function testVraieImageRenommeeEtReencodee(): void
    {
        $img = imagecreatetruecolor(40, 30);
        ob_start();
        imagepng($img);
        $path = $this->tempFile((string) ob_get_clean());

        $name = $this->uploader->upload(new UploadedFile($path, '../../piege.php.png', 'image/png', null, true));

        self::assertMatchesRegularExpression('/^'.ImageUploader::FILENAME_PATTERN.'$/', $name, "Nom UUID : le nom d'origine est ignoré");
        self::assertFileExists($this->dir.'/'.$name);
        self::assertFileDoesNotExist($this->dir.'/piege.php.png');
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return $path;
    }
}
