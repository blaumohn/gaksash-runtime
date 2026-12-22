<?php

namespace Gaksash\Runtime\Module;

use Gaksash\Runtime\Actions\CaptchaPngAction;
use Gaksash\Runtime\Actions\ContactFormAction;
use Gaksash\Runtime\Actions\ContactSubmitAction;
use Gaksash\Runtime\Contact\ContactForm;
use Gaksash\Runtime\Contact\ContactHtmlMarkers;
use Gaksash\Runtime\Contact\ContactMessages;
use Gaksash\Runtime\Contact\ContactView;
use Gaksash\Runtime\Contact\HtmlContactView;
use Gaksash\Runtime\Contact\TwigContactView;
use Gaksash\Runtime\Lang\RequestLangResolver;
use Gaksash\Runtime\Runtime;
use Gaksash\Runtime\Task\TaskHandler;
use Gaksash\Runtime\Templating\TwigFactory;
use Psr\Container\ContainerInterface;
use Slim\Interfaces\RouteCollectorProxyInterface;

/**
 * Kontakt: Formular (GET) und Versand (POST) am erklärten Pfad, dazu
 * das CAPTCHA-Bild unter /captcha.png.
 *
 * @internal
 */
final class ContactModule implements SiteModule
{
    /**
     * @param RouteCollectorProxyInterface<ContainerInterface|null> $routes
     * @param array<string, mixed> $entry Eintrag aus modules in site.yaml
     */
    public function register(
        RouteCollectorProxyInterface $routes,
        Runtime $runtime,
        array $entry
    ): void {
        $path = (string) $entry['path'];
        $langResolver = new RequestLangResolver(
            $runtime->config(),
            $runtime->langResolver()
        );
        $lang = $runtime->lang();
        // form_name N wählt build/N-form.yaml und contact/N.yaml; ohne
        // Angabe gilt N = contact (contact-form.yaml, contact.yaml).
        $name = (string) ($entry['form_name'] ?? ContactForm::DEFAULT_NAME);
        $form = ContactForm::load(
            $runtime->templateRoot(),
            $runtime->packageRoot(),
            $name
        );
        $messages = ContactMessages::load(
            $runtime->templateRoot(),
            $runtime->packageRoot(),
            $form,
            $langResolver->supportedLangs(),
            $name
        );
        $view = self::view($runtime, $entry, $form, $messages);
        $window = (int) $runtime->config()->get('RATE_LIMIT_WINDOW_SECONDS');
        $rateLimitGet = $runtime->rateLimit(
            'contact_get',
            (int) $runtime->config()->get('CAPTCHA_MAX_GET'),
            $window,
            self::rateLimitTexts($messages, $langResolver->supportedLangs())
        );
        $rateLimitPost = $runtime->rateLimit(
            'contact_post',
            (int) $runtime->config()->get('CONTACT_MAX_POST'),
            $window,
            self::rateLimitTexts($messages, $langResolver->supportedLangs())
        );
        $routes->get(
            $path,
            new ContactFormAction($runtime, $form, $messages, $view)
        )
            ->setName('contact.form')
            ->add($rateLimitGet)
            ->add($lang);
        $routes->post(
            $path,
            new ContactSubmitAction($runtime, $form, $messages, $view)
        )
            ->setName('contact.submit')
            ->add($rateLimitPost)
            ->add($lang);
        $routes->get('/captcha.png', new CaptchaPngAction($runtime))
            ->setName('captcha.png');
    }

    /**
     * @param array<string, mixed> $entry Eintrag aus modules in site.yaml
     * @return list<TaskHandler>
     */
    public function taskHandlers(Runtime $runtime, array $entry): array
    {
        return [];
    }

    /**
     * Texte der Ablehnung bei Überschreitung der Grenze aus contact.yaml.
     *
     * @param list<string> $langs
     * @return array<string, array{title: string, text: string}>
     */
    private static function rateLimitTexts(
        ContactMessages $messages,
        array $langs
    ): array {
        $texts = [];
        foreach ($langs as $lang) {
            $texts[$lang] = [
                'title' => $messages->text('rate_limited_title', $lang),
                'text' => $messages->text('rate_limited_text', $lang),
            ];
        }
        return $texts;
    }

    /**
     * Darstellung nach view des Eintrags: html mit den Artefakten form
     * und sent, sonst Twig.
     *
     * @param array<string, mixed> $entry Eintrag aus modules in site.yaml
     */
    private static function view(
        Runtime $runtime,
        array $entry,
        ContactForm $form,
        ContactMessages $messages
    ): ContactView {
        if (($entry['view'] ?? 'twig') !== 'html') {
            $twig = $runtime->twig();
            if ($twig === null) {
                throw new \RuntimeException(
                    "Vorlage {$runtime->templateRoot()} ohne templates/: "
                        . 'Kontakt im Modus twig braucht templates/'
                );
            }
            return new TwigContactView(
                $twig,
                $runtime->htmlCache(),
                $messages,
                $form
            );
        }
        return new HtmlContactView(
            $runtime->htmlCache(),
            new ContactHtmlMarkers($form),
            (string) $entry['form'],
            (string) $entry['sent'],
            TwigFactory::prefixedPath(
                (string) $runtime->config()->get('APP_BASE_PATH'),
                (string) $entry['path']
            )
        );
    }
}
