<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\FedaPay\WebhookEventHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Traite un événement FedaPay reçu, en arrière-plan, avec nouvelles tentatives.
 *
 * Idempotent : un événement déjà traité (processed_at renseigné) est ignoré, même si le job
 * est exécuté deux fois. Le verrou sur la ligne d'événement empêche deux traitements simultanés.
 */
class ProcessFedaPayWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** Délais entre les tentatives, en secondes */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $webhookEventId) {}

    public function handle(WebhookEventHandler $handler): void
    {
        try {
            DB::transaction(function () use ($handler) {
                $record = WebhookEvent::query()->lockForUpdate()->findOrFail($this->webhookEventId);
                if ($record->processed_at !== null) {
                    return;
                }

                $handler->apply($record->payload);

                $record->update([
                    'processed_at' => now(),
                    'attempts' => $this->attempts(),
                    'last_error' => null,
                ]);
            });
        } catch (Throwable $error) {
            $this->recordError($error);
            throw $error;
        }
    }

    /** Appelé quand toutes les tentatives ont échoué : l'événement reste visible dans le journal */
    public function failed(Throwable $error): void
    {
        $this->recordError($error);
    }

    private function recordError(Throwable $error): void
    {
        WebhookEvent::query()->whereKey($this->webhookEventId)->update([
            'attempts' => $this->attempts(),
            'last_error' => Str::limit($error->getMessage(), 500),
        ]);
    }
}
