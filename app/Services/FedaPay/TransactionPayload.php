<?php

namespace App\Services\FedaPay;

use App\Models\Order;

/**
 * Traduit une commande en corps de requête FedaPay. Séparé du client HTTP : la règle de
 * traduction se teste sans réseau, et le client ne change pas quand le format évolue.
 */
final class TransactionPayload
{
    /** @return array<string, mixed> */
    public static function fromOrder(Order $order, string $callbackUrl, string $phoneCountry): array
    {
        return [
            'description' => $order->description ?? "Commande {$order->reference}",
            'amount' => $order->amount,
            'currency' => ['iso' => $order->currency],
            'callback_url' => $callbackUrl,
            'merchant_reference' => $order->reference,
            'customer' => array_filter([
                'firstname' => $order->customer_firstname,
                'lastname' => $order->customer_lastname,
                'email' => $order->customer_email,
                'phone_number' => $order->customer_phone ? [
                    'number' => $order->customer_phone,
                    'country' => $phoneCountry,
                ] : null,
            ]),
        ];
    }
}
