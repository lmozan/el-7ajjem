<?php

namespace App\Repository;

use App\Entity\Service;
use App\Enum\ServiceCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Service>
 */
class ServiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Service::class);
    }

    /**
     * Services actifs filtrés (catalogue client). Paramètres liés : pas d'injection SQL.
     *
     * @return Service[]
     */
    public function findActiveFiltered(?ServiceCategory $category, ?string $maxPrice, ?int $maxDuration): array
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.active = :active')
            ->setParameter('active', true)
            ->orderBy('s.category', 'ASC')
            ->addOrderBy('s.price', 'ASC');

        if (null !== $category) {
            $qb->andWhere('s.category = :category')->setParameter('category', $category);
        }
        if (null !== $maxPrice) {
            $qb->andWhere('s.price <= :maxPrice')->setParameter('maxPrice', $maxPrice);
        }
        if (null !== $maxDuration) {
            $qb->andWhere('s.duration <= :maxDuration')->setParameter('maxDuration', $maxDuration);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Service[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('s')
            ->orderBy('s.category', 'ASC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
