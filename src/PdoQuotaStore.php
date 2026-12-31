<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * A quota store over PDO for SQLite and PostgreSQL, one transaction per operation.
 *
 * SQLite uses BEGIN IMMEDIATE with a busy timeout of 5000 ms; PostgreSQL takes a per-tenant advisory lock.
 */
final class PdoQuotaStore implements QuotaStore
{
    private readonly bool $sqlite;

    /**
     * Creates the store and switches the connection to exception mode.
     *
     * @param \PDO $pdo a SQLite or PostgreSQL connection
     *
     * @throws InvalidQuotaException when the driver is not supported
     */
    public function __construct(private readonly \PDO $pdo)
    {
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ('sqlite' === $driver) {
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $this->sqlite = true;
        } elseif ('pgsql' === $driver) {
            $this->sqlite = false;
        } else {
            throw new InvalidQuotaException('only the sqlite and pgsql PDO drivers are supported');
        }
    }

    /**
     * Creates the tables when they do not exist.
     */
    public function createSchema(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS quota_usage (tenant TEXT NOT NULL, period TEXT NOT NULL, used BIGINT NOT NULL, alerted INTEGER NOT NULL, PRIMARY KEY (tenant, period))');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS quota_reservations (id TEXT PRIMARY KEY, tenant TEXT NOT NULL, minute_key TEXT NOT NULL, month_key TEXT NOT NULL, tokens BIGINT NOT NULL, expires_at BIGINT NOT NULL)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS quota_reservations_tenant ON quota_reservations (tenant, expires_at)');
    }

    /**
     * Reserves tokens, all or nothing, in both periods.
     */
    public function reserve(string $tenant, Quota $quota, int $tokens, \DateTimeImmutable $now, int $ttlSeconds): Reservation
    {
        Guard::reservation($tenant, $tokens, $ttlSeconds);
        $timestamp = $now->getTimestamp();
        $minute = Periods::minuteKey($now);
        $month = Periods::monthKey($now);

        return $this->transact($tenant, function () use ($tenant, $quota, $tokens, $now, $ttlSeconds, $timestamp, $minute, $month): Reservation {
            $this->run('DELETE FROM quota_reservations WHERE tenant = ? AND expires_at <= ?', [$tenant, $timestamp]);
            $this->run('DELETE FROM quota_usage WHERE tenant = ? AND LENGTH(period) = 16 AND period < ?', [$tenant, $minute]);
            $this->run('DELETE FROM quota_usage WHERE tenant = ? AND LENGTH(period) = 7 AND period < ?', [$tenant, $month]);
            $usedSql = 'SELECT used FROM quota_usage WHERE tenant = ? AND period = ?';
            $minuteHeld = self::toInt($this->value($usedSql, [$tenant, $minute]));
            $monthHeld = self::toInt($this->value($usedSql, [$tenant, $month]));
            $minuteHeld += self::toInt($this->value('SELECT COALESCE(SUM(tokens), 0) FROM quota_reservations WHERE tenant = ? AND minute_key = ?', [$tenant, $minute]));
            $monthHeld += self::toInt($this->value('SELECT COALESCE(SUM(tokens), 0) FROM quota_reservations WHERE tenant = ? AND month_key = ?', [$tenant, $month]));

            $admission = Admission::evaluate($quota, $minuteHeld, $monthHeld, $tokens);
            $reservationId = '';
            if ($admission->granted) {
                $reservationId = Ids::next();
                $this->run(
                    'INSERT INTO quota_reservations (id, tenant, minute_key, month_key, tokens, expires_at) VALUES (?, ?, ?, ?, ?, ?)',
                    [$reservationId, $tenant, $minute, $month, $tokens, $timestamp + $ttlSeconds],
                );
            }

            return Reservation::fromAdmission($tenant, $quota, $admission, $reservationId, $now);
        });
    }

    /**
     * Releases a reservation, counts the real tokens and reports new crossings.
     *
     * @return list<Crossing>
     */
    public function settle(Reservation $reservation, int $realTokens, \DateTimeImmutable $now): array
    {
        Guard::usage($realTokens);
        $tenant = $reservation->tenant;
        $quota = $reservation->quota;

        /** @var list<Crossing> $crossings */
        $crossings = $this->transact($tenant, function () use ($reservation, $realTokens, $now, $tenant, $quota): array {
            $minute = Periods::minuteKey($now);
            $month = Periods::monthKey($now);
            $found = $this->value('SELECT minute_key FROM quota_reservations WHERE id = ? AND tenant = ?', [$reservation->id, $tenant]);
            if (is_string($found)) {
                $minute = $found;
                $month = self::toString($this->value('SELECT month_key FROM quota_reservations WHERE id = ? AND tenant = ?', [$reservation->id, $tenant]), $month);
                $this->run('DELETE FROM quota_reservations WHERE id = ? AND tenant = ?', [$reservation->id, $tenant]);
            }

            $crossings = [];
            $periods = [[Periods::MINUTE, $minute, $quota->minuteLimit], [Periods::MONTH, $month, $quota->monthLimit]];
            foreach ($periods as [$name, $period, $limit]) {
                $this->run(
                    'INSERT INTO quota_usage (tenant, period, used, alerted) VALUES (?, ?, ?, 0) ON CONFLICT(tenant, period) DO UPDATE SET used = quota_usage.used + excluded.used',
                    [$tenant, $period, $realTokens],
                );
                $used = self::toInt($this->value('SELECT used FROM quota_usage WHERE tenant = ? AND period = ?', [$tenant, $period]));
                $alerted = self::toInt($this->value('SELECT alerted FROM quota_usage WHERE tenant = ? AND period = ?', [$tenant, $period]));
                $crossed = Alerts::crossed($quota->alertPercents, $limit, $used, $alerted);
                if ([] !== $crossed) {
                    $this->run('UPDATE quota_usage SET alerted = ? WHERE tenant = ? AND period = ?', [max($crossed), $tenant, $period]);
                }
                foreach ($crossed as $percent) {
                    $crossings[] = new Crossing($name, $percent);
                }
            }

            return $crossings;
        });

        return $crossings;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function transact(string $tenant, \Closure $work): mixed
    {
        try {
            if ($this->sqlite) {
                $this->pdo->exec('BEGIN IMMEDIATE');
            } else {
                $this->pdo->exec('BEGIN');
                $this->run('SELECT pg_advisory_xact_lock(hashtext(?))', [$tenant]);
            }
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $error) {
            try {
                $this->pdo->exec('ROLLBACK');
            } catch (\PDOException) {
                // No transaction is open: the original error is the one to report.
            }
            if ($error instanceof \PDOException) {
                throw new StoreException('store failure', $error);
            }

            throw $error;
        }
    }

    /**
     * @param list<int|string> $params
     */
    private function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        if (false === $statement) {
            throw new StoreException('cannot prepare a statement');
        }
        $statement->execute($params);

        return $statement;
    }

    /**
     * @param list<int|string> $params
     */
    private function value(string $sql, array $params): mixed
    {
        return $this->run($sql, $params)->fetchColumn();
    }

    private static function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && is_numeric($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value, string $default): string
    {
        return is_string($value) ? $value : $default;
    }
}
