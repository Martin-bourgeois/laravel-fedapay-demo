<?php

namespace App\Console\Commands;

use App\Models\WebhookEvent;
use Illuminate\Console\Command;

/** Liste les événements FedaPay qui n'ont pas pu être traités (aucune tentative n'a abouti) */
class ListFailedWebhooks extends Command
{
    protected $signature = 'webhooks:failed';

    protected $description = 'Affiche les webhooks FedaPay non traités';

    public function handle(): int
    {
        $failed = WebhookEvent::query()
            ->whereNull('processed_at')
            ->whereNotNull('last_error')
            ->orderBy('created_at')
            ->get(['event_id', 'name', 'attempts', 'last_error', 'created_at']);

        if ($failed->isEmpty()) {
            $this->info('Aucun webhook en échec.');

            return self::SUCCESS;
        }

        $this->table(
            ['Événement', 'Nom', 'Tentatives', 'Dernière erreur', 'Reçu le'],
            $failed->map(fn (WebhookEvent $e) => [
                $e->event_id, $e->name, $e->attempts, $e->last_error, $e->created_at?->toDateTimeString(),
            ]),
        );

        return self::FAILURE;
    }
}
