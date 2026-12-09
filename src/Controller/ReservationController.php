<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use App\Repository\ServiceRepository;
use App\Security\Voter\ReservationVoter;
use App\Service\BookingException;
use App\Service\BookingManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace client : ses réservations.
 * /compte est réservé à ROLE_USER (access_control) ; chaque réservation est
 * en plus protégée par le ReservationVoter (on ne voit que les siennes).
 */
#[Route('/compte/reservations')]
#[IsGranted('ROLE_USER')]
final class ReservationController extends AbstractController
{
    public function __construct(
        private readonly BookingManager $bookingManager,
    ) {
    }

    #[Route('', name: 'reservation_index', methods: ['GET'])]
    public function index(ReservationRepository $reservationRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // On ne charge QUE les réservations du client connecté
        return $this->render('reservation/index.html.twig', [
            'reservations' => $reservationRepository->findForClient($user),
        ]);
    }

    /**
     * Étape 1 (GET) : choix du service et du jour -> affichage des créneaux libres.
     * Étape 2 (POST) : choix du créneau -> réservation.
     */
    #[Route('/new', name: 'reservation_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ServiceRepository $serviceRepository): Response
    {
        $source = $request->isMethod('POST') ? $request->request : $request->query;

        $serviceId = filter_var($source->get('service'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $service = false !== $serviceId ? $serviceRepository->find($serviceId) : null;
        if (null !== $service && !$service->isActive()) {
            $service = null;
        }
        $day = $this->parseDate($source->getString('date'));

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('book-reservation', $request->request->getString('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');

                return $this->redirectToRoute('reservation_new', [], Response::HTTP_SEE_OTHER);
            }

            $startAt = null !== $day ? $this->parseTime($day, $request->request->getString('time')) : null;
            if (null === $service || null === $startAt) {
                $this->addFlash('danger', 'Veuillez choisir un service, un jour et un créneau.');

                return $this->redirectToRoute('reservation_new', [], Response::HTTP_SEE_OTHER);
            }

            /** @var User $user */
            $user = $this->getUser();
            try {
                $this->bookingManager->book($user, $service, $startAt, $request->request->getString('note'));
            } catch (BookingException $e) {
                $this->addFlash('danger', $e->getMessage());

                return $this->redirectToRoute('reservation_new', [
                    'service' => $service->getId(),
                    'date' => $day->format('Y-m-d'),
                ], Response::HTTP_SEE_OTHER);
            }

            $this->addFlash('success', 'Réservation enregistrée ! Elle est en attente de confirmation par le salon.');

            return $this->redirectToRoute('reservation_index', [], Response::HTTP_SEE_OTHER);
        }

        [$minDay, $maxDay] = $this->bookingManager->getBookableRange();

        return $this->render('reservation/new.html.twig', [
            'services' => $serviceRepository->findActiveFiltered(null, null, null),
            'selected_service' => $service,
            'selected_day' => $day,
            'is_open_day' => null !== $day && $this->bookingManager->isOpenDay($day),
            'slots' => null !== $service && null !== $day ? $this->bookingManager->getAvailableSlots($service, $day) : [],
            'min_day' => $minDay,
            'max_day' => $maxDay,
        ]);
    }

    #[Route('/{id}', name: 'reservation_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(ReservationVoter::VIEW, subject: 'reservation')]
    public function show(Reservation $reservation): Response
    {
        return $this->render('reservation/show.html.twig', [
            'reservation' => $reservation,
        ]);
    }

    #[Route('/{id}/cancel', name: 'reservation_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(ReservationVoter::CANCEL, subject: 'reservation', message: "Vous ne pouvez pas annuler cette réservation.")]
    public function cancel(Request $request, Reservation $reservation, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('cancel-reservation-'.$reservation->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, annulation refusée.');

            return $this->redirectToRoute('reservation_index', [], Response::HTTP_SEE_OTHER);
        }

        $reservation->setStatus(ReservationStatus::Cancelled);
        $entityManager->flush();

        $this->addFlash('success', 'Votre réservation a été annulée.');

        return $this->redirectToRoute('reservation_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Accepte uniquement une vraie date au format AAAA-MM-JJ. */
    private function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** Accepte uniquement une heure HH:MM valide. */
    private function parseTime(\DateTimeImmutable $day, string $value): ?\DateTimeImmutable
    {
        if (1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $m)) {
            return null;
        }

        return $day->setTime((int) $m[1], (int) $m[2]);
    }
}
