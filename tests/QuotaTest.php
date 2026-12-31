<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpTenantTokenQuota\InvalidQuotaException;
use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\QuotaException;
use Trysac\PhpTenantTokenQuota\StoreException;

/**
 * Tests of the value object and of the error classes.
 *
 * @internal
 */
final class QuotaTest extends TestCase
{
    public function testDefaultsAndValues(): void
    {
        $quota = new Quota(10, 20);
        self::assertSame(10, $quota->minuteLimit);
        self::assertSame(20, $quota->monthLimit);
        self::assertSame([80, 100], $quota->alertPercents);
    }

    public function testRejectsInvalidValues(): void
    {
        $invalid = [[0, 1, [80]], [1, 0, [80]], [1, 1, [0]], [1, 1, [101]]];
        foreach ($invalid as [$minute, $month, $percents]) {
            try {
                new Quota($minute, $month, $percents);
                self::fail('an InvalidQuotaException was expected');
            } catch (InvalidQuotaException $error) {
                self::assertSame('invalid_quota', $error->errorCode());
            }
        }
    }

    public function testErrorsHaveStableCodesAndBoundedMessages(): void
    {
        $cause = new \RuntimeException('cause');
        $error = new StoreException(str_repeat('m', 500), $cause);
        self::assertSame('store_failure', $error->errorCode());
        self::assertSame(200, strlen($error->getMessage()));
        self::assertSame($cause, $error->getPrevious());
        self::assertSame('quota_error', new QuotaException('x')->errorCode());
    }
}
