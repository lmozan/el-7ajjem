<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion des réservations par l'admin : liste filtrable + confirmer / annuler / terminer.
 */
#[Route('/admin/reservations')]
#[IsGranted('ROLE_ADMIN')]
final class ReservationController extends AbstractController
{
    #[Route('', name: 'admin_reservation_index', methods: ['GET'])]
    public function index(Request $request, ReservationRepository $reservationRepository): Response
    {
        $status = ReservationStatus::tryFrom($request->query->getString('status'));
        $period = $request->query->getString('period', 'upcoming');

        $today = new \DateTimeImmutable('today');
        [$from, $to] = match ($period) {
            'today' => [$today, $today->modify('+1 day')],
            'upcoming' => [new \DateTimeImmutable(), null],
            'past' => [null, new \DateTimeImmutable()],
            default => [null, null], // "all" ou valeur inconnue
        };

        return $this->render('admin/reservation/index.html.twig', [
            'reservations' => $reservationRepository->findForAdmin($status, $from, $to),
            'statuses' => ReservationStatus::cases(),
            'filters' => ['status' => $status, 'period' => \in_array($period, ['today', 'upcoming', 'past', 'all'], true) ? $period : 'all'],
        ]);
    }

    #[Route('/{id}/status', name: 'admin_reservation_status', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function changeStatus(Request $request, Reservation $reservation, EntityManagerInterface $entityManager): Response
    {
        $redirect = $this->redirectToRoute('admin_reservation_index', $this->safeReturnQuery($request), Response::HTTP_SEE_OTHER);

        // Jeton CSRF propre à CETTE réservation
        if (!$this->isCsrfTokenValid('reservation-status-'.$reservation->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, action annulée.');

            return $redirect;
        }

        $target = ReservationStatus::tryFrom($request->getPayload()->getString('status'));
        if (null === $target || !$reservation->getStatus()->canTransitionTo($target)) {
            $this->addFlash('danger', 'Changement de statut non autorisé.');

            return $redirect;
        }

        // "Terminée" = prestation réalisée : impossible avant l'heure du rendez-vous
        if (ReservationStatus::Completed === $target && $reservation->getStartAt() > new \DateTimeImmutable()) {
            $this->addFlash('danger', 'Une réservation ne peut être marquée terminée qu\'après son heure de début.');

            return $redirect;
        }

        $reservation->setStatus($target);
        $entityManager->flush();

        $this->addFlash('success', sprintf(
            'Réservation de %s du %s : %s.',
            $reservation->getClient()?->getFullName(),
            $reservation->getStartAt()->format('d/m/Y H:i'),
            mb_strtolower($target->label()),
        ));

        return $redirect;
    }

    /** On ne renvoie vers la liste qu'avec des filtres connus (pas de redirection arbitraire). */
    private function safeReturnQuery(Request $request): array
    {
        $query = [];
        $status = ReservationStatus::tryFrom($request->getPayload()->getString('return_status'));
        if (null !== $status) {
            $query['status'] = $status->value;
        }
        $period = $request->getPayload()->getString('return_period');
        if (\in_array($period, ['today', 'upcoming', 'past', 'all'], true)) {
            $query['period'] = $period;
        }

        return $query;
    }
}
