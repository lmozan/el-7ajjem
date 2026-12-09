<?php

namespace App\Security\Voter;

use App\Entity\Reservation;
use App\Entity\User;
use App\Service\BookingManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Décide qui a le droit de VOIR ou d'ANNULER une réservation.
 * Empêche un client de consulter/annuler la réservation d'un autre
 * en changeant simplement l'id dans l'URL (faille "IDOR").
 *
 * @extends Voter<string, Reservation>
 */
final class ReservationVoter extends Voter
{
    public const VIEW = 'RESERVATION_VIEW';
    public const CANCEL = 'RESERVATION_CANCEL';

    public function __construct(
        private readonly Security $security,
        private readonly BookingManager $bookingManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::CANCEL], true) && $subject instanceof Reservation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Reservation $reservation */
        $reservation = $subject;
        $isOwner = $reservation->getClient()?->getId() === $user->getId();

        return match ($attribute) {
            self::VIEW => $isOwner || $this->security->isGranted('ROLE_ADMIN'),
            // L'admin gère les annulations depuis son espace ; ici : le client, sur SA réservation, assez tôt
            self::CANCEL => $isOwner && $this->bookingManager->canBeCancelledByClient($reservation),
            default => false,
        };
    }
}
