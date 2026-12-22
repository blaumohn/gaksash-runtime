<?php

namespace Gaksash\Runtime\Middleware;

use Gaksash\Runtime\Captcha\CaptchaAnswer;
use Gaksash\Runtime\Lang\ErrorTexts;
use Gaksash\Runtime\ResponseHelper;
use Gaksash\Runtime\Security\ClientIpHash;
use Gaksash\Runtime\View\RuntimePageView;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * CAPTCHA-Prüfung: Die Felder captcha_id und captcha_answer des
 * Anfragekörpers müssen zu einer offenen Challenge dieses Absenders
 * passen. Sonst antwortet die Middleware selbst mit 400 und Fehlerseite;
 * die Route läuft dann nicht. Setzt das Attribut lang voraus
 * (LangMiddleware läuft davor).
 *
 * @internal
 */
final class CaptchaGuardMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly CaptchaAnswer $answer,
        private readonly ClientIpHash $clientIpHash,
        private readonly RuntimePageView $pageView,
        private readonly ResponseFactoryInterface $responseFactory
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $body = $request->getParsedBody();
        $fields = $this->answer->fields(is_array($body) ? $body : []);
        if ($this->answer->isValid($fields, $this->clientIpHash->of($request))) {
            return $handler->handle($request);
        }

        $lang = (string) $request->getAttribute('lang');
        $html = $this->pageView->error(
            $lang,
            ErrorTexts::text('captcha_invalid_title', $lang),
            ErrorTexts::text('captcha_invalid_text', $lang)
        );
        return ResponseHelper::html(
            $this->responseFactory->createResponse(),
            $html,
            400
        );
    }
}
