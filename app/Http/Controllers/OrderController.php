<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use App\Services\FedaPay\FedaPayClient;
use App\Services\FedaPay\FedaPayException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    /**
     * Crée la commande, la transaction FedaPay correspondante et renvoie le lien de paiement.
     */
    public function store(StoreOrderRequest $request, FedaPayClient $fedapay): JsonResponse
    {
        $order = Order::create($request->validated());

        try {
            $transaction = $fedapay->createTransaction($order, route('payment.callback'));
            $token = $fedapay->generateToken($transaction['id']);
        } catch (FedaPayException $e) {
            Log::error('Création du paiement FedaPay impossible', [
                'order' => $order->reference,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Le service de paiement est indisponible, merci de réessayer.',
                'reference' => $order->reference,
            ], 502);
        }

        $order->update([
            'fedapay_transaction_id' => (string) $transaction['id'],
            'payment_url' => $token['url'],
        ]);

        return response()->json($this->present($order), 201);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json($this->present($order));
    }

    /** @return array<string, mixed> */
    private function present(Order $order): array
    {
        return [
            'reference' => $order->reference,
            'amount' => $order->amount,
            'currency' => $order->currency,
            'status' => $order->status->value,
            'payment_url' => $order->payment_url,
            'paid_at' => $order->paid_at?->toIso8601String(),
        ];
    }
}
