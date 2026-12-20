<?php

namespace SimpleSent;

class Emails
{
    public function __construct(private SimpleSent $client)
    {
    }

    /**
     * Keys: from, to, subject, html and/or text (or `template` => ['id' => ..., 'variables' => [...]] instead of both), cc, bcc, reply_to, headers, tags [['name','value']],
     * attachments [['filename', 'content' (the file's bytes), 'content_type', 'content_id']].
     * Returns ['id' => ...]. Pass your own $idempotencyKey to make retries from your side safe too.
     */
    public function send(array $email, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/emails', self::encode($email), $idempotencyKey ?? self::key());
    }

    /** @param list<array> $emails Returns ['data' => [['id' => ...], ...]]. */
    public function batch(array $emails, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/emails/batch', array_map([self::class, 'encode'], $emails), $idempotencyKey ?? self::key());
    }

    public function get(string $id): array
    {
        return $this->client->request('GET', '/emails/'.Segment::of($id));
    }

    /** @param array{to?:string,subject?:string,status?:string,tag?:string,from_date?:string,to_date?:string,limit?:int,cursor?:string} $params */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/emails'.Segment::query($params));
    }

    private static function encode(array $email): array
    {
        if (isset($email['attachments'])) {
            $email['attachments'] = array_map(fn ($a) => array_merge($a, ['content' => base64_encode($a['content'])]), $email['attachments']);
        }

        return $email;
    }

    private static function key(): string
    {
        return 'sdk_'.bin2hex(random_bytes(16));
    }
}
