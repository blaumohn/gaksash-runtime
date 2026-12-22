<?php

namespace Fixture\Guards;

use Gaksash\Runtime\Contact\ContactForm;
use Gaksash\Runtime\Module\SiteModule;
use Gaksash\Runtime\Runtime;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Interfaces\RouteCollectorProxyInterface;

/**
 * Modul einer Vorlage nach Fall H3: eigene Routen, geschützt über die
 * Fassade (rateLimit, captchaGuard, tokenGate), ohne interne Klassen.
 * Eine Route je Wächter, dazu /angebot/alle mit allen dreien. Dazu ein
 * zweites Formular angebot (build/angebot-form.yaml) mit eigenen Feldern an
 * /angebot/anfrage, neben dem Kontaktformular.
 */
final class AngebotModule implements SiteModule
{
    /** Wie oft die Aktionen gelaufen sind, je Route. */
    public static array $runs = [];

    /** @param array<string, mixed> $entry */
    public function register(
        RouteCollectorProxyInterface $routes,
        Runtime $runtime,
        array $entry
    ): void {
        $lang = $runtime->lang();
        $form = ContactForm::load(
            $runtime->templateRoot(),
            $runtime->packageRoot(),
            'angebot'
        );

        $routes->post('/anfrage', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($form): ResponseInterface {
            $values = $form->extract((array) $request->getParsedBody());
            $valid = $form->isValid($values);
            $response->getBody()->write((string) json_encode([
                'felder' => array_column($form->fields(), 'name'),
                'gueltig' => $valid,
                'werte' => $values,
            ]));
            return $response->withStatus($valid ? 200 : 422);
        })->add($lang);

        // Slim führt die zuletzt hinzugefügte Middleware zuerst aus.
        $routes->post('/rate', self::action('rate'))
            ->add($runtime->rateLimit('rate', 2, 60))
            ->add($lang);
        $routes->post('/rate-text', self::action('rate-text'))
            ->add($runtime->rateLimit('rate-text', 1, 60, [
                'de' => ['title' => 'Eigener Titel', 'text' => 'Eigener Text'],
            ]))
            ->add($lang);
        $routes->post('/captcha', self::action('captcha'))
            ->add($runtime->captchaGuard())
            ->add($lang);
        $routes->get('/token', self::action('token'))
            ->add($runtime->tokenGate())
            ->add($lang);
        $routes->post('/alle', self::action('alle'))
            ->add($runtime->tokenGate())
            ->add($runtime->captchaGuard())
            ->add($runtime->rateLimit('alle', 3, 60))
            ->add($lang);
    }

    /** @param array<string, mixed> $entry */
    public function taskHandlers(Runtime $runtime, array $entry): array
    {
        return [];
    }

    private static function action(string $name): \Closure
    {
        return static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($name): ResponseInterface {
            self::$runs[$name] = (self::$runs[$name] ?? 0) + 1;
            $response->getBody()->write("Aktion {$name} lief");
            return $response;
        };
    }
}
