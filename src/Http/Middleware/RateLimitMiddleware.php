<?php

namespace Gaksash\Runtime\Middleware;

use Gaksash\Runtime\Lang\ErrorTexts;
use Gaksash\Runtime\ResponseHelper;
use Gaksash\Runtime\Security\ClientIpHash;
use Gaksash\Runtime\Security\RateLimiter;
use Gaksash\Runtime\View\RuntimePageView;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Ratenbegrenzung je Absender: höchstens $max Anfragen in
 * $windowSeconds unter dem Schlüssel "{key}_{IP-Hash}"; darüber 429 mit
 * Fehlerseite. Texte der Ablehnung: je Sprache aus $texts, sonst die
 * allgemeinen aus ErrorTexts. Setzt das Attribut lang voraus
 * (LangMiddleware läuft davor).
 *
 * @internal
 */
final class RateLimitMiddleware implements MiddlewareInterface
{
    /**
     * @param array<string, array{title: string, text: string}> $texts
     *        Sprache => Titel und Text der Ablehnung
     */
    public function __construct(
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpHash $clientIpHash,
        private readonly RuntimePageView $pageView,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly string $key,
        private readonly int $max,
        private readonly int $windowSeconds,
        private readonly array $texts = []
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $ipHash = $this->clientIpHash->of($request);
        if (
            $this->rateLimiter->allow(
                $this->key . '_' . $ipHash,
                $this->max,
                $this->windowSeconds
            )
        ) {
            return $handler->handle($request);
        }

        $lang = (string) $request->getAttribute('lang');
        $texts = $this->texts[$lang] ?? [
            'title' => ErrorTexts::text('rate_limited_title', $lang),
            'text' => ErrorTexts::text('rate_limited_text', $lang),
        ];
        $html = $this->pageView->error($lang, $texts['title'], $texts['text']);
        return ResponseHelper::html(
            $this->responseFactory->createResponse(),
            $html,
            429
        );
    }
}
