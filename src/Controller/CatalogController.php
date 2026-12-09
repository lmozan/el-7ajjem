<?php

namespace App\Controller;

use App\Entity\Service;
use App\Enum\ServiceCategory;
use App\Repository\ServiceRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Catalogue public des services, avec filtres (catégorie, prix max, durée max).
 */
final class CatalogController extends AbstractController
{
    #[Route('/services', name: 'catalog_index', methods: ['GET'])]
    public function index(Request $request, ServiceRepository $serviceRepository): Response
    {
        // Chaque filtre est converti/validé : une valeur invalide est simplement ignorée.
        $category = ServiceCategory::tryFrom($request->query->getString('category'));
        $maxPrice = filter_var($request->query->get('max_price'), \FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
        $maxDuration = filter_var($request->query->get('max_duration'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 5, 'max_range' => 480]]);

        $filters = [
            'category' => $category,
            'max_price' => false === $maxPrice ? null : $maxPrice,
            'max_duration' => false === $maxDuration ? null : $maxDuration,
        ];

        return $this->render('catalog/index.html.twig', [
            'services' => $serviceRepository->findActiveFiltered(
                $filters['category'],
                null === $filters['max_price'] ? null : (string) $filters['max_price'],
                $filters['max_duration'],
            ),
            'categories' => ServiceCategory::cases(),
            'filters' => $filters,
        ]);
    }

    #[Route('/services/{id}', name: 'catalog_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Service $service): Response
    {
        // Un service désactivé n'est pas visible côté client
        if (!$service->isActive()) {
            throw $this->createNotFoundException();
        }

        return $this->render('catalog/show.html.twig', ['service' => $service]);
    }
}
