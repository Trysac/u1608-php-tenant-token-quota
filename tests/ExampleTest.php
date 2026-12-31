<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Runs the example script.
 *
 * @internal
 */
final class ExampleTest extends TestCase
{
    public function testExampleRunsTwoTenants(): void
    {
        ob_start();
        require __DIR__ . '/Fixtures/example.php';
        $output = (string) ob_get_clean();
        self::assertSame(
            implode(PHP_EOL, [
                'alpha 200 remaining=40',
                'alpha 429 remaining=40 retry-after=50',
                'beta 200 remaining=40',
            ]) . PHP_EOL,
            $output,
        );
    }
}
