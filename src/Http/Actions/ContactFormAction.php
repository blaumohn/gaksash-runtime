<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\Contact\ContactForm;
use Gaksash\Runtime\Contact\ContactMessages;
use Gaksash\Runtime\Contact\ContactView;
use Gaksash\Runtime\ResponseHelper;
use Gaksash\Runtime\Security\ClientIpHash;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final class ContactFormAction
{
    private readonly ClientIpHash $clientIpHash;

    public function __construct(
        private readonly Runtime $runtime,
        private readonly ContactForm $form,
        private readonly ContactMessages $messages,
        private readonly ContactView $view
    ) {
        $this->clientIpHash = new ClientIpHash(
            $runtime->ipResolver(),
            $runtime->ipHash(),
            (bool) $runtime->config()->get('TRUST_PROXY')
        );
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        // Die Ratenbegrenzung liegt als Middleware an der Route (ContactModule).
        return $this->renderForm($request, $response, $this->clientIpHash->of($request), null);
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
