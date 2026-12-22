<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\AppContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final class TaskAction
{
    public function __construct(private readonly AppContext $context) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $count = $this->context->taskRunner->runPending();
        $response->getBody()->write($count > 0 ? "ok:{$count}\n" : "idle\n");
        return $response->withHeader('Content-Type', 'text/plain');
    }
}
