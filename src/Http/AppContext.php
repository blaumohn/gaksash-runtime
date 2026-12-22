<?php

namespace Gaksash\Runtime;

use Gaksash\Runtime\Module\ModuleRegistry;
use Gaksash\Runtime\Task\TaskHandler;
use Gaksash\Runtime\Task\TaskRunner;
use Gaksash\Runtime\Task\Deploy\DeploySwitcher;
use Gaksash\Runtime\Task\Deploy\DeploySwitchTaskHandler;
use Gaksash\Runtime\Task\Publish\PublishTaskHandler;
use Gaksash\Runtime\Task\Token\TokenTaskHandler;
use Gaksash\Runtime\Captcha\CaptchaService;
use Gaksash\Runtime\Mail\MailService;
use Gaksash\Runtime\SiteHtmlCache;
use Gaksash\Runtime\Security\IpHashService;
use Gaksash\Runtime\Security\IpSaltService;
use Gaksash\Runtime\Security\RateLimiter;
use Gaksash\Runtime\Security\SiteTokenSubjectResolver;
use Gaksash\Runtime\Runtime\RuntimeAtomicWriter;
use Gaksash\Runtime\Runtime\RuntimeLockRunner;
use Gaksash\Runtime\Lang\LangResolver;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Gaksash\Runtime\Security\TokenIssuanceService;
use Gaksash\Runtime\Security\TokenService;
use Gaksash\Runtime\Storage\FileStorage;
use Gaksash\Runtime\Templating\TwigFactory;
use Gaksash\Runtime\View\HtmlRuntimePageView;
use Gaksash\Runtime\View\RuntimePageView;
use Gaksash\Runtime\View\TwigRuntimePageView;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * @internal
 */
final class AppContext
{
    public ConfigCompiled $config;
    public LoggerInterface $logger;
    /** Nur, wenn die Vorlagenwurzel templates/ hat. */
    public ?Environment $twig;
    public SiteDefinition $site;
    public RuntimePageView $pageView;
    public SiteHtmlCache $htmlCache;
    public LangResolver $langResolver;
    public ResponseFactoryInterface $responseFactory;
    public TokenService $tokenService;
    public CaptchaService $captchaService;
    public RateLimiter $rateLimiter;
    public IpHashService $ipHashService;
    public MailService $mailService;
    public IpResolver $ipResolver;
    public TaskRunner $taskRunner;
    /** Projektwurzel: var/, aufgelöstes TEMPLATE_PATH. */
    public string $appRoot;
    /** Paketwurzel: Schemas des Gerüsts unter src/resources. */
    public string $packageRoot;
    public string $templateRoot;

    /**
     * @param string $appRoot Projektwurzel (var, TEMPLATE_PATH)
     * @param ?string $packageRoot Paketwurzel (Schemas des Gerüsts);
     *     ohne Wert der Ort dieses Codes
     */
    public static function fromConfig(
        ConfigCompiled $config,
        string $appRoot,
        string $deployRoot,
        string $basePath,
        ?string $packageRoot = null,
    ): self {
        $packageRoot ??= dirname(__DIR__, 2);
        $storage = new FileStorage();
        $lockRunner = new RuntimeLockRunner($appRoot . '/var/state/locks');
        $writer = new RuntimeAtomicWriter();
        $logDir = $config->pipeline() === 'dev'
            ? $appRoot . '/var/log'
            : $deployRoot . '/log';

        $context = new self();
        $context->appRoot = $appRoot;
        $context->packageRoot = $packageRoot;
        $context->templateRoot = TemplateRoot::resolve(
            $appRoot,
            $config->get(TemplateRoot::KEY)
        );
        $context->config = $config;
        $context->logger = AppLogger::create($logDir, $config->get('APP_LOG_CHANNEL'));
        $templateRoot = $context->templateRoot;
        $context->twig = self::buildTwig(
            $templateRoot,
            $appRoot,
            $basePath
        );
        $context->htmlCache = new SiteHtmlCache(
            $storage,
            $appRoot . '/var/cache/html'
        );
        $context->site = SiteDefinition::load(
            $templateRoot,
            $packageRoot
        );
        $context->pageView = self::buildPageView($context);
        $context->langResolver = new LangResolver();
        $context->responseFactory = new ResponseFactory();
        $context->tokenService = new TokenService($storage, $lockRunner, $writer, $appRoot . '/var/state/tokens');
        $context->captchaService = new CaptchaService(
            $storage,
            $lockRunner,
            $writer,
            $appRoot . '/var/tmp/captcha',
            (int) $config->get('CAPTCHA_TTL_SECONDS')
        );
        $context->rateLimiter = new RateLimiter($storage, $lockRunner, $writer, $appRoot . '/var/tmp/ratelimit');
        $ipSaltService = self::buildIpSaltService($storage, $lockRunner, $writer, $appRoot);
        $context->ipHashService = new IpHashService($ipSaltService->resolveSalt());
        $context->mailService = new MailService($config);
        $context->ipResolver = new IpResolver();
        $subjectResolver = new SiteTokenSubjectResolver(
            $context->site,
            $context->htmlCache,
            self::contentLangs($config)
        );
        $handlers = array_merge(
            self::coreTaskHandlers(
                $writer,
                $lockRunner,
                $deployRoot,
                $subjectResolver,
                $context->tokenService
            ),
            (new ModuleRegistry(templateRoot: $templateRoot))->taskHandlers(
                new Runtime($context),
                $context->site->modules()
            )
        );
        $context->taskRunner = new TaskRunner(
            $handlers,
            $appRoot,
            $context->mailService,
            $context->logger,
            $writer
        );

        return $context;
    }

