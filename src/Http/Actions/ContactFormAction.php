<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\Contact\ContactForm;
use Gaksash\Runtime\Contact\ContactMessages;
use Gaksash\Runtime\Contact\ContactView;
use Gaksash\Runtime\ResponseHelper;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ContactFormAction
{
    public function __construct(
        private readonly Runtime $runtime,
        private readonly ContactForm $form,
        private readonly ContactMessages $messages,
        private readonly ContactView $view
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $ipHash = $this->resolveIpHash($request);

        if ($this->isRateLimited($ipHash)) {
            return $this->renderError($request, $response, 429);
        }

        return $this->renderForm($request, $response, $ipHash, null);
    }

    private function resolveIpHash(ServerRequestInterface $request): string
    {
        $trustProxy = (bool) $this->runtime->config()->get('TRUST_PROXY');
        $ip = $this->runtime->ipResolver()->resolve($request, $trustProxy);
        return $this->runtime->ipHash()->hashIp($ip);
    }

    private function isRateLimited(string $ipHash): bool
    {
        $window = (int) $this->runtime->config()->get('RATE_LIMIT_WINDOW_SECONDS');
        $maxGet = (int) $this->runtime->config()->get('CAPTCHA_MAX_GET');
        return !$this->runtime->rateLimiter()->allow('contact_get_' . $ipHash, $maxGet, $window);
    }

    private function renderError(ServerRequestInterface $request, ResponseInterface $response, int $status): ResponseInterface
    {
        $lang = (string) $request->getAttribute('lang');
        $html = $this->runtime->pageView()->error(
            $lang,
            $this->messages->text('rate_limited_title', $lang),
            $this->messages->text('rate_limited_text', $lang)
        );
        return ResponseHelper::html($response, $html, $status);
    }

    private function renderForm(ServerRequestInterface $request, ResponseInterface $response, string $ipHash, ?string $error): ResponseInterface
    {
        $lang = (string) $request->getAttribute('lang');
        $challenge = $this->runtime->captcha()->createChallenge($ipHash);
        $captchaId = $challenge['captcha_id'];
        $captchaUrl = '/captcha.png?id=' . urlencode($captchaId);
        $html = $this->view->form(
            $lang,
            $this->form->emptyValues(),
            $captchaId,
            $captchaUrl,
            $error
        );
        return ResponseHelper::html($response, $html);
    }
}
