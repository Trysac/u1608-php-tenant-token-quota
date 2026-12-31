<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Tells the middleware how many tokens a call is expected to use and really used.
 */
interface UsageExtractor
{
    /**
     * Estimates the tokens of a request before the handler runs.
     *
     * @param ServerRequestInterface $request the request
     */
    public function estimate(ServerRequestInterface $request): int;

    /**
     * Returns the tokens really used once the handler has answered.
     *
     * @param ServerRequestInterface $request the request
     * @param ResponseInterface $response the response of the handler
     */
    public function realUsage(ServerRequestInterface $request, ResponseInterface $response): int;
}
