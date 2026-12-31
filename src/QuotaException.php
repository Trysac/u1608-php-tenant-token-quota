<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Base class of every error thrown by this library.
 */
class QuotaException extends \RuntimeException
{
    private readonly string $errorCode;

    /**
     * Creates the error.
     *
     * @param string $message a short description, cut to 200 characters
     * @param string $errorCode the stable machine-readable code
     * @param \Throwable|null $previous the cause
     */
    public function __construct(string $message, string $errorCode = 'quota_error', ?\Throwable $previous = null)
    {
        parent::__construct(substr($message, 0, 200), 0, $previous);
        $this->errorCode = $errorCode;
    }

    /**
     * Returns the stable machine-readable code of this error.
     */
    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
