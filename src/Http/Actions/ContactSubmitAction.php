<?php

namespace Gaksash\Runtime\Actions;

use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\Contact\ContactForm;
use Gaksash\Runtime\Contact\ContactMessages;
use Gaksash\Runtime\Contact\ContactView;
use Gaksash\Runtime\ResponseHelper;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ContactSubmitAction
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
        $trustProxy = (bool) $this->runtime->config()->get('TRUST_PROXY');
        $ip = $this->runtime->ipResolver()->resolve($request, $trustProxy);
        $ipHash = $this->runtime->ipHash()->hashIp($ip);

        $window = (int) $this->runtime->config()->get('RATE_LIMIT_WINDOW_SECONDS');
        $maxPost = (int) $this->runtime->config()->get('CONTACT_MAX_POST');

        if (!$this->runtime->rateLimiter()->allow('contact_post_' . $ipHash, $maxPost, $window)) {
            return $this->renderRateLimit($request, $response);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $captcha = $this->extractFormData($data);
        $values = $this->form->extract($data);

        $captchaOk = $this->isCaptchaValid($captcha, $ipHash);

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

    private function renderRateLimit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $lang = (string) $request->getAttribute('lang');
        $html = $this->runtime->pageView()->error(
            $lang,
            $this->messages->text('rate_limited_title', $lang),
            $this->messages->text('rate_limited_text', $lang)
        );
        return ResponseHelper::html($response, $html, 429);
    }

    /**
     * @param array<mixed> $data
     * @return array{captcha_id: string, captcha_answer: string}
     */
    private function extractFormData(array $data): array
    {
        return [
            'captcha_id' => trim((string) ($data['captcha_id'] ?? '')),
            'captcha_answer' => trim((string) ($data['captcha_answer'] ?? '')),
        ];
    }

    /** @param array{captcha_id: string, captcha_answer: string} $form */
    private function isCaptchaValid(array $form, string $ipHash): bool
    {
        if ($form['captcha_id'] === '' || $form['captcha_answer'] === '') {
            return false;
        }

        return $this->runtime->captcha()->verify(
            $form['captcha_id'],
            $form['captcha_answer'],
            $ipHash
        );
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
