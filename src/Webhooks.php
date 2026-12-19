<?php

namespace SimpleSent;

class Webhooks
{
    private const TOLERANCE_SECONDS = 300;

    public function __construct(private SimpleSent $client)
    {
    }

    /** The `secret` in the response is returned only here. Store it. */
    public function create(string $url, array $events, ?string $domain = null): array
    {
        return $this->client->request('POST', '/webhooks', array_filter(['url' => $url, 'events' => $events, 'domain' => $domain]));
    }

    public function get(string $id): array
    {
        return $this->client->request('GET', '/webhooks/'.Segment::of($id));
    }

    public function list(): array
    {
        return $this->client->request('GET', '/webhooks');
    }

    public function remove(string $id): void
    {
        $this->client->request('DELETE', '/webhooks/'.Segment::of($id));
    }

    /**
     * Checks that a request really came from SimpleSent and returns the decoded event.
     * Pass the raw request body (file_get_contents('php://input')), before any JSON parsing.
     *
     * @param array<string,string> $headers e.g. getallheaders(); names are matched case-insensitively
     * @throws SimpleSentException with errorCode `invalid_signature`
     */
    public function verify(string $payload, array $headers, string $secret, ?int $now = null): array
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $id = $headers['webhook-id'] ?? '';
        $timestamp = $headers['webhook-timestamp'] ?? '';
        $signatures = $headers['webhook-signature'] ?? '';
        if ($id === '' || $timestamp === '' || $signatures === '') {
            self::invalid('Missing webhook-id, webhook-timestamp or webhook-signature header');
        }
        if (! ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            self::invalid('Timestamp is too old or too far in the future');
        }
        $key = base64_decode(preg_replace('/^whsec_/', '', $secret), true);
        if ($key === false || $key === '') {
            self::invalid('The webhook secret is not valid. It starts with whsec_');
        }

        $expected = 'v1,'.base64_encode(hash_hmac('sha256', "$id.$timestamp.$payload", $key, true));
        $ok = false;
        foreach (explode(' ', $signatures) as $signature) {
            $ok = hash_equals($expected, $signature) || $ok;
        }
        if (! $ok) {
            self::invalid('Signature does not match');
        }

        $event = json_decode($payload, true);
        if (! is_array($event)) {
            self::invalid('Payload is not JSON');
        }

        return $event;
    }

    private static function invalid(string $message): never
    {
        throw new SimpleSentException($message, 'invalid_signature');
    }
}
