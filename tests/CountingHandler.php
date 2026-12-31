<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A request handler that answers 200 and counts its calls.
 *
 * @internal
 */
final class CountingHandler implements RequestHandlerInterface
{
    public int $calls = 0;

    public function __construct(private readonly ResponseFactoryInterface $factory) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        ++$this->calls;

        return $this->factory->createResponse(200);
    }
}
