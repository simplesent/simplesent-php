<?php

namespace SimpleSent\Tests;

use PHPUnit\Framework\TestCase;
use SimpleSent\SimpleSent;
use SimpleSent\SimpleSentException;

class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    private const BODY = '{"type":"email.bounced","data":{"email_id":"e1"}}';

    private function headers(string $id, int $ts): array
    {
        $sig = 'v1,'.base64_encode(hash_hmac('sha256', "$id.$ts.".self::BODY, base64_decode(substr(self::SECRET, 6)), true));

        return ['Webhook-Id' => $id, 'Webhook-Timestamp' => (string) $ts, 'Webhook-Signature' => "v1,bogus $sig"];
    }

    private function verify(string $body, array $headers, int $now): array
    {
        return SimpleSent::client('ss_test')->webhooks->verify($body, $headers, self::SECRET, $now);
    }

    public function test_accepts_a_valid_signature_with_any_header_case(): void
    {
        $this->assertSame('email.bounced', $this->verify(self::BODY, $this->headers('msg_1', 1000), 1000)['type']);
    }

    public function test_rejects_a_changed_body(): void
    {
        $this->expectException(SimpleSentException::class);
        $this->verify(self::BODY.' ', $this->headers('msg_1', 1000), 1000);
    }

    public function test_rejects_an_old_timestamp(): void
    {
        $this->expectException(SimpleSentException::class);
        $this->verify(self::BODY, $this->headers('msg_1', 1000), 1301);
    }

    public function test_rejects_missing_headers(): void
    {
        $this->expectException(SimpleSentException::class);
        $this->verify(self::BODY, [], 1000);
    }
}
