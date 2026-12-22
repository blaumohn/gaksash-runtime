<?php

namespace Gaksash\Runtime\Captcha;

/**
 * Antwort auf eine CAPTCHA-Challenge aus den Feldern captcha_id und
 * captcha_answer eines Formulars: lesen und über CaptchaService prüfen.
 *
 * @internal
 */
final class CaptchaAnswer
{
    public function __construct(private readonly CaptchaService $captcha)
    {
    }

    /**
     * @param array<mixed> $data geparster Anfragekörper
     * @return array{captcha_id: string, captcha_answer: string}
     */
    public function fields(array $data): array
    {
        return [
            'captcha_id' => trim((string) ($data['captcha_id'] ?? '')),
            'captcha_answer' => trim((string) ($data['captcha_answer'] ?? '')),
        ];
    }

    /**
     * Leere ID oder Antwort gelten als falsch, ohne den Dienst zu fragen.
     *
     * @param array{captcha_id: string, captcha_answer: string} $fields
     */
    public function isValid(array $fields, string $ipHash): bool
    {
        if ($fields['captcha_id'] === '' || $fields['captcha_answer'] === '') {
            return false;
        }

        return $this->captcha->verify(
            $fields['captcha_id'],
            $fields['captcha_answer'],
            $ipHash
        );
    }
}
