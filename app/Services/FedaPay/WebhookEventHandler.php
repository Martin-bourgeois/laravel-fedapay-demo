<?php

namespace App\Services\FedaPay;

use App\Models\Order;
use Illuminate\Support\Facades\Log;

/**
 * Applique un événement FedaPay aux commandes. Ne sait rien de la file d'attente ni du HTTP :
 * il reçoit un événement décodé et modifie la commande correspondante.
 */
class WebhookEventHandler
{
    /** @param  array<string, mixed>  $event */
    public function apply(array $event): void
    {
        if (! str_starts_with((string) $event['name'], 'transaction.')) {
            return; // autres événements (customer.created…) : ignorés dans cette démo
        }

        $transaction = $event['entity'] ?? [];
        $order = Order::where('fedapay_transaction_id', (string) ($transaction['id'] ?? ''))
            ->lockForUpdate()
            ->first();

        if (! $order) {
            Log::notice('Webhook FedaPay pour une transaction inconnue', ['id' => $transaction['id'] ?? null]);

            return;
        }

        $order->applyFedaPayStatus((string) ($transaction['status'] ?? 'pending'));
    }
}
