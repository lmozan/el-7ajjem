<?php

namespace App\Enum;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Confirmed => 'Confirmée',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }

    /** Couleur du badge Bootstrap. */
    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'success',
            self::Completed => 'secondary',
            self::Cancelled => 'danger',
        };
    }

    /** Une réservation "active" bloque son créneau horaire. */
    public function isActive(): bool
    {
        return self::Pending === $this || self::Confirmed === $this;
    }

    /**
     * Changements de statut autorisés (côté admin) :
     * en attente -> confirmée / annulée ; confirmée -> terminée / annulée ;
     * terminée et annulée sont définitifs.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return \in_array($target, $this->allowedTransitions(), true);
    }

    /** Libellé du bouton d'action qui mène à ce statut. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Pending => 'Remettre en attente',
            self::Confirmed => 'Confirmer',
            self::Completed => 'Marquer terminée',
            self::Cancelled => 'Annuler',
        };
    }

    /** @return list<self> */
    public static function activeStatuses(): array
    {
        return [self::Pending, self::Confirmed];
    }
}
