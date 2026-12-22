<?php

namespace Gaksash\Runtime;

use Gaksash\Runtime\Captcha\CaptchaAnswer;
use Gaksash\Runtime\Captcha\CaptchaService;
use Gaksash\Runtime\Lang\LangResolver;
use Gaksash\Runtime\Lang\RequestLangResolver;
use Gaksash\Runtime\Mail\MailService;
use Gaksash\Runtime\Middleware\CaptchaGuardMiddleware;
use Gaksash\Runtime\Middleware\LangMiddleware;
use Gaksash\Runtime\Middleware\RateLimitMiddleware;
use Gaksash\Runtime\Middleware\TokenGateMiddleware;
use Gaksash\Runtime\Security\ClientIpHash;
use Gaksash\Runtime\Security\IpHashService;
use Gaksash\Runtime\Security\RateLimiter;
use Gaksash\Runtime\Security\TokenService;
use Gaksash\Runtime\Task\TaskRunner;
use Gaksash\Runtime\View\RuntimePageView;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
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

    /**
     * Sprachwahl für eine Route: setzt das Attribut lang, das die Wächter
     * rateLimit(), captchaGuard() und tokenGate() für ihre Fehlerseiten
     * brauchen, oder antwortet mit der Sprachauswahl (300). Als zuletzt
     * hinzugefügte Middleware läuft sie zuerst.
     */
    public function lang(): MiddlewareInterface
    {
        return new LangMiddleware(
            new RequestLangResolver(
                $this->context->config,
                $this->context->langResolver
            ),
            $this->context->pageView,
            $this->context->responseFactory
        );
    }

    /**
     * Ratenbegrenzung für eine Route: höchstens $max Anfragen je
     * $windowSeconds und Absender (IP-Hash) unter dem Schlüssel $key;
     * darüber 429 mit Fehlerseite. $texts ersetzt je Sprache die
     * allgemeinen Texte der Ablehnung (Sprache => title und text).
     *
     * @param array<string, array{title: string, text: string}> $texts
     */
    public function rateLimit(
        string $key,
        int $max,
        int $windowSeconds,
        array $texts = []
    ): MiddlewareInterface {
        return new RateLimitMiddleware(
            $this->context->rateLimiter,
            $this->clientIpHash(),
            $this->context->pageView,
            $this->context->responseFactory,
            $key,
            $max,
            $windowSeconds,
            $texts
        );
    }

    /**
     * CAPTCHA-Prüfung für eine Route: falsche, fehlende oder abgelaufene
     * Antwort (captcha_id, captcha_answer) lehnt sie selbst mit 400 ab; die
     * Route läuft dann nicht.
     */
    public function captchaGuard(): MiddlewareInterface
    {
        return new CaptchaGuardMiddleware(
            new CaptchaAnswer($this->context->captchaService),
            $this->clientIpHash(),
            $this->context->pageView,
            $this->context->responseFactory
        );
    }

    /**
     * Token-Wächter für eine Route: verlangt einen gültigen Token
     * (Query-Parameter token). Fehlender oder falscher Token ergibt 403 mit
     * dem Fragment token-invalid, ein gültiger erreicht die Route.
     */
    public function tokenGate(): MiddlewareInterface
    {
        return new TokenGateMiddleware(
            $this->context->tokenService,
            $this->context->htmlCache,
            $this->context->responseFactory
        );
    }

    private function clientIpHash(): ClientIpHash
    {
        return new ClientIpHash(
            $this->context->ipResolver,
            $this->context->ipHashService,
            (bool) $this->context->config->get('TRUST_PROXY')
        );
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
