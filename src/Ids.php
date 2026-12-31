<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Reservation identifier generation.
 *
 * @internal
 */
final class Ids
{
    private function __construct() {}

    /**
     * Returns a new random identifier of 32 hexadecimal characters.
     */
    public static function next(): string
    {
        return bin2hex(random_bytes(16));
    }
}
