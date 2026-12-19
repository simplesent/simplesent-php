<?php

namespace SimpleSent;

class Domains
{
    public function __construct(private SimpleSent $client)
    {
    }

    public function create(string $name): array
    {
        return $this->client->request('POST', '/domains', ['name' => $name]);
    }

    public function get(string $id): array
    {
        return $this->client->request('GET', '/domains/'.Segment::of($id));
    }

    public function list(): array
    {
        return $this->client->request('GET', '/domains');
    }

    public function verify(string $id): array
    {
        return $this->client->request('POST', '/domains/'.Segment::of($id).'/verify');
    }

    public function remove(string $id): void
    {
        $this->client->request('DELETE', '/domains/'.Segment::of($id));
    }
}
