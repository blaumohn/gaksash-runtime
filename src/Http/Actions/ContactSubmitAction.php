<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\Captcha\CaptchaAnswer;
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
final class ContactSubmitAction
{
    private readonly ClientIpHash $clientIpHash;
    private readonly CaptchaAnswer $captchaAnswer;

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
        $this->captchaAnswer = new CaptchaAnswer($runtime->captcha());
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        // Die Ratenbegrenzung liegt als Middleware an der Route (ContactModule).
        $ipHash = $this->clientIpHash->of($request);

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $captcha = $this->captchaAnswer->fields($data);
        $values = $this->form->extract($data);

        $captchaOk = $this->captchaAnswer->isValid($captcha, $ipHash);

        if (!$this->form->isValid($values) || !$captchaOk) {
            return $this->renderFormError(
                $request,
                $response,
                $ipHash,
                $values,
                $captcha,
                $captchaOk
            );
        }

        $lang = (string) $request->getAttribute('lang');
        $mail = $this->messages->mailMessage($values);
        if (!$this->runtime->mailer()->send($mail)) {
            return $this->renderContactForm(
                $request,
                $response,
                $ipHash,
                $values,
                $this->messages->text('send_failed', $lang),
                500
            );
        }

        $html = $this->view->sent($lang, $values);

        return ResponseHelper::html($response, $html);
    }

    /**
     * @param array<string, string> $values
     * @param array{captcha_id: string, captcha_answer: string} $captcha
     */
    private function renderFormError(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $ipHash,
        array $values,
        array $captcha,
        bool $captchaOk
    ): ResponseInterface {
        $isDeployHint = !$captchaOk
            && $this->isLikelyDeployCase($captcha['captcha_id']);
        $lang = (string) $request->getAttribute('lang');
        $error = $this->messages->text(
            $isDeployHint ? 'session_expired' : 'invalid',
            $lang
        );
        $status = 400;
        return $this->renderContactForm(
            $request,
            $response,
            $ipHash,
            $values,
            $error,
            $status
        );
    }

    private function isLikelyDeployCase(string $captchaId): bool
    {
        $ts = $this->runtime->captcha()->parseIdTimestamp($captchaId);
        if ($ts === null) {
            return false;
        }
        $ttl = (int) $this->runtime->config()->get('CAPTCHA_TTL_SECONDS');
        if ((time() - $ts) > $ttl) {
            return false;
        }
        return $this->runtime->captcha()->getChallenge($captchaId) === null;
    }

    /** @param array<string, string> $values */
    private function renderContactForm(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $ipHash,
        array $values,
        string $error,
        int $status
    ): ResponseInterface {
        $lang = (string) $request->getAttribute('lang');
        $challenge = $this->runtime->captcha()->createChallenge($ipHash);
        $captchaId = $challenge['captcha_id'];
        $captchaUrl = '/captcha.png?id=' . urlencode($captchaId);
        $html = $this->view->form(
            $lang,
            $values,
            $captchaId,
            $captchaUrl,
            $error
        );
        return ResponseHelper::html($response, $html, $status);
    }
}
