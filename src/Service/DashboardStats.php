<?php

namespace App\Service;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;

/**
 * Calcule les chiffres du tableau de bord admin.
 * Les données viennent des repositories (QueryBuilder + paramètres liés) ;
 * le regroupement par jour/mois est fait en PHP (volume d'un salon = faible).
 */
final class DashboardStats
{
    private const MONTHS_FR = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    public function __construct(
        private readonly ReservationRepository $reservationRepository,
        private readonly UserRepository $userRepository,
    ) {
    }

    /** Indicateurs principaux (tuiles en haut du tableau de bord). */
    public function getKpis(): array
    {
        $today = new \DateTimeImmutable('today');
        $monthStart = new \DateTimeImmutable('first day of this month 00:00');

        return [
            'today' => $this->reservationRepository->countActiveBetween($today, $today->modify('+1 day')),
            'pending' => $this->reservationRepository->countUpcomingByStatus(ReservationStatus::Pending),
            'revenue_month' => $this->reservationRepository->revenue($monthStart, $monthStart->modify('+1 month')),
            'revenue_total' => $this->reservationRepository->revenue(),
            'clients' => $this->userRepository->countClients(),
        ];
    }

    /**
     * Réservations (non annulées) par jour : les $pastDays derniers jours + les $nextDays prochains.
     *
     * @return list<array{label: string, date: \DateTimeImmutable, value: int, is_today: bool}>
     */
    public function getReservationsPerDay(int $pastDays = 23, int $nextDays = 7): array
    {
        $today = new \DateTimeImmutable('today');
        $from = $today->modify(sprintf('-%d days', $pastDays - 1));
        $to = $today->modify(sprintf('+%d days', $nextDays + 1));

        $counts = [];
        foreach ($this->reservationRepository->findNotCancelledBetween($from, $to) as $reservation) {
            $key = $reservation->getStartAt()->format('Y-m-d');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $days = [];
        for ($day = $from; $day < $to; $day = $day->modify('+1 day')) {
            $days[] = [
                'label' => $day->format('d/m'),
                'date' => $day,
                'value' => $counts[$day->format('Y-m-d')] ?? 0,
                'is_today' => $day == $today,
                'is_future' => $day > $today,
            ];
        }

        return $days;
    }

    /**
     * Par mois sur les 12 derniers mois : nombre de réservations et chiffre d'affaires (terminées).
     *
     * @return list<array{label: string, count: int, revenue: float}>
     */
    public function getMonthly(int $months = 12): array
    {
        $current = new \DateTimeImmutable('first day of this month 00:00');
        $from = $current->modify(sprintf('-%d months', $months - 1));
        $to = $current->modify('+1 month');

        $data = [];
        foreach ($this->reservationRepository->findNotCancelledBetween($from, $to) as $reservation) {
            $key = $reservation->getStartAt()->format('Y-m');
            $data[$key]['count'] = ($data[$key]['count'] ?? 0) + 1;
            if (ReservationStatus::Completed === $reservation->getStatus()) {
                $data[$key]['revenue'] = ($data[$key]['revenue'] ?? 0) + (float) $reservation->getPrice();
            }
        }

        $result = [];
        for ($month = $from; $month < $to; $month = $month->modify('+1 month')) {
            $key = $month->format('Y-m');
            $result[] = [
                'label' => self::MONTHS_FR[(int) $month->format('n') - 1].' '.$month->format('y'),
                'count' => $data[$key]['count'] ?? 0,
                'revenue' => $data[$key]['revenue'] ?? 0.0,
            ];
        }

        return $result;
    }

    public function getTopServices(int $limit = 5): array
    {
        return $this->reservationRepository->topServices($limit);
    }
}
