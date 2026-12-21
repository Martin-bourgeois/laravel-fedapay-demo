<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://sandbox-api.fedapay.com/v1';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'fedapay.secret_key' => 'sk_sandbox_test',
            'fedapay.environment' => 'sandbox',
        ]);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'description' => 'Sac de maïs 50 kg',
            'amount' => 15000,
            'customer_firstname' => 'Aïcha',
            'customer_lastname' => 'Dossou',
            'customer_email' => 'aicha@example.com',
            'customer_phone' => '0197000000',
        ], $overrides);
    }

    public function test_it_creates_an_order_and_returns_the_fedapay_payment_link(): void
    {
        Http::fake([
            self::API.'/transactions' => Http::response(['v1/transaction' => ['id' => 4321, 'status' => 'pending']]),
            self::API.'/transactions/4321/token' => Http::response(['token' => 'tok_abc', 'url' => 'https://process.fedapay.com/tok_abc']),
        ]);

        $response = $this->postJson('/api/orders', $this->validPayload());

        $response->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('amount', 15000)
            ->assertJsonPath('currency', 'XOF')
            ->assertJsonPath('payment_url', 'https://process.fedapay.com/tok_abc');

        $this->assertDatabaseHas('orders', ['fedapay_transaction_id' => '4321', 'amount' => 15000]);

        Http::assertSent(function (Request $request) {
            return $request->url() === self::API.'/transactions'
                && $request->hasHeader('Authorization', 'Bearer sk_sandbox_test')
                && $request['amount'] === 15000
                && $request['currency'] === ['iso' => 'XOF']
                && $request['customer']['phone_number'] === ['number' => '0197000000', 'country' => 'bj']
                && str_ends_with($request['callback_url'], '/payment/callback');
        });
    }

    public function test_the_customer_phone_country_comes_from_configuration(): void
    {
        config(['fedapay.phone_country' => 'ci']);
        Http::fake([
            self::API.'/transactions' => Http::response(['v1/transaction' => ['id' => 777, 'status' => 'pending']]),
            self::API.'/transactions/777/token' => Http::response(['token' => 'tok_ci', 'url' => 'https://process.fedapay.com/tok_ci']),
        ]);

        $this->postJson('/api/orders', $this->validPayload())->assertCreated();

        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/transactions'
            && $request['customer']['phone_number'] === ['number' => '0197000000', 'country' => 'ci']);
    }

    public function test_it_validates_the_order(): void
    {
        Http::fake();

        $this->postJson('/api/orders', $this->validPayload(['amount' => 50, 'customer_email' => 'pas-un-email']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'customer_email']);

        $this->postJson('/api/orders', $this->validPayload(['amount' => 1000.5]))
            ->assertJsonValidationErrors(['amount']);

        Http::assertNothingSent();
    }

    public function test_it_returns_502_when_fedapay_is_unavailable(): void
    {
        Http::fake([self::API.'/*' => Http::response(['message' => 'Service indisponible'], 503)]);

        $this->postJson('/api/orders', $this->validPayload())
            ->assertStatus(502)
            ->assertJsonStructure(['message', 'reference']);

        $this->assertSame(OrderStatus::Pending, Order::first()->status);
    }

    public function test_the_callback_reads_the_real_status_from_fedapay(): void
    {
        $order = Order::factory()->create(['fedapay_transaction_id' => '777', 'amount' => 2500]);

        Http::fake([
            self::API.'/transactions/777' => Http::response(['v1/transaction' => ['id' => 777, 'status' => 'approved']]),
        ]);

        // Le statut dans l'URL est ignoré : seul celui renvoyé par l'API compte
        $this->get('/payment/callback?id=777&status=declined')
            ->assertOk()
            ->assertSee('Paiement réussi');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_the_callback_returns_404_for_an_unknown_transaction(): void
    {
        Http::fake();
        $this->get('/payment/callback?id=999')->assertNotFound();
    }

    public function test_an_order_can_be_read_by_its_reference(): void
    {
        $order = Order::factory()->create();

        $this->getJson("/api/orders/{$order->reference}")
            ->assertOk()
            ->assertJsonPath('reference', $order->reference)
            ->assertJsonPath('status', 'pending');
    }
}
