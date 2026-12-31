<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Trysac\PhpTenantTokenQuota\UsageExtractor;

/**
 * A usage extractor that always answers the same numbers.
 *
 * @internal
 */
final class FixedUsage implements UsageExtractor
{
    public function __construct(private readonly int $estimate, private readonly int $real) {}

    public function estimate(ServerRequestInterface $request): int
    {
        return $this->estimate;
    }

    public function realUsage(ServerRequestInterface $request, ResponseInterface $response): int
    {
        return $this->real;
    }
}
