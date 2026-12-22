<?php

namespace Gaksash\Runtime\Middleware;

use Gaksash\Runtime\ResponseHelper;
use Gaksash\Runtime\Security\TokenRequest;
use Gaksash\Runtime\Security\TokenService;
use Gaksash\Runtime\SiteHtmlCache;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Token-Wächter: Die Route verlangt einen gültigen Token im
 * Query-Parameter token (optional profile). Fehlender, falscher oder
 * abgelaufener Token ergibt 403 mit dem Fragment token-invalid; ein
 * gültiger reicht die Anfrage an die Route weiter. Setzt das Attribut
 * lang voraus (LangMiddleware läuft davor).
 *
 * @internal
 */
final class TokenGateMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly SiteHtmlCache $htmlCache,
        private readonly ResponseFactoryInterface $responseFactory
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $params = $request->getQueryParams();
        $token = (string) ($params['token'] ?? '');
        if (
            $token !== ''
            && TokenRequest::verifiedProfile($this->tokens, $params, $token) !== null
        ) {
            return $handler->handle($request);
        }

        return ResponseHelper::errorFragment(
            $this->responseFactory->createResponse(),
            $this->htmlCache,
            'token-invalid',
            (string) $request->getAttribute('lang'),
            403
        );
    }
}
