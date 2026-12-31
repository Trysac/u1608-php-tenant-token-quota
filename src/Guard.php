<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Argument validation shared by the stores and the middleware.
 *
 * @internal
 */
final class Guard
{
    /** Maximum length of a tenant name. */
    public const MAX_TENANT_LENGTH = 255;

    private function __construct() {}

    /**
     * Tells whether the text is an acceptable tenant name.
     */
    public static function isTenant(string $tenant): bool
    {
        return '' !== $tenant && strlen($tenant) <= self::MAX_TENANT_LENGTH;
    }

    /**
     * Validates the arguments of a reservation.
     *
     * @throws InvalidQuotaException when an argument is out of range
     */
    public static function reservation(string $tenant, int $tokens, int $ttlSeconds): void
    {
        if (!self::isTenant($tenant)) {
            throw new InvalidQuotaException('tenant must have 1 to 255 characters');
        }
        self::usage($tokens);
        if ($ttlSeconds < 1) {
            throw new InvalidQuotaException('ttlSeconds must be at least 1');
        }
    }

    /**
     * Validates a token count.
     *
     * @throws InvalidQuotaException when the count is negative
     */
    public static function usage(int $tokens): void
    {
        if ($tokens < 0) {
            throw new InvalidQuotaException('tokens must not be negative');
        }
    }
}
