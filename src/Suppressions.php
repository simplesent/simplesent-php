<?php

namespace SimpleSent;

class Suppressions
{
    public function __construct(private SimpleSent $client)
    {
    }

    public function add(string $address): array
    {
        return $this->client->request('POST', '/suppressions', ['address' => $address]);
    }

    /** @param array{q?:string,reason?:string,limit?:int,cursor?:string} $params */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/suppressions'.Segment::query($params));
    }

    /** Removing an address that complained needs $confirm = true. */
    public function remove(string $address, bool $confirm = false): void
    {
        $this->client->request('DELETE', '/suppressions/'.Segment::of($address).Segment::query(['confirm' => $confirm ?: null]));
    }
}
