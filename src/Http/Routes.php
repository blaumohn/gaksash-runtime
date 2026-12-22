<?php

namespace Gaksash\Runtime;

use Gaksash\Runtime\Actions\PageAction;
use Gaksash\Runtime\Actions\TaskAction;
use Gaksash\Runtime\Lang\RequestLangResolver;
use Gaksash\Runtime\Middleware\LangMiddleware;
use Gaksash\Runtime\Middleware\TokenViewMiddleware;
use Gaksash\Runtime\Module\ModuleRegistry;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface;

/**
 * @internal
 */
final class Routes
{
    /**
     * Erklärte Module, dann Seiten, dann /tasks/dispatch (Kern, der
     * Deploy braucht den Aufgabenkanal immer). Ein Modul der Vorlage
     * (Klassenname) meldet seine Wege relativ in einer Routengruppe am
     * erklärten Pfad an; ein Gerüst-Modul meldet sie selbst an.
     */
    public static function register(App $app, AppContext $context): void
    {
        $site = $context->site;
        $runtime = new Runtime($context);
        $modules = new ModuleRegistry(templateRoot: $context->templateRoot);
        foreach ($site->modules() as $index => $entry) {
            $name = (string) $entry['module'];
            $module = $modules->module($name, $index);
            if (!ModuleRegistry::isClassName($name)) {
                $module->register($app, $runtime, $entry);
                continue;
            }
            $app->group(
                (string) $entry['path'],
                static function (
                    RouteCollectorProxyInterface $group
                ) use ($module, $runtime, $entry): void {
                    $module->register($group, $runtime, $entry);
                }
            );
        }

        $lang = new LangMiddleware(
            new RequestLangResolver($context->config, $context->langResolver),
            $context->pageView,
            $context->responseFactory
        );
        foreach ($site->pages() as $page) {
            $path = str_replace('{slug}', '{slug:[A-Za-z0-9_-]+}', $page['path']);
            $route = $app->get($path, new PageAction($context, $page['artifact']));
            if ($page['private_artifact'] !== null) {
                $route->add(new TokenViewMiddleware(
                    $context->tokenService,
                    $context->htmlCache,
                    $context->responseFactory,
                    $page['private_artifact']
                ));
            }
            $route->add($lang);
        }

        $app->get('/tasks/dispatch', new TaskAction($context))
            ->setName('task.dispatch');
    }
}
