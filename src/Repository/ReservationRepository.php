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

    /**
     * Liste admin, avec filtres optionnels (statut, période).
     *
     * @return Reservation[]
     */
    public function findForAdmin(?ReservationStatus $status, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to, int $limit = 200): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c', 's')
            ->join('r.client', 'c')
            ->join('r.service', 's')
            ->orderBy('r.startAt', 'DESC')
            ->setMaxResults($limit);

        if (null !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }
        if (null !== $from) {
            $qb->andWhere('r.startAt >= :from')->setParameter('from', $from);
        }
        if (null !== $to) {
            $qb->andWhere('r.startAt < :to')->setParameter('to', $to);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Réservations (non annulées) dont le début est dans [from, to[ : sert aux statistiques.
     *
     * @return Reservation[]
     */
    public function findNotCancelledBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status != :cancelled')
            ->andWhere('r.startAt >= :from')
            ->andWhere('r.startAt < :to')
            ->setParameter('cancelled', ReservationStatus::Cancelled)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();
    }

    public function countActiveBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.status IN (:statuses)')
            ->andWhere('r.startAt >= :from')
            ->andWhere('r.startAt < :to')
            ->setParameter('statuses', ReservationStatus::activeStatuses())
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countUpcomingByStatus(ReservationStatus $status): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.status = :status')
            ->andWhere('r.startAt >= :now')
            ->setParameter('status', $status)
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Chiffre d'affaires = somme des réservations TERMINÉES (prestations réellement faites). */
    public function revenue(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): float
    {
        $qb = $this->createQueryBuilder('r')
            ->select('COALESCE(SUM(r.price), 0)')
            ->andWhere('r.status = :completed')
            ->setParameter('completed', ReservationStatus::Completed);
        if (null !== $from) {
            $qb->andWhere('r.startAt >= :from')->setParameter('from', $from);
        }
        if (null !== $to) {
            $qb->andWhere('r.startAt < :to')->setParameter('to', $to);
        }

        return (float) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Services les plus demandés (réservations non annulées).
     *
     * @return list<array{name: string, total: int, revenue: string}>
     */
    public function topServices(int $limit = 5): array
    {
        return $this->createQueryBuilder('r')
            ->select('s.name AS name', 'COUNT(r.id) AS total',
                'COALESCE(SUM(CASE WHEN r.status = :completed THEN r.price ELSE 0 END), 0) AS revenue')
            ->join('r.service', 's')
            ->andWhere('r.status != :cancelled')
            ->setParameter('cancelled', ReservationStatus::Cancelled)
            ->setParameter('completed', ReservationStatus::Completed)
            ->groupBy('s.id', 's.name')
            ->orderBy('total', 'DESC')
            ->addOrderBy('s.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();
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
