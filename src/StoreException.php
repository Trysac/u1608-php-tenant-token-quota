<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Thrown when a quota store cannot complete an operation (code store_failure).
 */
final class StoreException extends QuotaException
{
    /**
     * Creates the error.
     *
     * @param string $message a short description
     * @param \Throwable|null $previous the cause
     */
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 'store_failure', $previous);
    }
}
