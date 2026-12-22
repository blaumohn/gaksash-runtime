<?php

declare(strict_types=1);

use Gaksash\Runtime\AppBuilder;
use Gaksash\Runtime\AppContext;
use Gaksash\Runtime\ConfigCompiled;
use Gaksash\Runtime\Contact\TwigContactView;
use Gaksash\Runtime\Lang\LangResolver;
use Gaksash\Runtime\Lang\RequestLangResolver;
use Gaksash\Runtime\Middleware\LangMiddleware;
use Gaksash\Runtime\Middleware\CaptchaGuardMiddleware;
use Gaksash\Runtime\Middleware\RateLimitMiddleware;
use Gaksash\Runtime\Middleware\TokenGateMiddleware;
use Gaksash\Runtime\Middleware\TokenViewMiddleware;
use Gaksash\Runtime\Module\ModuleRegistry;
use Gaksash\Runtime\Module\SiteModule;
use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\Task\QueuedTask;
use Gaksash\Runtime\Task\TaskHandler;
use Gaksash\Runtime\Task\TaskResult;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Interfaces\RouteCollectorProxyInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Die Fassade Runtime: Ein Modul einer Vorlage erreicht über sie alle
 * Dienste, die AppContext öffentlich anbietet; die öffentlichen Klassen
 * nehmen im Konstruktor Bausteine statt AppContext oder Runtime.
 */
final class RuntimeFacadeTest extends TestCase
{
    /** Eigenschaft von AppContext => Zugriff der Fassade. */
    private const ACCESSORS = [
        'config' => 'config',
        'logger' => 'logger',
        'twig' => 'twig',
        'site' => 'site',
        'pageView' => 'pageView',
        'htmlCache' => 'htmlCache',
        'langResolver' => 'langResolver',
        'responseFactory' => 'responseFactory',
        'tokenService' => 'tokens',
        'captchaService' => 'captcha',
        'rateLimiter' => 'rateLimiter',
        'ipHashService' => 'ipHash',
        'mailService' => 'mailer',
        'ipResolver' => 'ipResolver',
        'taskRunner' => 'taskRunner',
        'appRoot' => 'appRoot',
        'packageRoot' => 'packageRoot',
        'templateRoot' => 'templateRoot',
    ];

    private string $tempRoot;
    private string $appRoot;

