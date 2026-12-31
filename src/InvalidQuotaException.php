<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Thrown when an argument or a configuration value is invalid (code invalid_quota).
 */
final class InvalidQuotaException extends QuotaException
{
    /**
     * Creates the error.
     *
     * @param string $message a short description
     * @param \Throwable|null $previous the cause
     */
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 'invalid_quota', $previous);
    }
}
