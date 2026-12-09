<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Toutes les requêtes passent par le QueryBuilder avec des paramètres liés
 * (setParameter) : aucune valeur n'est concaténée dans le SQL -> pas d'injection.
 *
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * Réservations actives (en attente / confirmées) qui chevauchent l'intervalle [from, to[.
     *
     * @return Reservation[]
     */
    public function findActiveOverlapping(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status IN (:statuses)')
            ->andWhere('r.startAt < :to')
            ->andWhere('r.endAt > :from')
            ->setParameter('statuses', ReservationStatus::activeStatuses())
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('r.startAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Réservations d'un client, les plus récentes d'abord.
     *
     * @return Reservation[]
     */
    public function findForClient(User $client): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('s')
            ->join('r.service', 's')
            ->andWhere('r.client = :client')
            ->setParameter('client', $client)
            ->orderBy('r.startAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countUpcomingActiveForClient(User $client): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.client = :client')
            ->andWhere('r.status IN (:statuses)')
            ->andWhere('r.startAt > :now')
            ->setParameter('client', $client)
            ->setParameter('statuses', ReservationStatus::activeStatuses())
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countForService(int $serviceId): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.service = :service')
            ->setParameter('service', $serviceId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
