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

    /** @return list<self> */
    public static function activeStatuses(): array
    {
        return [self::Pending, self::Confirmed];
    }
}
