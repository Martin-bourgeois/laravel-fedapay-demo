<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\WebhookEvent;
use App\Services\FedaPay\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reçoit les notifications FedaPay (transaction.approved, transaction.declined…).
 * - signature vérifiée sur le corps brut
 * - idempotent : un événement déjà traité est ignoré (FedaPay peut renvoyer le même événement)
 * - répond 200 rapidement pour éviter les renvois inutiles
 */
class FedaPayWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookSignature $signature): JsonResponse
    {
        $payload = $request->getContent();

        if (! $signature->isValid($payload, $request->header(WebhookSignature::HEADER))) {
            Log::warning('Webhook FedaPay rejeté : signature invalide', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Signature invalide'], 400);
        }

        $event = json_decode($payload, true);
        if (! is_array($event) || empty($event['name'])) {
            return response()->json(['message' => 'Événement illisible'], 400);
        }

        $eventId = (string) ($event['id'] ?? hash('sha256', $payload));

        try {
            DB::transaction(function () use ($event, $eventId) {
                $record = WebhookEvent::create([
                    'provider' => 'fedapay',
                    'event_id' => $eventId,
                    'name' => $event['name'],
                    'payload' => $event,
                ]);

                $this->handle($event);

                $record->update(['processed_at' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Événement déjà traité']);
        }

        return response()->json(['message' => 'OK']);
    }

    /** @param  array<string, mixed>  $event */
    private function handle(array $event): void
    {
        if (! str_starts_with($event['name'], 'transaction.')) {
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
