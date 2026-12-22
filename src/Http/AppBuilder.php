<?php

namespace Gaksash\Runtime;

use Gaksash\Runtime\Lang\ErrorTexts;
use Gaksash\Runtime\Lang\RequestLangResolver;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;

/**
 * @internal Nur für die CLI (Bauwerkzeug), keine Zusage für Vorlagen.
 */
final class AppBuilder
{
    /**
     * @param string $appRoot Projektwurzel (var, TEMPLATE_PATH)
     * @param ?string $packageRoot Paketwurzel (Schemas des Gerüsts);
     *     ohne Wert der Ort dieses Codes
     */
    public static function build(
        ConfigCompiled $config,
        string $appRoot,
        string $deployRoot,
        ?string $packageRoot = null
    ): App {
        $basePath = self::resolveBasePath($config->get('APP_BASE_PATH'));
        $context = AppContext::fromConfig(
            $config,
            $appRoot,
            $deployRoot,
            $basePath,
            $packageRoot
        );

        $app = SlimAppFactory::create();
        $app->addBodyParsingMiddleware();

        if ($basePath !== '') {
            $app->setBasePath($basePath);
        }

        // Ohne Sprache startet die App nicht, auch ohne Kontakt-Modul,
        // und nicht mit einer Sprache ohne Fehlertexte.
        $langs = (new RequestLangResolver($context->config, $context->langResolver))
            ->supportedLangs();
        ErrorTexts::assertLanguages($langs);

        Routes::register($app, $context);

        $app->addRoutingMiddleware();

        $isDev = strtolower($config->pipeline()) === 'dev';
        $errorMiddleware = $app->addErrorMiddleware($isDev, true, true);
        $errorMiddleware->setDefaultErrorHandler(new ErrorHandler($context));

        return $app;
    }

    private static function resolveBasePath(mixed $raw): string
    {
        $value = trim((string) $raw);
        if ($value === '' || $value === '/') {
            return '';
        }
        return '/' . trim($value, '/');
    }
}
