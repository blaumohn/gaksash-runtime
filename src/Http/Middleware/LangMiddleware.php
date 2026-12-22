<?php

namespace Gaksash\Runtime\Middleware;

use Gaksash\Runtime\Lang\RequestLangResolver;
use Gaksash\Runtime\Url\QueryString;
use Gaksash\Runtime\View\RuntimePageView;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class LangMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RequestLangResolver $langResolver,
        private readonly RuntimePageView $pageView,
        private readonly ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $lang = $this->langResolver->resolve($request);

        if ($lang === null) {
            return $this->langSelectResponse($request);
        }

        return $handler->handle($request->withAttribute('lang', $lang));
    }

    private function langSelectResponse(ServerRequestInterface $request): ResponseInterface
    {
        $html = $this->pageView->langSelect($this->buildLangHrefs($request));

        $response = $this->responseFactory->createResponse(300);
        $response->getBody()->write($html);
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /** @return array<string, string> Sprache => href */
    private function buildLangHrefs(ServerRequestInterface $request): array
    {
        $currentParams = $request->getQueryParams();
        unset($currentParams['lang']);

        $pairs = [];
        foreach ($currentParams as $key => $value) {
            $pairs[] = [(string) $key, (string) $value];
        }

        $hrefs = [];
        foreach ($this->langResolver->supportedLangs() as $lang) {
            $hrefs[$lang] = '?' . QueryString::build([...$pairs, ['lang', $lang]]);
        }
        return $hrefs;
    }
}