    protected function setUp(): void
    {
        $tempRoot = sys_get_temp_dir() . '/runtime-facade-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0700);
        $this->tempRoot = realpath($tempRoot);
        $this->appRoot = $this->tempRoot . '/app-root';
        (new Filesystem())->mirror(__DIR__ . '/../fixtures/app-root', $this->appRoot);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tempRoot);
    }

    public function testEveryPublicServiceOfAppContextIsReachable(): void
    {
        $context = $this->context();
        $runtime = new Runtime($context);

        $properties = array_map(
            static fn (ReflectionProperty $property): string => $property->getName(),
            (new ReflectionClass(AppContext::class))
                ->getProperties(ReflectionProperty::IS_PUBLIC)
        );
        self::assertEqualsCanonicalizing(array_keys(self::ACCESSORS), $properties);

        foreach (self::ACCESSORS as $property => $method) {
            self::assertSame(
                $context->$property,
                $runtime->$method(),
                "Runtime::{$method}() liefert nicht AppContext::\${$property}"
            );
        }
        self::assertSame($this->appRoot . '/vorlage', $runtime->templateRoot());
        self::assertNull($runtime->twig(), 'Vorlage ohne templates/ hat kein Twig');
    }

    public function testModuleOfTemplateGetsFacadeInRegisterAndTaskHandlers(): void
    {
        $runtime = new Runtime($this->context());
        $registry = new ModuleRegistry(['probe' => ProbeModule::class]);
        $entry = ['module' => 'probe', 'path' => '/probe'];

        $module = $registry->module('probe', 0);
        $module->register(AppFactory::create(), $runtime, $entry);
        $handlers = $registry->taskHandlers($runtime, [$entry]);

        self::assertInstanceOf(ProbeModule::class, $module);
        self::assertSame($runtime, $module->registered);
        self::assertCount(1, $handlers);
        self::assertInstanceOf(ProbeTaskHandler::class, $handlers[0]);
        self::assertSame($runtime, $handlers[0]->runtime);
        self::assertInstanceOf(ConfigCompiled::class, $module->registered->config());
        self::assertSame('de', $module->registered->config()->get('CONTENT_LANGS'));
    }

    /**
     * Echter Weg: modules in site.yaml nennt eine Modulklasse der Vorlage;
     * AppBuilder → Routes::register → Routengruppe → register mit Runtime.
     */
    public function testDeclaredModuleGetsFacadeInRouteAndTaskHandler(): void
    {
        $this->useFixture('app-modules');
        $app = AppBuilder::build(
            new ConfigCompiled($this->appRoot),
            $this->appRoot,
            $this->tempRoot
        );
        $context = $this->context();
        $expected = $this->probeReport($context);

        $route = $app->handle($this->request('/probe'));
        self::assertSame(200, $route->getStatusCode());
        self::assertSame(
            'application/json',
            $route->getHeaderLine('Content-Type')
        );
        self::assertSame($expected, json_decode((string) $route->getBody(), true));

        $taskDir = $this->appRoot . '/var/tasks';
        file_put_contents(
            $taskDir . '/20261222T000000Z-probe.ini',
            "[task]\ntype=probe-runtime\ntask_id=probe1\n"
        );
        $dispatch = $app->handle($this->request('/tasks/dispatch'));
        self::assertSame("ok:1\n", (string) $dispatch->getBody());
        $result = (string) file_get_contents($taskDir . '/results/probe1.result');
        self::assertStringStartsWith("ok\n", $result);
        self::assertSame($expected, json_decode(substr($result, 3), true));
    }

    /** @return array<string, mixed> Zugriff => Klasse oder Wert */
    private function probeReport(AppContext $context): array
    {
        $runtime = new Runtime($context);
        $report = [];
        foreach (self::ACCESSORS as $method) {
            $value = $runtime->$method();
            $report[$method] = is_object($value) ? get_class($value) : $value;
        }
        return $report;
    }

    private function request(string $uri): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', $uri, ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', 'de');
    }

    private function useFixture(string $name): void
    {
        (new Filesystem())->remove($this->appRoot);
        (new Filesystem())->mirror(__DIR__ . '/../fixtures/' . $name, $this->appRoot);
    }

    public function testFacadeHasStaticEntryAndNoPublicProperties(): void
    {
        $facade = new ReflectionClass(Runtime::class);

        self::assertSame(
            [],
            $facade->getProperties(ReflectionProperty::IS_PUBLIC)
        );
        self::assertTrue($facade->hasMethod('run'));
        self::assertTrue($facade->getMethod('run')->isStatic());
    }

    /** @return iterable<string, array{class-string}> */
    public static function publicClasses(): iterable
    {
        yield 'TwigContactView' => [TwigContactView::class];
        yield 'LangMiddleware' => [LangMiddleware::class];
        yield 'TokenViewMiddleware' => [TokenViewMiddleware::class];
        yield 'RateLimitMiddleware' => [RateLimitMiddleware::class];
        yield 'CaptchaGuardMiddleware' => [CaptchaGuardMiddleware::class];
        yield 'TokenGateMiddleware' => [TokenGateMiddleware::class];
        yield 'RequestLangResolver' => [RequestLangResolver::class];
    }

    /** @param class-string $class */
    #[\PHPUnit\Framework\Attributes\DataProvider('publicClasses')]
    public function testConstructorTakesBuildingBlocks(string $class): void
    {
        $constructor = (new ReflectionClass($class))->getConstructor();
        self::assertNotNull($constructor);
        self::assertNotSame([], $constructor->getParameters());

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            self::assertInstanceOf(ReflectionNamedType::class, $type);
            self::assertNotContains(
                $type->getName(),
                [AppContext::class, Runtime::class],
                "{$class}: Parameter \${$parameter->getName()}"
            );
        }
    }

    public function testRequestLangResolverWorksFromBuildingBlocks(): void
    {
        $context = $this->context();
        $resolver = new RequestLangResolver($context->config, new LangResolver());
        $request = (new \Slim\Psr7\Factory\ServerRequestFactory())
            ->createServerRequest('GET', '/?lang=de');

        self::assertSame(['de'], $resolver->supportedLangs());
        self::assertSame('de', $resolver->resolve($request));
        self::assertSame(
            'de',
            $resolver->resolve(
                $request->withQueryParams([])
                    ->withHeader('Accept-Language', 'de-DE,de;q=0.9')
            )
        );
        self::assertNull($resolver->resolve(
            $request->withQueryParams(['lang' => 'xx'])
                ->withHeader('Accept-Language', 'fr')
        ));
    }

    public function testLangMiddlewareAnswersLanguageSelectionFromBuildingBlocks(): void
    {
        $context = $this->context();
        $middleware = new LangMiddleware(
            new RequestLangResolver($context->config, $context->langResolver),
            $context->pageView,
            $context->responseFactory
        );
        $request = (new \Slim\Psr7\Factory\ServerRequestFactory())
            ->createServerRequest('GET', '/')
            ->withHeader('Accept-Language', 'fr');
        $handler = new class implements \Psr\Http\Server\RequestHandlerInterface {
            public function handle(
                \Psr\Http\Message\ServerRequestInterface $request
            ): \Psr\Http\Message\ResponseInterface {
                throw new \LogicException('Ohne Sprache darf nichts durchgereicht werden');
            }
        };

        $response = $middleware->process($request, $handler);

        self::assertSame(300, $response->getStatusCode());
    }

    private function context(): AppContext
    {
        return AppContext::fromConfig(
            new ConfigCompiled($this->appRoot),
            $this->appRoot,
            $this->tempRoot,
            ''
        );
    }
}

/** Modul einer Vorlage: merkt sich die Fassade, die es erhält. */
final class ProbeModule implements SiteModule
{
    public ?Runtime $registered = null;

    /**
     * @param RouteCollectorProxyInterface<ContainerInterface|null> $routes
     * @param array<string, mixed> $entry
     */
    public function register(
        RouteCollectorProxyInterface $routes,
        Runtime $runtime,
        array $entry
    ): void {
        $this->registered = $runtime;
    }

    /**
     * @param array<string, mixed> $entry
     * @return list<TaskHandler>
     */
    public function taskHandlers(Runtime $runtime, array $entry): array
    {
        return [new ProbeTaskHandler($runtime)];
    }
}

/** Handler, der die Fassade aus taskHandlers festhält. */
final class ProbeTaskHandler implements TaskHandler
{
    public function __construct(public readonly Runtime $runtime)
    {
    }

    public function types(): array
    {
        return ['probe'];
    }

    public function canHandle(string $type): bool
    {
        return $type === 'probe';
    }

    public function handle(QueuedTask $task, string $appRoot): TaskResult
    {
        return TaskResult::ok('');
    }
}