    /**
     * Sprachen aus CONTENT_LANGS, klein geschrieben, ohne Leereinträge.
     *
     * @return list<string>
     */
    private static function contentLangs(ConfigCompiled $config): array
    {
        $raw = strtolower((string) $config->get('CONTENT_LANGS'));
        return array_values(
            array_filter(array_map('trim', explode(',', $raw)))
        );
    }

    /** Twig nur mit <Vorlagenwurzel>/templates; sonst null. */
    private static function buildTwig(
        string $templateRoot,
        string $appRoot,
        string $basePath
    ): ?Environment {
        if (!is_dir($templateRoot . '/templates')) {
            return null;
        }
        $twig = TwigFactory::create($templateRoot . '/templates');
        TwigFactory::configure($twig, $basePath);
        TwigFactory::addGeneratedPath(
            $twig,
            $appRoot . '/var/cache/templates'
        );
        return $twig;
    }

    /**
     * Sprachauswahl und Fehlerseite aus den Artefakten in views, sonst
     * über Twig; ohne Twig und ohne views bricht der Start ab.
     */
    private static function buildPageView(self $context): RuntimePageView
    {
        $views = $context->site->views();
        if ($views !== null) {
            return new HtmlRuntimePageView(
                $context->htmlCache,
                $views['lang_select'],
                $views['error'],
                $views['error_all_langs']
            );
        }
        if ($context->twig === null) {
            throw new \RuntimeException(
                "Vorlage {$context->templateRoot} ohne templates/: "
                    . 'views (lang_select, error) in build/site.yaml '
                    . 'fehlt'
            );
        }
        return new TwigRuntimePageView(
            $context->twig,
            $context->htmlCache
        );
    }

    /**
     * Task-Handler des Kerns; der Deploy braucht sie unabhängig von den
     * Modulen der Site.
     *
     * @return list<TaskHandler>
     */
    private static function coreTaskHandlers(
        RuntimeAtomicWriter $writer,
        RuntimeLockRunner $lockRunner,
        string $deployRoot,
        SiteTokenSubjectResolver $subjectResolver,
        TokenService $tokenService,
    ): array {
        $switcher = new DeploySwitcher($writer, $lockRunner, $deployRoot);
        $issuanceService = new TokenIssuanceService($subjectResolver, $tokenService);
        return [
            new DeploySwitchTaskHandler($switcher, $deployRoot),
            new TokenTaskHandler($issuanceService),
            new PublishTaskHandler($writer),
        ];
    }

    private static function buildIpSaltService(
        FileStorage $storage,
        RuntimeLockRunner $lockRunner,
        RuntimeAtomicWriter $writer,
        string $appRoot
    ): IpSaltService {
        return new IpSaltService(
            $storage,
            $lockRunner,
            $writer,
            $appRoot . '/var/state',
            $appRoot . '/var/tmp/captcha',
            $appRoot . '/var/tmp/ratelimit'
        );
    }
}
