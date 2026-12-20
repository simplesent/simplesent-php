<?php

namespace SimpleSent;

/**
 * $simplesent = SimpleSent::client('ss_live_...');
 * $simplesent->emails->send([...]);
 *
 * Methods return the decoded JSON and throw SimpleSentException on an API or network error.
 * Server-side only: never put the API key in code that reaches a browser.
 */
class SimpleSent
{
    public readonly Emails $emails;
    public readonly Domains $domains;
    public readonly Suppressions $suppressions;
    public readonly Webhooks $webhooks;
    public readonly Templates $templates;

    private const MAX_WAIT_SECONDS = 60;

    private string $baseUrl;
    private int $timeout;
    private int $maxRetries;
    /** @var callable(string, string, array<string,string>, ?string, int): array{0:int,1:array<string,string>,2:string} */
    private $transport;

    /**
     * @param array{base_url?: string, timeout?: int, max_retries?: int, transport?: callable} $options timeout in seconds per attempt (default 30), max_retries default 2
     */
    public function __construct(private string $apiKey, array $options = [])
    {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('SimpleSent needs an API key: SimpleSent::client(getenv("SIMPLESENT_API_KEY"))');
        }
        $this->baseUrl = rtrim($options['base_url'] ?? 'https://api.simplesent.com', '/');
        $this->timeout = $options['timeout'] ?? 30;
        $this->maxRetries = $options['max_retries'] ?? 2;
        $this->transport = $options['transport'] ?? [self::class, 'curl'];

        $this->emails = new Emails($this);
        $this->domains = new Domains($this);
        $this->suppressions = new Suppressions($this);
        $this->webhooks = new Webhooks($this);
        $this->templates = new Templates($this);
    }

    public static function client(string $apiKey, array $options = []): self
    {
        return new self($apiKey, $options);
    }

    /**
     * @internal
     * Retried on network errors, 429 and 5xx. A POST is only repeated when it carries an idempotency key.
     */
    public function request(string $method, string $path, mixed $body = null, ?string $idempotencyKey = null): mixed
    {
        $repeatable = $method === 'GET' || $idempotencyKey !== null;
        $headers = ['authorization' => "Bearer {$this->apiKey}", 'user-agent' => 'simplesent-php'];
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
        }
        if ($idempotencyKey !== null) {
            $headers['idempotency-key'] = $idempotencyKey;
        }
        $payload = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        for ($attempt = 0; ; $attempt++) {
            $retryAfter = null;
            [$status, $responseHeaders, $text] = ($this->transport)($method, $this->baseUrl.'/v1'.$path, $headers, $payload, $this->timeout);
            $json = $text === '' ? null : json_decode($text, true);

            if ($status >= 200 && $status < 300 && ($json !== null || $status === 204)) {
                return $json;
            }

            if ($status === 0) {
                $error = new SimpleSentException($text ?: 'Request failed', 'network_error');
                $retry = $repeatable;
            } else {
                $api = is_array($json) ? ($json['error'] ?? []) : [];
                $error = new SimpleSentException(
                    $api['message'] ?? "Unexpected response with status $status",
                    $api['code'] ?? 'unexpected_response',
                    $status,
                    $api['request_id'] ?? ($responseHeaders['x-request-id'] ?? null),
                );
                $retry = $status === 429 || ($repeatable && ($status >= 500 || ($api['code'] ?? '') === 'idempotency_in_progress'));
                $retryAfter = isset($responseHeaders['retry-after']) && ctype_digit($responseHeaders['retry-after']) ? (int) $responseHeaders['retry-after'] : null;
            }

            if (! $retry || $attempt >= $this->maxRetries || ($retryAfter ?? 0) > self::MAX_WAIT_SECONDS) {
                throw $error;
            }
            usleep($retryAfter !== null ? $retryAfter * 1_000_000 : (int) (500_000 * 2 ** $attempt + random_int(0, 250_000)));
        }
    }

    /** @return array{0:int,1:array<string,string>,2:string} status 0 means no response, and the body is the error text */
    private static function curl(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $responseHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_map(fn ($k, $v) => "$k: $v", array_keys($headers), $headers),
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$responseHeaders) {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $text = curl_exec($ch);
        if ($text === false) {
            $message = curl_errno($ch) === CURLE_OPERATION_TIMEDOUT ? "No response within $timeout s" : curl_error($ch);
            curl_close($ch);

            return [0, [], $message];
        }
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, $responseHeaders, $text];
    }
}
