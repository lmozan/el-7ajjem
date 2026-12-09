<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Donne (ou retire) le rôle administrateur à un compte existant.
 * Seule façon de créer un admin : il faut un accès au serveur, impossible depuis le site.
 *
 *   php bin/console app:user:promote email@exemple.com
 *   php bin/console app:user:promote email@exemple.com --revoke
 */
#[AsCommand(name: 'app:user:promote', description: 'Donne ou retire le rôle ROLE_ADMIN à un utilisateur')]
final class PromoteAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, "Email du compte (déjà inscrit sur le site)")
            ->addOption('revoke', null, InputOption::VALUE_NONE, 'Retirer le rôle admin au lieu de le donner');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        $user = $this->userRepository->findOneBy(['email' => $email]);
        if (null === $user) {
            $io->error(sprintf('Aucun utilisateur avec l\'email "%s". Inscrivez-vous d\'abord sur /register.', $email));

            return Command::FAILURE;
        }

        $roles = array_values(array_diff($user->getRoles(), ['ROLE_USER', 'ROLE_ADMIN']));
        if (!$input->getOption('revoke')) {
            $roles[] = 'ROLE_ADMIN';
        }
        $user->setRoles($roles);
        $this->entityManager->flush();

        $io->success(sprintf('%s est maintenant %s.', $email, $input->getOption('revoke') ? 'simple client' : 'administrateur'));

        return Command::SUCCESS;
    }
}
