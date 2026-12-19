<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessFedaPayWebhook;
use App\Models\WebhookEvent;
use App\Services\FedaPay\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Reçoit les notifications FedaPay. Ne fait que le strict nécessaire, vite :
 * - vérifie la signature sur le corps brut ;
 * - enregistre l'événement une seule fois (contrainte unique : un renvoi FedaPay est ignoré) ;
 * - confie le traitement à un job en file d'attente, puis répond 200.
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
            $record = WebhookEvent::create([
                'provider' => 'fedapay',
                'event_id' => $eventId,
                'name' => $event['name'],
                'payload' => $event,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Événement déjà reçu']);
        }

        ProcessFedaPayWebhook::dispatch($record->id);

        return response()->json(['message' => 'OK']);
    }
}
