<?php

namespace App\Services\FedaPay;

/**
 * Vérifie l'en-tête X-FEDAPAY-SIGNATURE, au format "t=<horodatage>,s=<signature>".
 * La signature est un HMAC-SHA256 de "<horodatage>.<corps brut>" avec le secret du webhook.
 */
class WebhookSignature
{
    public const HEADER = 'X-FEDAPAY-SIGNATURE';

    public function __construct(
        private readonly string $secret,
        private readonly int $tolerance = 300,
    ) {
    }

    public function isValid(string $payload, ?string $header, ?int $now = null): bool
    {
        if ($this->secret === '' || ! $header) {
            return false;
        }

        $parts = $this->parse($header);
        if (! isset($parts['t']) || empty($parts['s'])) {
            return false;
        }

        $timestamp = (int) $parts['t'];
        if (abs(($now ?? time()) - $timestamp) > $this->tolerance) {
            return false; // protège contre le rejeu d'anciens webhooks
        }

        $expected = self::sign($payload, $timestamp, $this->secret);

        foreach ($parts['s'] as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public static function sign(string $payload, int $timestamp, string $secret): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
    }

    /** @return array{t?: string, s?: list<string>} */
    private function parse(string $header): array
    {
        $result = [];
        foreach (explode(',', $header) as $item) {
            [$key, $value] = array_pad(explode('=', trim($item), 2), 2, null);
            if ($key === 't') {
                $result['t'] = $value;
            } elseif ($key === 's' && $value) {
                $result['s'][] = $value;
            }
        }

        return $result;
    }
}
