<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\AppContext;
use Gaksash\Runtime\ResponseHelper;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final class PageAction extends Action
{
    public function __construct(
        AppContext $context,
        private readonly string $artifact
    ) {
        parent::__construct($context);
    }

    public function __invoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args
    ): ResponseInterface {
        $lang = (string) $request->getAttribute('lang');
        $path = strtr($this->artifact, [
            '{lang}' => $lang,
            '{slug}' => $args['slug'] ?? '',
        ]);
        $html = $this->context->htmlCache->getPageHtml($path);
        if ($html === null) {
            return $this->notFound($response, $lang);
        }

        return ResponseHelper::html($response, $html);
    }
}
