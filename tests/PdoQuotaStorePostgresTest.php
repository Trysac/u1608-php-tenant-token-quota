<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpTenantTokenQuota\PdoQuotaStore;
use Trysac\PhpTenantTokenQuota\QuotaStore;

/**
 * Tests of the PDO store over PostgreSQL; they run only when QUOTA_PG_DSN is set.
 *
 * @internal
 */
final class PdoQuotaStorePostgresTest extends TestCase
{
    use QuotaStoreContract;

    protected function newStore(): QuotaStore
    {
        $dsn = getenv('QUOTA_PG_DSN');
        if (false === $dsn || '' === $dsn) {
            self::markTestSkipped('QUOTA_PG_DSN is not set; PostgreSQL tests are skipped');
        }
        $pdo = new \PDO($dsn);
        $store = new PdoQuotaStore($pdo);
        $store->createSchema();
        $pdo->exec('DELETE FROM quota_reservations');
        $pdo->exec('DELETE FROM quota_usage');

        return $store;
    }
}
