<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\ResponseHelper;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final class CaptchaPngAction
{
    private Runtime $runtime;

    public function __construct(Runtime $runtime)
    {
        $this->runtime = $runtime;
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $params = $request->getQueryParams();
        $id = isset($params['id']) ? (string) $params['id'] : '';
        if ($id === '') {
            return ResponseHelper::text($response, 'Not found', 404);
        }

        $challenge = $this->runtime->captcha()->getChallenge($id);
        if (!$challenge) {
            return ResponseHelper::text($response, 'Not found', 404);
        }

        $png = $this->runtime->captcha()->renderPng((string) $challenge['solution_text']);
        if ($png === '') {
            return ResponseHelper::text($response, 'Captcha rendering failed', 500);
        }

        return ResponseHelper::png($response, $png);
    }
}
