<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\WebhookEvent;
use App\Services\FedaPay\WebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FedaPayWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'wh_sandbox_secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['fedapay.webhook_secret' => self::SECRET, 'fedapay.webhook_tolerance' => 300]);
    }

    private function sendWebhook(array $event, ?string $secret = self::SECRET, ?int $timestamp = null)
    {
        $body = json_encode($event);
        $timestamp ??= time();
        $signature = WebhookSignature::sign($body, $timestamp, $secret);

        return $this->call(
            'POST',
            '/api/webhooks/fedapay',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_FEDAPAY_SIGNATURE' => "t={$timestamp},s={$signature}",
            ],
            content: $body,
        );
    }

    private function event(string $name, string $transactionId, string $status, string $id = 'evt_1'): array
    {
        return ['id' => $id, 'name' => $name, 'entity' => ['id' => $transactionId, 'status' => $status]];
    }

    public function test_an_approved_transaction_marks_the_order_as_paid(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '1001']);

        $this->sendWebhook($this->event('transaction.approved', '1001', 'approved'))->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_a_declined_transaction_marks_the_order_as_failed(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '1002']);

        $this->sendWebhook($this->event('transaction.declined', '1002', 'declined'))->assertOk();

        $this->assertSame(OrderStatus::Failed, $order->fresh()->status);
    }

    public function test_an_invalid_signature_is_rejected(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '1003']);

        $this->sendWebhook($this->event('transaction.approved', '1003', 'approved'), secret: 'mauvais_secret')
            ->assertStatus(400);

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_an_old_signature_is_rejected_to_prevent_replay(): void
    {
        Order::factory()->create(['fedapay_transaction_id' => '1004']);

        $this->sendWebhook($this->event('transaction.approved', '1004', 'approved'), timestamp: time() - 3600)
            ->assertStatus(400);
    }

    public function test_the_same_event_is_processed_only_once(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '1005']);
        $event = $this->event('transaction.approved', '1005', 'approved', 'evt_dup');

        $this->sendWebhook($event)->assertOk();
        $this->sendWebhook($event)->assertOk()->assertJsonPath('message', 'Événement déjà traité');

        $this->assertSame(1, WebhookEvent::where('event_id', 'evt_dup')->count());
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_a_late_pending_event_does_not_undo_a_payment(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '1006']);

        $this->sendWebhook($this->event('transaction.approved', '1006', 'approved', 'evt_a'))->assertOk();
        $this->sendWebhook($this->event('transaction.created', '1006', 'pending', 'evt_b'))->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }
}
