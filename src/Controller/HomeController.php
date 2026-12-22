<?php

namespace App\Controller;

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
        $services = \array_slice($serviceRepository->findActiveFiltered(null, null, null), 0, self::FEATURED_SERVICES);

        return $this->render('home/index.html.twig', [
            'services' => $services,
            'opening_time' => BookingManager::OPENING_TIME,
            'closing_time' => BookingManager::CLOSING_TIME,
            'cancel_limit_hours' => BookingManager::CANCEL_LIMIT_HOURS,
        ]);
    }
}
