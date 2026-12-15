<?php
/**
 * Error raised by the AI layer. The message is safe to show to the user;
 * the code is the HTTP status the API should answer with.
 */
class AIException extends RuntimeException
{
    /** True when the provider failed in a way worth one more try (rate limit, overload, 5xx, timeout). */
    public bool $retryable = false;

    public function __construct(string $message, int $status = 500, ?Throwable $previous = null, bool $retryable = false)
    {
        parent::__construct($message, $status, $previous);
        $this->retryable = $retryable;
    }

    public function status(): int
    {
        $c = $this->getCode();
        return $c >= 400 && $c < 600 ? $c : 500;
    }
}
