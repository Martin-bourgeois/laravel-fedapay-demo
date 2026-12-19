<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\ProcessFedaPayWebhook;
use App\Models\Order;
use App\Models\WebhookEvent;
use App\Services\FedaPay\WebhookEventHandler;
use App\Services\FedaPay\WebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Traitement des webhooks en file d'attente : réponse rapide, idempotence, nouvelles tentatives */
class FedaPayWebhookQueueTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'wh_sandbox_secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['fedapay.webhook_secret' => self::SECRET, 'fedapay.webhook_tolerance' => 300]);
    }

    private function sendWebhook(array $event)
    {
        $body = json_encode($event);
        $timestamp = time();
        $signature = WebhookSignature::sign($body, $timestamp, self::SECRET);

        return $this->call(
            'POST',
            '/api/webhooks/fedapay',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FEDAPAY_SIGNATURE' => "t={$timestamp},s={$signature}"],
            content: $body,
        );
    }

    private function approved(string $transactionId, string $eventId = 'evt_1'): array
    {
        return ['id' => $eventId, 'name' => 'transaction.approved', 'entity' => ['id' => $transactionId, 'status' => 'approved']];
    }

    public function test_the_webhook_is_answered_and_queued_without_touching_the_order(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['fedapay_transaction_id' => '2001']);

        $this->sendWebhook($this->approved('2001'))->assertOk();

        Queue::assertPushed(ProcessFedaPayWebhook::class, 1);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertDatabaseHas('webhook_events', ['event_id' => 'evt_1', 'processed_at' => null]);
    }

    public function test_a_redelivered_event_is_recorded_and_queued_only_once(): void
    {
        Queue::fake();
        Order::factory()->create(['fedapay_transaction_id' => '2002']);

        $this->sendWebhook($this->approved('2002'))->assertOk();
        $this->sendWebhook($this->approved('2002'))->assertOk()->assertJson(['message' => 'Événement déjà reçu']);

        $this->assertDatabaseCount('webhook_events', 1);
        Queue::assertPushed(ProcessFedaPayWebhook::class, 1);
    }

    public function test_running_the_job_twice_applies_the_event_once(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '2003']);
        $record = WebhookEvent::create([
            'provider' => 'fedapay', 'event_id' => 'evt_3', 'name' => 'transaction.approved',
            'payload' => $this->approved('2003', 'evt_3'),
        ]);

        (new ProcessFedaPayWebhook($record->id))->handle(app(WebhookEventHandler::class));
        $paidAt = $order->fresh()->paid_at;
        (new ProcessFedaPayWebhook($record->id))->handle(app(WebhookEventHandler::class));

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertEquals($paidAt, $order->fresh()->paid_at, 'le second passage ne doit rien modifier');
        $this->assertNotNull($record->fresh()->processed_at);
    }

    public function test_a_failing_attempt_is_kept_in_the_record_and_retried(): void
    {
        Order::factory()->create(['fedapay_transaction_id' => '2004']);
        $record = WebhookEvent::create([
            'provider' => 'fedapay', 'event_id' => 'evt_4', 'name' => 'transaction.approved',
            'payload' => $this->approved('2004', 'evt_4'),
        ]);
        $broken = new class extends WebhookEventHandler
        {
            public function apply(array $event): void
            {
                throw new RuntimeException('FedaPay indisponible');
            }
        };

        $job = new ProcessFedaPayWebhook($record->id);
        try {
            $job->handle($broken);
            $this->fail('le job doit relancer l’erreur pour que la file réessaie');
        } catch (RuntimeException $e) {
            $this->assertSame('FedaPay indisponible', $e->getMessage());
        }

        $fresh = $record->fresh();
        $this->assertNull($fresh->processed_at);
        $this->assertSame('FedaPay indisponible', $fresh->last_error);
        $this->assertSame(ProcessFedaPayWebhook::class, $job::class);
        $this->assertSame(5, $job->tries);
    }

    public function test_the_failure_listing_command_shows_events_that_never_succeeded(): void
    {
        WebhookEvent::create([
            'provider' => 'fedapay', 'event_id' => 'evt_bloque', 'name' => 'transaction.approved',
            'payload' => [], 'attempts' => 5, 'last_error' => 'FedaPay indisponible',
        ]);

        $this->artisan('webhooks:failed')
            ->expectsOutputToContain('evt_bloque')
            ->assertExitCode(1);
    }
}
