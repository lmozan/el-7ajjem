<?php

namespace App\Controller\Admin;

use App\Service\DashboardStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function index(DashboardStats $stats): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'kpis' => $stats->getKpis(),
            'per_day' => $stats->getReservationsPerDay(),
            'monthly' => $stats->getMonthly(),
            'top_services' => $stats->getTopServices(),
        ]);
    }
}
