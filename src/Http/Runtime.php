<?php

namespace Gaksash\Runtime;

use Gaksash\Runtime\Captcha\CaptchaService;
use Gaksash\Runtime\Lang\LangResolver;
use Gaksash\Runtime\Mail\MailService;
use Gaksash\Runtime\Security\IpHashService;
use Gaksash\Runtime\Security\RateLimiter;
use Gaksash\Runtime\Security\TokenService;
use Gaksash\Runtime\Task\TaskRunner;
use Gaksash\Runtime\View\RuntimePageView;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * Fassade der Laufzeit: Einstieg (run) und die Dienste, die Module einer
 * Vorlage in register und taskHandlers erhalten. Jeder Zugriff liefert den
 * Dienst, den die Laufzeit für die Site gebaut hat.
 */
final class Runtime
{
    /**
     * Startet die Laufzeit: liest die kompilierte Konfiguration aus
     * $appRoot/var/config/config.json und beantwortet die Anfrage. Als
     * Deploy-Root gilt der Elternordner von $appRoot. Den Composer-Autoload
     * bindet der Aufrufer vorher ein.
     */
    public static function run(string $appRoot): void
    {
        $deployRoot = dirname($appRoot);
        $config = new ConfigCompiled($appRoot);
        $app = AppBuilder::build($config, $appRoot, $deployRoot);
        $app->run();
    }

    /** @internal Die Laufzeit baut die Fassade; Vorlagen erhalten sie. */
    public function __construct(private readonly AppContext $context)
    {
    }

    public function config(): ConfigCompiled
    {
        return $this->context->config;
    }

    public function logger(): LoggerInterface
    {
        return $this->context->logger;
    }

    /** Nur, wenn die Vorlagenwurzel templates/ hat, sonst null. */
    public function twig(): ?Environment
    {
        return $this->context->twig;
    }

    public function site(): SiteDefinition
    {
        return $this->context->site;
    }

    public function pageView(): RuntimePageView
    {
        return $this->context->pageView;
    }

    public function htmlCache(): SiteHtmlCache
    {
        return $this->context->htmlCache;
    }

    public function langResolver(): LangResolver
    {
        return $this->context->langResolver;
    }

    public function responseFactory(): ResponseFactoryInterface
    {
        return $this->context->responseFactory;
    }

    public function tokens(): TokenService
    {
        return $this->context->tokenService;
    }

    public function captcha(): CaptchaService
    {
        return $this->context->captchaService;
    }

    public function rateLimiter(): RateLimiter
    {
        return $this->context->rateLimiter;
    }

    public function ipHash(): IpHashService
    {
        return $this->context->ipHashService;
    }

    public function mailer(): MailService
    {
        return $this->context->mailService;
    }

    public function ipResolver(): IpResolver
    {
        return $this->context->ipResolver;
    }

    public function taskRunner(): TaskRunner
    {
        return $this->context->taskRunner;
    }

    /** Projektwurzel: var/, aufgelöstes TEMPLATE_PATH. */
    public function appRoot(): string
    {
        return $this->context->appRoot;
    }

    /** Paketwurzel: Schemas des Gerüsts unter src/resources. */
    public function packageRoot(): string
    {
        return $this->context->packageRoot;
    }

    public function templateRoot(): string
    {
        return $this->context->templateRoot;
    }
}
