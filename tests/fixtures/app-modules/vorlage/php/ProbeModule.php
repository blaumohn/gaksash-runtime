<?php

namespace Fixture\Probe;

use Gaksash\Runtime\Module\SiteModule;
use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\Task\QueuedTask;
use Gaksash\Runtime\Task\TaskHandler;
use Gaksash\Runtime\Task\TaskResult;
use Slim\Interfaces\RouteCollectorProxyInterface;

/**
 * Modul einer Vorlage: Die Route /probe und der Task probe-runtime melden
 * die Typen aller Dienste, die die Fassade Runtime liefert.
 */
final class ProbeModule implements SiteModule
{
    /** @param array<string, mixed> $entry */
    public function register(
        RouteCollectorProxyInterface $routes,
        Runtime $runtime,
        array $entry
    ): void {
        $routes->get('', static function ($request, $response) use ($runtime) {
            $response->getBody()->write(self::report($runtime));
            return $response->withHeader('Content-Type', 'application/json');
        });
    }

    /** @param array<string, mixed> $entry */
    public function taskHandlers(Runtime $runtime, array $entry): array
    {
        return [new ProbeTaskHandler($runtime)];
    }

    /** Typ je Zugriff der Fassade als JSON. */
    public static function report(Runtime $runtime): string
    {
        $types = [];
        foreach (
            [
                'config', 'logger', 'twig', 'site', 'pageView', 'htmlCache',
                'langResolver', 'responseFactory', 'tokens', 'captcha',
                'rateLimiter', 'ipHash', 'mailer', 'ipResolver', 'taskRunner',
                'appRoot', 'packageRoot', 'templateRoot',
            ] as $method
        ) {
            $value = $runtime->$method();
            $types[$method] = is_object($value) ? get_class($value) : $value;
        }
        return json_encode($types, JSON_THROW_ON_ERROR);
    }
}

final class ProbeTaskHandler implements TaskHandler
{
    public function __construct(private readonly Runtime $runtime)
    {
    }

    public function types(): array
    {
        return ['probe-runtime'];
    }

    public function canHandle(string $type): bool
    {
        return $type === 'probe-runtime';
    }

    public function handle(QueuedTask $task, string $appRoot): TaskResult
    {
        return TaskResult::ok(ProbeModule::report($this->runtime));
    }
}
