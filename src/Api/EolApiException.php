<?php

namespace EolNetwork\LibreNMS\Api;

class EolApiException extends \RuntimeException
{
    /**
     * @param  string  $kind  auth | rate_limited | server | http | network | bad_response
     */
    public function __construct(string $message, public readonly string $kind, public readonly int $status = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }

    /** Errors after which continuing the run would only burn calls. */
    public function isFatal(): bool
    {
        return in_array($this->kind, ['auth', 'rate_limited', 'network', 'server'], true);
    }
}
