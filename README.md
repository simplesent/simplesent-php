# simplesent/simplesent-php

Send email with [SimpleSent](https://simplesent.com). PHP 8.1+, `ext-curl` and `ext-json`, no other dependencies. Server-side only.

```sh
composer require simplesent/simplesent-php
```

## Send an email

```php
$simplesent = SimpleSent\SimpleSent::client(getenv('SIMPLESENT_API_KEY'));

$email = $simplesent->emails->send([
    'from' => 'Acme <hello@acme.com>',
    'to' => ['customer@example.com'],
    'subject' => 'Your invoice',
    'html' => '<p>Invoice attached.</p>',
    'attachments' => [['filename' => 'invoice.pdf', 'content' => file_get_contents('invoice.pdf')]],
    'tags' => [['name' => 'category', 'value' => 'invoice']],
]);

echo $email['id'];
```

Attachment `content` is the file's bytes. The SDK base64-encodes it for you.

Errors throw `SimpleSent\SimpleSentException` with `errorCode` (e.g. `domain_not_verified`, `network_error`), `status` and `requestId`.
Sends are retried on network errors, `429` and `5xx`. To make your own retries safe too, pass a key: `send($email, 'order-1042')`.

## Send a template

```php
$client->templates->create(['name' => 'Welcome', 'alias' => 'welcome', 'html' => '<p>Hi {{{NAME}}}</p>',
    'variables' => [['key' => 'NAME', 'type' => 'string', 'fallback_value' => 'there']]]);
$client->templates->publish('welcome'); // a new template is a draft
$client->emails->send(['to' => 'ada@example.com', 'template' => ['id' => 'welcome', 'variables' => ['NAME' => 'Ada']]]);
```

## Receive a webhook

Pass the raw request body, before any JSON parsing.

```php
try {
    $event = $simplesent->webhooks->verify(file_get_contents('php://input'), getallheaders(), getenv('SIMPLESENT_WEBHOOK_SECRET'));
} catch (SimpleSent\SimpleSentException $e) {
    http_response_code(400);
    exit;
}

if ($event['type'] === 'email.bounced') {
    // $event['data']['to']
}
```

## Everything else

| Resource | Methods |
| --- | --- |
| `emails` | `send`, `batch`, `get`, `list` |
| `domains` | `create`, `get`, `list`, `verify`, `remove` |
| `suppressions` | `add`, `list`, `remove` |
| `webhooks` | `create`, `get`, `list`, `remove`, `verify` |

Options: `SimpleSent::client($key, ['base_url' => ..., 'timeout' => 30, 'max_retries' => 2])`.

Using Laravel? Use [simplesent/laravel](https://github.com/simplesent/simplesent-laravel) instead.
