<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Canceled = 'canceled';
    case Refunded = 'refunded';

    /** Correspondance entre le statut d'une transaction FedaPay et le statut de la commande */
    public static function fromFedaPay(string $status): self
    {
        return match ($status) {
            'approved', 'transferred' => self::Paid,
            'declined' => self::Failed,
            'canceled' => self::Canceled,
            'refunded' => self::Refunded,
            default => self::Pending,
        };
    }

    /** Une commande payée ou remboursée ne doit plus changer d'état via un événement en retard */
    public function isFinal(): bool
    {
        return in_array($this, [self::Paid, self::Refunded], true);
    }
}
