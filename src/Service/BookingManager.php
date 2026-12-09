<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Service;
use App\Entity\User;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Règles de réservation du salon (un seul fauteuil : deux réservations actives
 * ne peuvent jamais se chevaucher).
 *
 * Toutes les règles sont vérifiées CÔTÉ SERVEUR au moment de réserver :
 * on ne fait jamais confiance au créneau envoyé par le navigateur.
 */
final class BookingManager
{
    /** Jours ouverts (format ISO : 1 = lundi ... 7 = dimanche). */
    public const OPEN_DAYS = [1, 2, 3, 4, 5, 6];
    public const OPENING_TIME = '09:00';
    public const CLOSING_TIME = '19:00';
    public const SLOT_MINUTES = 30;
    /** Délai minimum avant un rendez-vous. */
    public const MIN_NOTICE_MINUTES = 60;
    /** On ne réserve pas plus loin que ce nombre de jours. */
    public const MAX_DAYS_AHEAD = 60;
    /** Nombre maximum de réservations à venir par client (anti-abus). */
    public const MAX_UPCOMING_PER_CLIENT = 3;
    /** Un client peut annuler jusqu'à ce délai avant le rendez-vous. */
    public const CANCEL_LIMIT_HOURS = 2;

    public function __construct(
        private readonly ReservationRepository $reservationRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly LockFactory $lockFactory,
    ) {
    }

    /** Premier et dernier jour réservables (pour le champ date). */
    public function getBookableRange(): array
    {
        $today = new \DateTimeImmutable('today');

        return [$today, $today->modify(sprintf('+%d days', self::MAX_DAYS_AHEAD))];
    }

    public function isOpenDay(\DateTimeImmutable $day): bool
    {
        return \in_array((int) $day->format('N'), self::OPEN_DAYS, true);
    }

    /**
     * Créneaux libres pour ce service ce jour-là.
     *
     * @return list<\DateTimeImmutable>
     */
    public function getAvailableSlots(Service $service, \DateTimeImmutable $day): array
    {
        $day = $day->setTime(0, 0);
        [$firstDay, $lastDay] = $this->getBookableRange();
        if (!$service->isActive() || !$this->isOpenDay($day) || $day < $firstDay || $day > $lastDay) {
            return [];
        }

        $opening = $this->atTime($day, self::OPENING_TIME);
        $closing = $this->atTime($day, self::CLOSING_TIME);
        $earliest = new \DateTimeImmutable(sprintf('+%d minutes', self::MIN_NOTICE_MINUTES));
        $taken = $this->reservationRepository->findActiveOverlapping($opening, $closing);

        $slots = [];
        for ($start = $opening; $start < $closing; $start = $start->modify(sprintf('+%d minutes', self::SLOT_MINUTES))) {
            $end = $start->modify(sprintf('+%d minutes', $service->getDuration()));
            if ($start < $earliest || $end > $closing) {
                continue;
            }
            foreach ($taken as $reservation) {
                // Chevauchement : début avant la fin de l'autre ET fin après le début de l'autre
                if ($start < $reservation->getEndAt() && $end > $reservation->getStartAt()) {
                    continue 2;
                }
            }
            $slots[] = $start;
        }

        return $slots;
    }

    /**
     * Crée une réservation "en attente" après avoir revérifié toutes les règles.
     *
     * @throws BookingException avec un message affichable au client
     */
    public function book(User $client, Service $service, \DateTimeImmutable $startAt, ?string $note): Reservation
    {
        // Verrou : deux clients qui valident le même créneau au même instant
        // passent l'un après l'autre -> pas de double réservation.
        $lock = $this->lockFactory->createLock('reservation-booking', 30);
        $lock->acquire(true);

        try {
            if (!$service->isActive()) {
                throw new BookingException("Ce service n'est plus disponible.");
            }

            if ($this->reservationRepository->countUpcomingActiveForClient($client) >= self::MAX_UPCOMING_PER_CLIENT) {
                throw new BookingException(sprintf('Vous avez déjà %d réservations à venir : annulez-en une ou attendez votre rendez-vous.', self::MAX_UPCOMING_PER_CLIENT));
            }

            $isAvailable = false;
            foreach ($this->getAvailableSlots($service, $startAt) as $slot) {
                if ($slot == $startAt) {
                    $isAvailable = true;
                    break;
                }
            }
            if (!$isAvailable) {
                throw new BookingException("Ce créneau n'est pas disponible. Choisissez-en un autre.");
            }

            $reservation = (new Reservation())
                ->setClient($client)
                ->setStartAt($startAt)
                ->setService($service)
                ->setNote($note);

            $violations = $this->validator->validate($reservation);
            if (\count($violations) > 0) {
                throw new BookingException((string) $violations->get(0)->getMessage());
            }

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            return $reservation;
        } finally {
            $lock->release();
        }
    }

    /** Le client peut-il encore annuler lui-même ? (utilisé par le voter) */
    public function canBeCancelledByClient(Reservation $reservation): bool
    {
        $limit = new \DateTimeImmutable(sprintf('+%d hours', self::CANCEL_LIMIT_HOURS));

        return $reservation->getStatus()->isActive() && $reservation->getStartAt() > $limit;
    }

    private function atTime(\DateTimeImmutable $day, string $time): \DateTimeImmutable
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $day->setTime($hours, $minutes);
    }
}
