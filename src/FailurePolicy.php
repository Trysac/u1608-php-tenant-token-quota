<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * What the middleware does when the quota store fails.
 */
enum FailurePolicy
{
    /** Calls the handler without a quota. */
    case Allow;

    /** Answers 503 and does not call the handler. */
    case Block;
}
