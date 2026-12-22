<?php

namespace Gaksash\Runtime\Lang;

use RuntimeException;

/**
 * Texte der Serverfehlerseite (500) je Sprache, dazu Titel und
 * Meldung der 404-Seite ohne erkannte Sprache und die Ablehnungen von
 * rateLimit() (429) und captchaGuard() (400). Eine Sprache ohne
 * Eintrag hat keinen Ersatz: AppBuilder::build bricht den Start ab.
 *
 * @internal Nur für die CLI (Bauwerkzeug), keine Zusage für Vorlagen.
 */
final class ErrorTexts
{
    /** @var array<string, array<string, string>> Sprache => Texte */
    public const TABLE = [
        'de' => [
            'title' => 'Serverfehler',
            'generic' => 'Ein unerwarteter Fehler ist aufgetreten.',
            'storage' => 'Datei konnte nicht gespeichert werden. '
                . 'Bitte Dateirechte prüfen.',
            'not_found_title' => 'Nicht gefunden',
            'not_found' => 'Die angeforderte Seite wurde '
                . 'nicht gefunden.',
            'rate_limited_title' => 'Zu viele Anfragen',
            'rate_limited_text' => 'Zu viele Anfragen. Bitte später erneut versuchen.',
            'captcha_invalid_title' => 'Prüfung fehlgeschlagen',
            'captcha_invalid_text' => 'Die Antwort auf die Sicherheitsfrage ist falsch oder abgelaufen.',
        ],
        'en' => [
            'title' => 'Server error',
            'generic' => 'An unexpected error has occurred.',
            'storage' => 'The file could not be saved. '
                . 'Please check the file permissions.',
            'not_found_title' => 'Not found',
            'not_found' => 'The requested page was not found.',
            'rate_limited_title' => 'Too many requests',
            'rate_limited_text' => 'Too many requests. Please try again later.',
            'captcha_invalid_title' => 'Check failed',
            'captcha_invalid_text' => 'The answer to the security question is wrong or has expired.',
        ],
        'es' => [
            'title' => 'Error del servidor',
            'generic' => 'Se ha producido un error inesperado.',
            'storage' => 'No se pudo guardar el archivo. '
                . 'Compruebe los permisos del archivo.',
            'not_found_title' => 'No encontrado',
            'not_found' => 'No se ha encontrado la página solicitada.',
            'rate_limited_title' => 'Demasiadas solicitudes',
            'rate_limited_text' => 'Demasiadas solicitudes. Inténtelo de nuevo más tarde.',
            'captcha_invalid_title' => 'Comprobación fallida',
            'captcha_invalid_text' => 'La respuesta a la pregunta de seguridad es incorrecta o ha caducado.',
        ],
        'pt' => [
            'title' => 'Erro do servidor',
            'generic' => 'Ocorreu um erro inesperado.',
            'storage' => 'Não foi possível guardar o ficheiro. '
                . 'Verifique as permissões do ficheiro.',
            'not_found_title' => 'Não encontrado',
            'not_found' => 'A página solicitada não foi encontrada.',
            'rate_limited_title' => 'Demasiados pedidos',
            'rate_limited_text' => 'Demasiados pedidos. Tente novamente mais tarde.',
            'captcha_invalid_title' => 'Verificação falhou',
            'captcha_invalid_text' => 'A resposta à pergunta de segurança está errada ou expirou.',
        ],
    ];

    /** @throws RuntimeException ohne Text für Sprache und Schlüssel */
    public static function text(string $key, string $lang): string
    {
        $text = self::TABLE[$lang][$key] ?? null;
        if ($text === null) {
            throw new RuntimeException(
                "Fehlertexte: kein Text für Schlüssel {$key}"
                    . " in Sprache {$lang}"
            );
        }
        return $text;
    }

    /**
     * @param list<string> $langs
     * @throws RuntimeException für die erste Sprache ohne Eintrag
     */
    public static function assertLanguages(array $langs): void
    {
        foreach ($langs as $lang) {
            if (!isset(self::TABLE[$lang])) {
                throw new RuntimeException(
                    "Fehlertexte: Sprache {$lang} fehlt in "
                        . self::class . '.'
                );
            }
        }
    }
}
