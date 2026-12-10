<?php

namespace Tests\Unit;

use App\Services\FedaPay\WebhookSignature;
use PHPUnit\Framework\TestCase;

class WebhookSignatureTest extends TestCase
{
    public function test_it_accepts_a_valid_signature(): void
    {
        $now = 1_800_000_000;
        $payload = '{"name":"transaction.approved"}';
        $header = 't='.$now.',s='.WebhookSignature::sign($payload, $now, 'secret');

        $this->assertTrue((new WebhookSignature('secret'))->isValid($payload, $header, $now));
    }

    public function test_it_rejects_a_modified_payload(): void
    {
        $now = 1_800_000_000;
        $header = 't='.$now.',s='.WebhookSignature::sign('{"amount":100}', $now, 'secret');

        $this->assertFalse((new WebhookSignature('secret'))->isValid('{"amount":100000}', $header, $now));
    }

    public function test_it_rejects_missing_or_malformed_headers(): void
    {
        $validator = new WebhookSignature('secret');

        $this->assertFalse($validator->isValid('{}', null));
        $this->assertFalse($validator->isValid('{}', 'nimportequoi'));
        $this->assertFalse($validator->isValid('{}', 't=123'));
    }

    public function test_it_rejects_everything_when_no_secret_is_configured(): void
    {
        $now = 1_800_000_000;
        $header = 't='.$now.',s='.WebhookSignature::sign('{}', $now, '');

        $this->assertFalse((new WebhookSignature(''))->isValid('{}', $header, $now));
    }
}
