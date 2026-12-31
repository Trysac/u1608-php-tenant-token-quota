<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpTenantTokenQuota\PdoQuotaStore;
use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\QuotaStore;

/**
 * Tests of the PDO store over SQLite, including real parallel processes.
 *
 * @internal
 */
final class PdoQuotaStoreSqliteTest extends TestCase
{
    use QuotaStoreContract;

    public function testSchemaCreationIsIdempotent(): void
    {
        $store = new PdoQuotaStore(new \PDO('sqlite::memory:'));
        $store->createSchema();
        $store->createSchema();
        self::assertTrue($store->reserve('acme', new Quota(10, 10), 1, new \DateTimeImmutable('2030-01-01 00:00:00 UTC'), 60)->granted);
    }

    public function testFailureRollsBackAndRethrows(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $store = new PdoQuotaStore($pdo);
        $failed = false;
        $now = new \DateTimeImmutable('2030-01-01 00:00:00 UTC');

        try {
            $store->reserve('acme', new Quota(10, 10), 1, $now, 60);
        } catch (\Throwable) {
            $failed = true;
        }
        self::assertTrue($failed, 'an error was expected because the schema is missing');
        self::assertFalse($pdo->inTransaction());
    }

    public function testParallelProcessesNeverExceedQuota(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'quota');
        self::assertIsString($path);

        try {
            $pdo = new \PDO('sqlite:' . $path);
            $store = new PdoQuotaStore($pdo);
            $store->createSchema();

            $workers = [];
            for ($i = 0; $i < 4; ++$i) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, __DIR__ . '/Fixtures/worker.php', $path, 'acme', '50'],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                );
                self::assertIsResource($process);
                $workers[] = [$process, $pipes];
            }

            $granted = 0;
            foreach ($workers as [$process, $pipes]) {
                $out = $pipes[1] ?? null;
                $err = $pipes[2] ?? null;
                self::assertIsResource($out);
                self::assertIsResource($err);
                $output = (string) stream_get_contents($out);
                $errors = (string) stream_get_contents($err);
                fclose($out);
                fclose($err);
                self::assertSame(0, proc_close($process), $errors);
                $granted += (int) trim($output);
            }

            self::assertSame(100, $granted);
            $now = new \DateTimeImmutable('2030-01-01 00:00:10 UTC');
            self::assertFalse($store->reserve('acme', new Quota(100, 1000000), 1, $now, 60)->granted);
        } finally {
            unset($store, $pdo);
            foreach ([$path, $path . '-journal', $path . '-wal', $path . '-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    protected function newStore(): QuotaStore
    {
        $store = new PdoQuotaStore(new \PDO('sqlite::memory:'));
        $store->createSchema();

        return $store;
    }
}
