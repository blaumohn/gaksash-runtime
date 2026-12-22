<?php

namespace Gaksash\Runtime\Middleware;

use Gaksash\Runtime\ResponseHelper;
use Gaksash\Runtime\SiteHtmlCache;
use Gaksash\Runtime\Security\SiteTokenSubjectResolver;
use Gaksash\Runtime\Security\TokenService;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Token-Seite: Mit token liefert sie das private Artefakt der Seite
 * (Muster aus private_artifact mit {profile} und {lang}), ohne token
 * die öffentliche Seite.
 */
final class TokenViewMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly SiteHtmlCache $htmlCache,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly string $privateArtifact
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $params = $request->getQueryParams();
        $token = (string) ($params['token'] ?? '');
        if ($token === '') {
            return $handler->handle($request);
        }

        $lang = (string) $request->getAttribute('lang');
        $response = $this->responseFactory->createResponse();
        $tokens = $this->tokens;
        $cache = $this->htmlCache;
        $profile = (string) ($params['profile'] ?? '');
        if ($profile === '') {
            $profile = $tokens->findProfileForToken($token) ?? '';
        }
        if (
            !TokenService::isValidProfile($profile)
            || !$tokens->verify($profile, $token)
        ) {
            return ResponseHelper::errorFragment(
                $response,
                $cache,
                'token-invalid',
                $lang,
                403
            );
        }

        $html = $cache->getPageHtml(
            SiteTokenSubjectResolver::artifactPath(
                $this->privateArtifact,
                $profile,
                $lang
            )
        );
        if ($html === null) {
            return ResponseHelper::errorFragment(
                $response,
                $cache,
                'not-found',
                $lang,
                404
            );
        }
        return ResponseHelper::html($response, $html);
    }
}
