<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Services\FedaPay\FedaPayClient;
use App\Services\FedaPay\WebhookSignature;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn () => FedaPayClient::fromConfig());

        $this->app->bind(WebhookSignature::class, fn () => new WebhookSignature(
            (string) config('fedapay.webhook_secret'),
            (int) config('fedapay.webhook_tolerance', 300),
        ));
    }

    public function boot(): void
    {
        //
    }
}
