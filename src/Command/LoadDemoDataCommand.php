<?php

namespace App\Command;

use App\Entity\Reservation;
use App\Entity\Service;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Enum\ServiceCategory;
use App\Repository\ServiceRepository;
use App\Repository\UserRepository;
use App\Service\AvatarIllustrator;
use App\Service\BookingManager;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Remplit la base avec des données de démonstration :
 * 6 services (avec image), 1 administrateur, 8 clients et ~3 mois de réservations.
 *
 * Les mots de passe sont générés au hasard et affichés UNE seule fois
 * (aucun mot de passe n'est écrit en dur dans le code).
 *
 *   php bin/console app:demo:load            (base vide uniquement)
 *   php bin/console app:demo:load --reset    (efface d'abord toutes les données, avec confirmation)
 */
#[AsCommand(name: 'app:demo:load', description: 'Charge des données de démonstration (services, clients, réservations)')]
final class LoadDemoDataCommand extends Command
{
    private const SERVICES = [
        ['Coupe Signature Prestige', ServiceCategory::Coupe, '25.00', 30, "Coupe sur mesure aux ciseaux et à la tondeuse, shampoing aux huiles essentielles et coiffage final.\nL'élégance intemporelle, ajustée à votre style."],
        ['Dégradé Royal', ServiceCategory::Coupe, '30.00', 45, "Dégradé millimétré à la tondeuse, contours sculptés au rasoir.\nFinition à la pommade premium."],
        ['Barbe Impériale', ServiceCategory::Barbe, '15.00', 30, "Sculpture de la barbe aux ciseaux et à la tondeuse, lignes nettes.\nHuile à barbe au bois de santal offerte."],
        ['Rasage du Gentleman', ServiceCategory::Barbe, '25.00', 45, "Rasage au coupe-chou, serviettes chaudes, mousse onctueuse et baume apaisant.\nLe rituel des grands salons d'antan."],
        ['Rituel Visage Élixir Doré', ServiceCategory::Soin, '35.00', 45, "Nettoyage profond, gommage et masque hydratant aux extraits précieux, pensés pour la peau masculine."],
        ["L'Expérience Couronne", ServiceCategory::Forfait, '38.00', 60, "La Coupe Signature et la Barbe Impériale réunies en un seul rendez-vous, à tarif privilégié."],
    ];

    private const CLIENTS = [
        ['Lucas', 'Martin'], ['Hugo', 'Bernard'], ['Yanis', 'Petit'], ['Nathan', 'Robert'],
        ['Karim', 'Benali'], ['Thomas', 'Moreau'], ['Mehdi', 'Haddad'], ['Julien', 'Lefèvre'],
    ];

    /** Couleur d'accent de l'image selon la catégorie */
    private const COLORS = [
        'coupe' => [37, 125, 224],
        'barbe' => [176, 58, 46],
        'soin' => [46, 139, 87],
        'forfait' => [200, 150, 40],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ImageUploader $uploader,
        private readonly ServiceRepository $serviceRepository,
        private readonly UserRepository $userRepository,
        private readonly AvatarIllustrator $illustrator,
        private readonly ImageUploader $avatarUploader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('reset', null, InputOption::VALUE_NONE, 'Effacer TOUTES les données existantes avant de charger la démo');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $hasData = $this->serviceRepository->count([]) > 0 || $this->userRepository->count([]) > 0;
        if ($hasData && !$input->getOption('reset')) {
            $io->error('La base contient déjà des données. Relancez avec --reset pour tout effacer avant de charger la démo.');

            return Command::FAILURE;
        }
        if ($hasData) {
            if (!$io->confirm('Toutes les réservations, services et comptes (admins compris) vont être supprimés. Continuer ?', false)) {
                return Command::SUCCESS;
            }
            $this->purge();
        }

        mt_srand(2026); // toujours les mêmes données d'une exécution à l'autre

        // ---------- Services ----------
        $services = [];
        foreach (self::SERVICES as [$name, $category, $price, $duration, $description]) {
            $service = (new Service())
                ->setName($name)
                ->setCategory($category)
                ->setPrice($price)
                ->setDuration($duration)
                ->setDescription($description)
                ->setActive(true)
                ->setImageFilename($this->createImage($category, \count($services)));
            $this->em->persist($service);
            $services[] = $service;
        }

        // ---------- Comptes ----------
        $accounts = [];
        $admin = $this->createUser('Admin', 'El 7ajjem', 'admin@barbershop.test', ['ROLE_ADMIN'], $accounts);
        $clients = [];
        foreach (self::CLIENTS as $i => [$first, $last]) {
            $email = strtolower($this->ascii($first).'.'.$this->ascii($last)).'@example.com';
            $clients[] = $this->createUser($first, $last, $email, [], $accounts, $i < 2);
        }

        // ---------- Réservations ----------
        $count = $this->createReservations($services, $clients);

        $this->em->flush();

        $io->success(\sprintf('%d services, %d clients, 1 admin et %d réservations créés.', \count($services), \count($clients), $count));
        $io->warning('Notez ces mots de passe : ils ne seront plus jamais affichés.');
        $io->table(['Rôle', 'Email', 'Mot de passe'], $accounts);

        return Command::SUCCESS;
    }

    /**
     * Les mots de passe ne sont affichés que pour l'admin et les 2 premiers clients
     * (les autres comptes existent seulement pour remplir les statistiques).
     */
    private function createUser(string $first, string $last, string $email, array $roles, array &$accounts, bool $show = true): User
    {
        $password = $this->randomPassword();
        $user = (new User())
            ->setFirstName($first)
            ->setLastName($last)
            ->setEmail($email)
            ->setPhone('06 '.implode(' ', array_map(fn () => \sprintf('%02d', mt_rand(0, 99)), range(1, 4))))
            ->setRoles($roles);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $user->setAvatarFilename($this->illustrator->createFor($user)); // portrait illustré
        $this->em->persist($user);

        if ($roles !== [] || $show) {
            $accounts[] = [$roles === [] ? 'Client' : 'Admin', $email, $password];
        }

        return $user;
    }

    /**
     * Crée ~3 mois d'historique et 2 semaines de rendez-vous à venir,
     * dans les horaires d'ouverture et sans chevauchement.
     *
     * @param Service[] $services
     * @param User[]    $clients
     */
    private function createReservations(array $services, array $clients): int
    {
        $now = new \DateTimeImmutable();
        $today = $now->setTime(0, 0);
        $weights = [5, 3, 3, 1, 1, 2]; // la coupe classique est la plus demandée
        $count = 0;

        for ($offset = -90; $offset <= 14; ++$offset) {
            $day = $today->modify(\sprintf('%+d days', $offset));
            if (!\in_array((int) $day->format('N'), BookingManager::OPEN_DAYS, true)) {
                continue;
            }

            $wanted = $offset < 0 ? mt_rand(1, 5) : ($offset === 0 ? 3 : mt_rand(0, 3));
            $cursor = $day->modify(BookingManager::OPENING_TIME);
            $closing = $day->modify(BookingManager::CLOSING_TIME);

            for ($i = 0; $i < $wanted; ++$i) {
                // Créneau suivant : on saute 0 à 4 demi-heures après le rendez-vous précédent
                $start = $cursor->modify('+'.(mt_rand(0, 4) * BookingManager::SLOT_MINUTES).' minutes');
                $service = $services[$this->weightedIndex($weights)];
                $end = $start->modify('+'.$service->getDuration().' minutes');
                if ($end > $closing) {
                    break;
                }
                $cursor = $end;

                // Les 2 comptes de démo (Lucas, Hugo) n'ont que de l'historique :
                // ils peuvent donc réserver librement pendant la démo (limite de 3 à venir).
                $client = $start < $now ? $clients[mt_rand(0, \count($clients) - 1)] : $clients[mt_rand(2, \count($clients) - 1)];

                $reservation = (new Reservation())
                    ->setClient($client)
                    ->setService($service)
                    ->setStartAt($start)
                    ->setStatus($this->statusFor($start, $now));
                $this->em->persist($reservation);
                ++$count;
            }
        }

        return $count;
    }

    private function statusFor(\DateTimeImmutable $start, \DateTimeImmutable $now): ReservationStatus
    {
        $roll = mt_rand(1, 100);
        if ($start < $now) {
            return $roll <= 88 ? ReservationStatus::Completed : ReservationStatus::Cancelled;
        }

        return match (true) {
            $roll <= 55 => ReservationStatus::Confirmed,
            $roll <= 92 => ReservationStatus::Pending,
            default => ReservationStatus::Cancelled,
        };
    }

    private function weightedIndex(array $weights): int
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $index => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * Dessine une image d'illustration (fond sombre + bandes "enseigne de barbier")
     * puis la fait passer par le même ImageUploader que le formulaire admin
     * (vérification du type réel + nom UUID).
     */
    private function createImage(ServiceCategory $category, int $variant): string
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
        $stripeX = 120 + $variant * 90;
        for ($k = -6; $k < 14; ++$k) {
            $x = $stripeX + $k * 60;
            imagefilledpolygon($img, [$x, 0, $x + 30, 0, $x + 30 - $h, $h, $x - $h, $h], 0 === $k % 2 ? $accent : $white);
        }
        // Bande sombre centrale pour donner du relief
        imagefilledrectangle($img, 0, 360, $w, $h, imagecolorallocatealpha($img, 20, 20, 24, 20));

        $tmp = tempnam(sys_get_temp_dir(), 'demo');
        imagepng($img, $tmp);
        imagedestroy($img);

        return $this->uploader->upload(new UploadedFile($tmp, 'demo.png', 'image/png', null, true));
    }

    private function purge(): void
    {
        foreach ($this->serviceRepository->findAll() as $service) {
            $this->uploader->remove($service->getImageFilename());
        }
        foreach ($this->userRepository->findAll() as $user) {
            $this->avatarUploader->remove($user->getAvatarFilename());
        }
        $this->em->createQuery('DELETE FROM App\Entity\Reservation r')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Service s')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\User u')->execute();
    }

    private function randomPassword(): string
    {
        // 12 caractères avec au moins une minuscule, une majuscule et un chiffre (règles de l'inscription)
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $password = '';
            for ($i = 0; $i < 12; ++$i) {
                $password .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
            }
        } while (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password));

        return $password;
    }

    private function ascii(string $text): string
    {
        return (string) preg_replace('/[^a-z]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT', $text));
    }
}
