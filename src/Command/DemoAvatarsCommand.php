<?php

namespace App\Command;

use App\Repository\UserRepository;
use App\Service\DemoAvatarProvider;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Donne une photo de profil de démo (animal en costume) aux comptes.
 *
 *   php bin/console app:demo:avatars            (seulement les comptes sans photo)
 *   php bin/console app:demo:avatars --all      (remplace aussi les photos des clients ;
 *                                                la photo d'un admin n'est jamais remplacée)
 */
#[AsCommand(name: 'app:demo:avatars', description: 'Ajoute une photo de profil de démo aux comptes sans photo')]
final class DemoAvatarsCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly DemoAvatarProvider $avatars,
        private readonly ImageUploader $avatarUploader,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Remplacer aussi les photos des clients');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $all = (bool) $input->getOption('all');
        $count = 0;

        foreach ($this->userRepository->findAll() as $user) {
            $old = $user->getAvatarFilename();
            $isAdmin = \in_array('ROLE_ADMIN', $user->getRoles(), true);
            if (null !== $old && (!$all || $isAdmin)) {
                continue;
            }
            $user->setAvatarFilename($this->avatars->createFor($user));
            $this->avatarUploader->remove($old);
            ++$count;
        }
        $this->em->flush();

        $io->success(\sprintf('%d photo(s) de profil ajoutée(s).', $count));

        return Command::SUCCESS;
    }
}
