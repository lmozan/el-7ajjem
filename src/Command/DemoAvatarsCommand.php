<?php

namespace App\Command;

use App\Repository\UserRepository;
use App\Service\AvatarIllustrator;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Donne un portrait illustré à chaque compte qui n'a pas encore de photo.
 *
 *   php bin/console app:demo:avatars            (seulement les comptes sans photo)
 *   php bin/console app:demo:avatars --all      (remplace aussi les photos existantes)
 */
#[AsCommand(name: 'app:demo:avatars', description: 'Ajoute un portrait illustré aux comptes sans photo de profil')]
final class DemoAvatarsCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly AvatarIllustrator $illustrator,
        private readonly ImageUploader $avatarUploader,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Remplacer aussi les photos déjà envoyées');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $all = (bool) $input->getOption('all');
        $count = 0;

        foreach ($this->userRepository->findAll() as $user) {
            $old = $user->getAvatarFilename();
            if (null !== $old && !$all) {
                continue;
            }
            $user->setAvatarFilename($this->illustrator->createFor($user));
            $this->avatarUploader->remove($old);
            ++$count;
        }
        $this->em->flush();

        $io->success(\sprintf('%d portrait(s) ajouté(s).', $count));

        return Command::SUCCESS;
    }
}
