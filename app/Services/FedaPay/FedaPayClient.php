<?php

namespace App\Services\FedaPay;

use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Client minimal de l'API REST FedaPay, basé sur le client HTTP de Laravel
 * (pas de SDK : dépendances réduites et appels faciles à simuler dans les tests).
 *
 * Documentation : https://docs.fedapay.com
 */
class FedaPayClient
{
    public function __construct(
        private readonly string $secretKey,
        private readonly string $baseUrl,
        private readonly int $timeout = 15,
    ) {}

    public static function fromConfig(): self
    {
        $environment = config('fedapay.environment', 'sandbox');
        $baseUrl = config("fedapay.base_urls.$environment");

        if (! $baseUrl) {
            throw new FedaPayException("Environnement FedaPay inconnu : $environment");
        }

        return new self(
            (string) config('fedapay.secret_key'),
            $baseUrl,
            (int) config('fedapay.timeout', 15),
        );
    }

    /**
     * Crée une transaction pour la commande et renvoie ses données (id, status…).
     *
     * @return array<string, mixed>
     */
    public function createTransaction(Order $order, string $callbackUrl): array
    {
        $payload = [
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
                    'country' => 'bj',
                ] : null,
            ]),
        ];

        return $this->unwrap($this->send('post', '/transactions', $payload));
    }

    /**
     * Génère le lien de paiement hébergé par FedaPay.
     *
     * @return array{token: string, url: string}
     */
    public function generateToken(int|string $transactionId): array
    {
        $data = $this->send('post', "/transactions/{$transactionId}/token")->json();

        if (empty($data['url'])) {
            throw new FedaPayException('Réponse FedaPay inattendue : lien de paiement absent');
        }

        return ['token' => (string) ($data['token'] ?? ''), 'url' => (string) $data['url']];
    }

    /**
     * Relit une transaction depuis FedaPay (source de vérité pour le statut).
     *
     * @return array<string, mixed>
     */
    public function retrieveTransaction(int|string $transactionId): array
    {
        return $this->unwrap($this->send('get', "/transactions/{$transactionId}"));
    }

    private function http(): PendingRequest
    {
        if ($this->secretKey === '') {
            throw new FedaPayException('FEDAPAY_SECRET_KEY n’est pas configurée');
        }

        return Http::baseUrl($this->baseUrl)
            ->withToken($this->secretKey)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false);
    }

    /** @param  array<string, mixed>  $payload */
    private function send(string $method, string $uri, array $payload = []): Response
    {
        try {
            return $this->http()->{$method}($uri, $payload)->throw();
        } catch (RequestException $e) {
            $message = $e->response->json('message') ?? $e->getMessage();
            throw new FedaPayException("Erreur FedaPay ({$e->response->status()}) : {$message}", previous: $e);
        }
    }

    /**
     * L'API encapsule les objets sous une clé du type "v1/transaction".
     *
     * @return array<string, mixed>
     */
    private function unwrap(Response $response): array
    {
        $data = $response->json() ?? [];
        $transaction = $data['v1/transaction'] ?? $data['transaction'] ?? $data;

        if (! isset($transaction['id'])) {
            throw new FedaPayException('Réponse FedaPay inattendue : transaction sans identifiant');
        }

        return $transaction;
    }
}
