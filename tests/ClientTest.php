<?php

namespace SimpleSent\Tests;

use PHPUnit\Framework\TestCase;
use SimpleSent\SimpleSent;
use SimpleSent\SimpleSentException;

class ClientTest extends TestCase
{
    /** @param list<array{0:int,1:array,2:string}> $responses */
    private function client(array $responses, array &$calls): SimpleSent
    {
        return SimpleSent::client('ss_test_key', ['max_retries' => 2, 'transport' => function ($method, $url, $headers, $body) use (&$responses, &$calls) {
            $calls[] = compact('method', 'url', 'headers', 'body');

            return array_shift($responses);
        }]);
    }

    public function test_send_posts_json_with_auth_idempotency_key_and_base64_attachments(): void
    {
        $calls = [];
        $client = $this->client([[200, [], '{"id":"em_1"}']], $calls);

        $result = $client->emails->send([
            'from' => 'Acme <hello@acme.com>', 'to' => 'a@example.com', 'subject' => 'Hi', 'html' => '<p>Hi</p>',
            'attachments' => [['filename' => 'a.txt', 'content' => 'data']],
        ]);

        $this->assertSame('em_1', $result['id']);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('https://api.simplesent.com/v1/emails', $calls[0]['url']);
        $this->assertSame('Bearer ss_test_key', $calls[0]['headers']['authorization']);
        $this->assertStringStartsWith('sdk_', $calls[0]['headers']['idempotency-key']);
        $this->assertSame(base64_encode('data'), json_decode($calls[0]['body'], true)['attachments'][0]['content']);
    }

    public function test_an_api_error_throws_with_code_status_and_request_id(): void
    {
        $calls = [];
        $client = $this->client([[403, [], '{"error":{"code":"domain_not_verified","message":"Verify the domain","request_id":"req_9"}}']], $calls);

        try {
            $client->emails->send(['from' => 'a@b.com', 'to' => 'c@d.com', 'subject' => 's', 'text' => 't']);
            $this->fail('expected an exception');
        } catch (SimpleSentException $e) {
            $this->assertSame(['domain_not_verified', 403, 'req_9', 'Verify the domain'], [$e->errorCode, $e->status, $e->requestId, $e->getMessage()]);
        }
        $this->assertCount(1, $calls); // a 4xx is not retried
    }

    public function test_a_send_is_retried_on_5xx_with_the_same_idempotency_key(): void
    {
        $calls = [];
        $client = $this->client([[500, [], ''], [200, [], '{"id":"em_2"}']], $calls);

        $this->assertSame('em_2', $client->emails->send(['from' => 'a@b.com', 'to' => 'c@d.com', 'subject' => 's', 'text' => 't'])['id']);
        $this->assertCount(2, $calls);
        $this->assertSame($calls[0]['headers']['idempotency-key'], $calls[1]['headers']['idempotency-key']);
    }

    public function test_a_post_without_an_idempotency_key_is_not_retried_on_5xx(): void
    {
        $calls = [];
        $client = $this->client([[500, [], '']], $calls);

        $this->expectException(SimpleSentException::class);
        try {
            $client->domains->create('acme.com');
        } finally {
            $this->assertCount(1, $calls);
        }
    }

    public function test_remove_returns_on_204_and_ids_are_url_encoded(): void
    {
        $calls = [];
        $client = $this->client([[204, [], '']], $calls);
        $client->suppressions->remove('a+b@example.com');
        $this->assertSame('https://api.simplesent.com/v1/suppressions/a%2Bb%40example.com', $calls[0]['url']);

        $this->expectException(\InvalidArgumentException::class);
        $client->emails->get('..');
    }

    public function test_templates_use_the_templates_routes_and_encode_aliases(): void
    {
        $calls = [];
        $client = $this->client(array_fill(0, 6, [200, [], '{}']), $calls);
        $client->templates->create(['name' => 'Welcome', 'html' => '<p>{{{NAME}}}</p>']);
        $client->templates->get('welcome');
        $client->templates->update('welcome', ['subject' => null]);
        $client->templates->publish('welcome');
        $client->templates->duplicate('welcome');
        $client->templates->list();

        $this->assertSame(
            ['POST /templates', 'GET /templates/welcome', 'PATCH /templates/welcome', 'POST /templates/welcome/publish', 'POST /templates/welcome/duplicate', 'GET /templates'],
            array_map(fn ($c) => $c['method'].' '.substr($c['url'], strlen('https://api.simplesent.com/v1')), $calls),
        );
        $this->assertSame(['subject' => null], json_decode($calls[2]['body'], true));
    }

    public function test_a_send_can_use_a_template(): void
    {
        $calls = [];
        $client = $this->client([[200, [], '{"id":"em_1"}']], $calls);
        $client->emails->send(['from' => 'a@b.com', 'to' => 'c@d.com', 'template' => ['id' => 'welcome', 'variables' => ['NAME' => 'Ada']]]);
        $this->assertSame(['id' => 'welcome', 'variables' => ['NAME' => 'Ada']], json_decode($calls[0]['body'], true)['template']);
    }
}
