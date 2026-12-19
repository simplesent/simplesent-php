<?php

namespace SimpleSent;

use RuntimeException;

class SimpleSentException extends RuntimeException
{
    /**
     * @param string $errorCode An API error code such as `domain_not_verified`, or `network_error`, `timeout`, `invalid_signature`.
     * @param int $status HTTP status, or 0 if there was no response.
     */
    public function __construct(string $message, public readonly string $errorCode, public readonly int $status = 0, public readonly ?string $requestId = null)
    {
        parent::__construct($message, $status);
    }
}
