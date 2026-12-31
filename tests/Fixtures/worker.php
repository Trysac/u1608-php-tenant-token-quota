<?php

declare(strict_types=1);

use Trysac\PhpTenantTokenQuota\PdoQuotaStore;
use Trysac\PhpTenantTokenQuota\Quota;

require __DIR__ . '/../../vendor/autoload.php';

$path = $argv[1] ?? '';
$tenant = $argv[2] ?? 'acme';
$attempts = (int) ($argv[3] ?? '0');

$pdo = new PDO('sqlite:' . $path);
// Durability is not under test: without this, slow disks can hold the lock past the 5000 ms busy timeout.
$pdo->exec('PRAGMA synchronous = OFF');
$store = new PdoQuotaStore($pdo);
$quota = new Quota(100, 1000000);
$now = new DateTimeImmutable('2030-01-01 00:00:10 UTC');

$granted = 0;
for ($i = 0; $i < $attempts; ++$i) {
    $reservation = $store->reserve($tenant, $quota, 1, $now, 60);
    if ($reservation->granted) {
        ++$granted;
        $store->settle($reservation, 1, $now);
    }
}
echo $granted, PHP_EOL;
