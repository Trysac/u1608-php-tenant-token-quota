<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpTenantTokenQuota\InMemoryQuotaStore;
use Trysac\PhpTenantTokenQuota\PdoQuotaStore;
use Trysac\PhpTenantTokenQuota\Quota;

/**
 * Property test: the PDO store behaves like the obviously simple in-memory store.
 *
 * @internal
 */
final class StoreEquivalenceTest extends TestCase
{
    public function testRandomSequencesGiveTheSameAnswers(): void
    {
        mt_srand(1608);
        $memory = new InMemoryQuotaStore();
        $pdo = new PdoQuotaStore(new \PDO('sqlite::memory:'));
        $pdo->createSchema();
        $quota = new Quota(100, 400);
        $now = new \DateTimeImmutable('2030-12-31 23:58:00 UTC');
        $tenants = ['a', 'b', 'c'];

        for ($step = 0; $step < 300; ++$step) {
            $now = $now->modify('+' . mt_rand(0, 40) . ' seconds');
            $tenant = $tenants[mt_rand(0, 2)];
            $tokens = mt_rand(0, 40);
            $left = $memory->reserve($tenant, $quota, $tokens, $now, 30);
            $right = $pdo->reserve($tenant, $quota, $tokens, $now, 30);
            self::assertSame($left->granted, $right->granted, 'step ' . $step);
            self::assertSame($left->limit, $right->limit, 'step ' . $step);
            self::assertSame($left->remaining, $right->remaining, 'step ' . $step);
            self::assertSame($left->resetAt->getTimestamp(), $right->resetAt->getTimestamp(), 'step ' . $step);
            if ($left->granted && mt_rand(0, 2) > 0) {
                $real = mt_rand(0, $tokens + 5);
                $leftCrossings = $memory->settle($left, $real, $now);
                $rightCrossings = $pdo->settle($right, $real, $now);
                self::assertEquals($leftCrossings, $rightCrossings, 'step ' . $step);
            }
        }
    }
}
