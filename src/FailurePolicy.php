<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * What the middleware does when the quota store fails.
 */
final class FailurePolicy
{
    /** Calls the handler without a quota. */
    public const Allow = 'allow';

    /** Answers 503 and does not call the handler. */
    public const Block = 'block';

    private function __construct() {}
}
