<?php

namespace App\Command;

use App\Repository\ServiceRepository;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Remplace la photo d'un service depuis un fichier du serveur.
 * Le fichier passe par le même ImageUploader que le formulaire admin :
 * type réel vérifié, ré-encodage WEBP, nom UUID, ancienne image supprimée.
 *
 *   php bin/console app:service:image "Contours Cristal" /chemin/photo.png
 */
#[AsCommand(name: 'app:service:image', description: "Remplace la photo d'un service par un fichier local")]
final class ServiceImageCommand extends Command
{
    public function __construct(
        private readonly ServiceRepository $serviceRepository,
        private readonly ImageUploader $uploader,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('service', InputArgument::REQUIRED, 'Nom exact du service')
            ->addArgument('file', InputArgument::REQUIRED, "Chemin de l'image (JPEG, PNG ou WEBP)");
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $service = $this->serviceRepository->findOneBy(['name' => $input->getArgument('service')]);
        if (null === $service) {
            $io->error('Service introuvable.');

            return Command::FAILURE;
        }
        $path = (string) $input->getArgument('file');
        if (!is_file($path)) {
            $io->error('Fichier introuvable.');

            return Command::FAILURE;
        }

        // Copie temporaire : l'uploader déplace le fichier, l'original reste intact
        $tmp = tempnam(sys_get_temp_dir(), 'svc');
        copy($path, $tmp);
        try {
            $new = $this->uploader->upload(new UploadedFile($tmp, basename($path), null, null, true));
        } finally {
            @unlink($tmp);
        }

        $old = $service->getImageFilename();
        $service->setImageFilename($new);
        $this->em->flush();
        if (null !== $old) {
            $this->uploader->remove($old);
        }

        $io->success(\sprintf('Nouvelle photo pour « %s ».', $service->getName()));

        return Command::SUCCESS;
    }
}
