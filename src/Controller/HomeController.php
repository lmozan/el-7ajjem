<?php

namespace App\Controller;

use App\Entity\Service;
use App\Enum\ServiceCategory;
use App\Repository\ServiceRepository;
use App\Service\BookingManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /** Nombre de prestations mises en avant sur l'accueil */
    private const FEATURED_SERVICES = 6;

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(ServiceRepository $serviceRepository): Response
    {
        // Seulement les services actifs (requête Doctrine paramétrée)
        $services = $this->pickFeatured($serviceRepository->findActiveFiltered(null, null, null));

        return $this->render('home/index.html.twig', [
            'services' => $services,
            'opening_time' => BookingManager::OPENING_TIME,
            'closing_time' => BookingManager::CLOSING_TIME,
            'cancel_limit_hours' => BookingManager::CANCEL_LIMIT_HOURS,
        ]);
    }

    /**
     * Une prestation de chaque catégorie à tour de rôle, la plus haut de gamme d'abord :
     * l'accueil montre toute la gamme au lieu des seules barbes les moins chères.
     *
     * @param list<Service> $services
     *
     * @return list<Service>
     */
    private function pickFeatured(array $services): array
    {
        $byCategory = [];
        foreach ($services as $service) {
            $byCategory[$service->getCategory()->value][] = $service;
        }
        foreach ($byCategory as &$group) {
            usort($group, static fn (Service $a, Service $b): int => (float) $b->getPrice() <=> (float) $a->getPrice());
        }
        unset($group);

        $featured = [];
        while (\count($featured) < self::FEATURED_SERVICES && [] !== $byCategory) {
            foreach (ServiceCategory::cases() as $category) {
                if (!empty($byCategory[$category->value]) && \count($featured) < self::FEATURED_SERVICES) {
                    $featured[] = array_shift($byCategory[$category->value]);
                }
            }
            $byCategory = array_filter($byCategory);
        }

        return $featured;
    }
}
