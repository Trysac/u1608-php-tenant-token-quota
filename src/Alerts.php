<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Computes the alert percentages reached for the first time.
 *
 * @internal
 */
final class Alerts
{
    private function __construct() {}

    /**
     * Returns, in ascending order, the percentages above the already alerted one that the usage reaches.
     *
     * @param list<int> $percents the configured percentages
     * @param int $limit the limit of the period
     * @param int $used the tokens used in the period
     * @param int $alerted the highest percentage already reported
     *
     * @return list<int>
     */
    public static function crossed(array $percents, int $limit, int $used, int $alerted): array
    {
        $unique = array_values(array_unique($percents));
        sort($unique);
        $crossed = [];
        foreach ($unique as $percent) {
            if ($percent > $alerted && $used * 100 >= $percent * $limit) {
                $crossed[] = $percent;
            }
        }

        return $crossed;
    }
}
