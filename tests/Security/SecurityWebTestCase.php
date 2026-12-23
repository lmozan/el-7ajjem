<?php

namespace App\Tests\Security;

use App\Entity\Reservation;
use App\Entity\Service;
use App\Entity\User;
use App\Enum\ServiceCategory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base commune des tests de sécurité.
 * Avant chaque test, la base barbershop_test est vidée puis remplie avec un jeu minimal :
 * un admin, deux clients (Alice et Bob), un service et une réservation à venir de Bob.
 */
abstract class SecurityWebTestCase extends WebTestCase
{
    protected const PASSWORD = 'Test-Password-123';

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected User $admin;
    protected User $alice;
    protected User $bob;
    protected Service $service;
    protected Reservation $bobReservation;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->em->createQuery('DELETE FROM App\Entity\Reservation r')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Service s')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\User u')->execute();

        $this->admin = $this->createUser('admin@test.local', ['ROLE_ADMIN'], 'Admin');
        $this->alice = $this->createUser('alice@test.local', [], 'Alice');
        $this->bob = $this->createUser('bob@test.local', [], 'Bob');

        $this->service = (new Service())
            ->setName('Coupe test')
            ->setCategory(ServiceCategory::Coupe)
            ->setPrice('20.00')
            ->setDuration(30)
            ->setDescription('Service créé pour les tests.')
            ->setActive(true)
            ->setImageFilename('00000000-0000-4000-8000-000000000000.webp');
        $this->em->persist($this->service);

        // Dans 5 jours à 10 h : à venir et annulable (plus de 2 h avant)
        $this->bobReservation = (new Reservation())
            ->setClient($this->bob)
            ->setService($this->service)
            ->setStartAt(new \DateTimeImmutable('+5 days 10:00'));
        $this->em->persist($this->bobReservation);

        $this->em->flush();
    }

    /** @param list<string> $roles */
    protected function createUser(string $email, array $roles, string $firstName): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setRoles($roles)
            ->setFirstName($firstName)
            ->setLastName('Test');
        $hasher = static::getContainer()->get('security.user_password_hasher');
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));
        $this->em->persist($user);

        return $user;
    }

    /** Recharge une entité depuis la base (après une requête HTTP). */
    protected function reload(object $entity): object
    {
        $this->em->clear();

        return $this->em->find($entity::class, $entity->getId());
    }
}
