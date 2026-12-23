<?php

namespace App\Command;

use App\Entity\Service;
use App\Repository\ServiceRepository;
use App\Service\DemoServiceImage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Ajoute les services de démo qui manquent (comparaison par nom), sans rien effacer :
 * comptes, réservations et services existants restent intacts.
 *
 *   php bin/console app:demo:services
 */
#[AsCommand(name: 'app:demo:services', description: 'Ajoute les services de démonstration manquants, sans rien effacer')]
final class DemoServicesCommand extends Command
{
    public function __construct(
        private readonly ServiceRepository $serviceRepository,
        private readonly DemoServiceImage $serviceImages,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $added = [];

        foreach (LoadDemoDataCommand::SERVICES as $i => [$name, $category, $price, $duration, $description]) {
            if (null !== $this->serviceRepository->findOneBy(['name' => $name])) {
                continue;
            }
            $this->em->persist((new Service())
                ->setName($name)
                ->setCategory($category)
                ->setPrice($price)
                ->setDuration($duration)
                ->setDescription($description)
                ->setActive(true)
                ->setImageFilename($this->serviceImages->create($category, $i, $name)));
            $added[] = $name;
        }
        $this->em->flush();

        $io->success([] === $added ? 'Tous les services de démo sont déjà là.' : \sprintf('%d service(s) ajouté(s) : %s', \count($added), implode(', ', $added)));

        return Command::SUCCESS;
    }
}
