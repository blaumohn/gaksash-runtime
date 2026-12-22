<?php

declare(strict_types=1);

use Gaksash\Runtime\AppBuilder;
use Gaksash\Runtime\AppContext;
use Gaksash\Runtime\ConfigCompiled;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Antworten der Laufzeit auf Anfragen, ohne Webserver: Kontakt (GET und
 * POST), CAPTCHA-Bild, Sprachauswahl und Token-Seite gegen die Fixture
 * tests/fixtures/app-requests. Die Erwartungen halten das Verhalten vor
 * dem Umbau auf die Fassade Runtime fest; derselbe Test lief gegen den
 * Stand davor mit denselben Antworten.
 */
final class RequestBehaviorTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';
    private const CAPTCHA_FIELD = '#name="captcha_id" value="([0-9a-f]+_[0-9]+)"#';

    private string $tempRoot;
    private string $appRoot;
    private AppContext $context;

    protected function setUp(): void
    {
        $tempRoot = sys_get_temp_dir() . '/request-behavior-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0700);
        $this->tempRoot = realpath($tempRoot);
        $this->appRoot = $this->tempRoot . '/app-root';
        (new Filesystem())->mirror(self::FIXTURES . '/app-requests', $this->appRoot);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tempRoot);
    }

    public function testStartPageIsServed(): void
    {
        $response = $this->get($this->app(), '/');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Fertige Startseite aus app-requests', (string) $response->getBody());
    }

    public function testWithoutSupportedLanguageAnswersLanguageSelection(): void
    {
        $response = $this->get($this->app(), '/kontakt', 'fr');

        self::assertSame(300, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('data-lang-select="de"', (string) $response->getBody());
        self::assertStringContainsString('href="?lang=de"', (string) $response->getBody());
    }

    public function testLanguageFromQueryWinsOverHeader(): void
    {
        $response = $this->get($this->app(), '/kontakt?lang=de', 'fr');

        self::assertSame(200, $response->getStatusCode());
    }

    public function testContactFormGetInTwigMode(): void
    {
        $response = $this->get($this->app(), '/kontakt');
        $body = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('<h1>Kontakt</h1>', $body);
        self::assertStringNotContainsString('form-error', $body);
        foreach (['name', 'email', 'message'] as $field) {
            self::assertStringContainsString('<input name="' . $field . '" value="">', $body);
        }
        self::assertMatchesRegularExpression(self::CAPTCHA_FIELD, $body);
        $id = $this->captchaId($body);
        self::assertStringContainsString('<img src="/captcha.png?id=' . $id . '">', $body);
        self::assertNotNull($this->context->captchaService->getChallenge($id));
    }

    public function testContactPostWithValidDataSendsAndShowsConfirmation(): void
    {
        $app = $this->app();
        [$id, $solution] = $this->challenge($app);

        $response = $this->post($app, '/kontakt', $this->values() + [
            'captcha_id' => $id,
            'captcha_answer' => $solution,
        ]);
        $body = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Kontakt: danke', $body);
        self::assertStringContainsString('<p data-sent-name>Erika</p>', $body);
        self::assertStringContainsString('<p data-sent-email>erika@example.invalid</p>', $body);
    }

    public function testContactPostWithMissingFieldAnswersFormWithError(): void
    {
        $app = $this->app();
        [$id, $solution] = $this->challenge($app);

        $response = $this->post($app, '/kontakt', ['message' => ''] + $this->values() + [
            'captcha_id' => $id,
            'captcha_answer' => $solution,
        ]);
        $body = (string) $response->getBody();

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('<p class="form-error">Felder ausfüllen.</p>', $body);
        self::assertStringContainsString('<input name="name" value="Erika">', $body);
        self::assertMatchesRegularExpression(self::CAPTCHA_FIELD, $body);
        self::assertNotSame($id, $this->captchaId($body), 'neue Aufgabe nach Fehler');
    }

    public function testContactPostWithWrongCaptchaAnswerAnswersFormWithError(): void
    {
        $app = $this->app();
        [$id] = $this->challenge($app);

        $response = $this->post($app, '/kontakt', $this->values() + [
            'captcha_id' => $id,
            'captcha_answer' => 'falsch',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString(
            '<p class="form-error">Felder ausfüllen.</p>',
            (string) $response->getBody()
        );
    }

    public function testContactPostWithUnknownRecentCaptchaSuggestsSubmittingAgain(): void
    {
        $response = $this->post($this->app(), '/kontakt', $this->values() + [
            'captcha_id' => bin2hex(random_bytes(16)) . '_' . time(),
            'captcha_answer' => 'abcde',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString(
            '<p class="form-error">Erneut absenden.</p>',
            (string) $response->getBody()
        );
    }

    public function testContactPostWithoutCaptchaAnswersFormWithError(): void
    {
        $response = $this->post($this->app(), '/kontakt', $this->values());

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('Felder ausfüllen.', (string) $response->getBody());
    }

    public function testContactFormAndPostInHtmlMode(): void
    {
        $this->useHtmlContact();
        $app = $this->app();

        $form = $this->get($app, '/kontakt');
        $body = (string) $form->getBody();
        self::assertSame(200, $form->getStatusCode());
        self::assertStringContainsString('Kontakt aus dem Generator', $body);

        $id = $this->captchaId($body);
        $solution = (string) $this->context->captchaService->getChallenge($id)['solution_text'];
        $sent = $this->post($app, '/kontakt', $this->values() + [
            'captcha_id' => $id,
            'captcha_answer' => $solution,
        ]);
        self::assertSame(200, $sent->getStatusCode());
        self::assertStringContainsString('Danke aus dem Generator', (string) $sent->getBody());
        self::assertStringContainsString('Erika', (string) $sent->getBody());
    }

    public function testCaptchaImageForKnownChallenge(): void
    {
        $app = $this->app();
        [$id] = $this->challenge($app);

        $response = $this->get($app, '/captcha.png?id=' . $id);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertStringStartsWith("\x89PNG", (string) $response->getBody());
    }

    public function testCaptchaImageWithoutOrUnknownIdIsNotFound(): void
    {
        $app = $this->app();

        foreach (['/captcha.png', '/captcha.png?id=unbekannt_1'] as $uri) {
            $response = $this->get($app, $uri);
            self::assertSame(404, $response->getStatusCode(), $uri);
            self::assertSame('Not found', (string) $response->getBody(), $uri);
        }
    }

    public function testPrivatePageWithoutTokenIsPublicPage(): void
    {
        $response = $this->get($this->app(), '/privat');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("<main>Öffentliche Seite ohne Token</main>\n", (string) $response->getBody());
    }

    public function testPrivatePageWithValidTokenIsPrivateArtifact(): void
    {
        $app = $this->app();
        $token = $this->context->tokenService->add('profil', null);

        $response = $this->get($app, '/privat?token=' . $token);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame("<main>Privater Inhalt des Profils</main>\n", (string) $response->getBody());
    }

    public function testPrivatePageWithValidTokenAndProfileFromQuery(): void
    {
        $app = $this->app();
        $token = $this->context->tokenService->add('profil', null);

        $response = $this->get($app, '/privat?profile=profil&token=' . $token);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("<main>Privater Inhalt des Profils</main>\n", (string) $response->getBody());
    }

    public function testPrivatePageWithWrongTokenIsForbidden(): void
    {
        $response = $this->get($this->app(), '/privat?token=falsch');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame("<main>Token ungültig</main>\n", (string) $response->getBody());
    }

    public function testPrivatePageWithValidTokenWithoutArtifactIsNotFound(): void
    {
        $app = $this->app();
        $token = $this->context->tokenService->add('ohneinhalt', null);

        $response = $this->get($app, '/privat?token=' . $token);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame("<main>Nicht gefunden</main>\n", (string) $response->getBody());
    }

    /** @return array<string, string> */
    private function values(): array
    {
        return ['name' => 'Erika', 'email' => 'erika@example.invalid', 'message' => 'Hallo'];
    }

    private function app(): App
    {
        $config = new ConfigCompiled($this->appRoot);
        $app = AppBuilder::build($config, $this->appRoot, $this->tempRoot);
        // Zweiter Zugriff auf dieselben Zustandsordner (Token, CAPTCHA).
        $this->context = AppContext::fromConfig($config, $this->appRoot, $this->tempRoot, '');
        return $app;
    }

    /** @return array{0: string, 1: string} CAPTCHA-Kennung und Lösung */
    private function challenge(App $app): array
    {
        $response = $this->get($app, '/kontakt');
        $id = $this->captchaId((string) $response->getBody());
        $challenge = $this->context->captchaService->getChallenge($id);
        self::assertNotNull($challenge);
        return [$id, (string) $challenge['solution_text']];
    }

    private function captchaId(string $html): string
    {
        self::assertSame(1, preg_match(self::CAPTCHA_FIELD, $html, $match), $html);
        return $match[1];
    }

    private function get(App $app, string $uri, string $acceptLanguage = 'de'): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', $uri, ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', $acceptLanguage);
        parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $query);
        return $app->handle($request->withQueryParams($query));
    }

    /** @param array<string, string> $fields */
    private function post(App $app, string $uri, array $fields): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', $uri, ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', 'de')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody((new StreamFactory())->createStream(http_build_query($fields)));
        return $app->handle($request);
    }

    /** Kontakt im Modus html mit den Artefakten aus tests/fixtures/contact-html. */
    private function useHtmlContact(): void
    {
        $filesystem = new Filesystem();
        $filesystem->copy(
            self::FIXTURES . '/contact-html/form.html',
            $this->appRoot . '/var/cache/html/kontakt/de/form.html'
        );
        $filesystem->copy(
            self::FIXTURES . '/contact-html/sent.html',
            $this->appRoot . '/var/cache/html/kontakt/de/sent.html'
        );
        $site = $this->appRoot . '/vorlage/build/site.yaml';
        $yaml = (string) file_get_contents($site);
        $yaml = str_replace(
            "    path: /kontakt\n",
            "    path: /kontakt\n    view: html\n"
                . "    form: kontakt/{lang}/form.html\n"
                . "    sent: kontakt/{lang}/sent.html\n",
            $yaml
        );
        file_put_contents($site, $yaml);
    }
}
