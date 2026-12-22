<?php

declare(strict_types=1);

use Fixture\Guards\AngebotModule;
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
 * Fall H3: Ein Modul der Vorlage schützt eigene Routen über die Fassade
 * mit rateLimit(), captchaGuard() und tokenGate(), ohne interne Klassen.
 * Fixture: tests/fixtures/app-guards (Fixture\Guards\AngebotModule).
 */
final class RouteGuardsTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';
    private const REMOTE_ADDR = '127.0.0.1';

    private string $tempRoot;
    private string $appRoot;
    private AppContext $context;
    private App $app;

    protected function setUp(): void
    {
        $tempRoot = sys_get_temp_dir() . '/route-guards-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0700);
        $this->tempRoot = realpath($tempRoot);
        $this->appRoot = $this->tempRoot . '/app-root';
        (new Filesystem())->mirror(self::FIXTURES . '/app-guards', $this->appRoot);

        $config = new ConfigCompiled($this->appRoot);
        $this->app = AppBuilder::build($config, $this->appRoot, $this->tempRoot);
        // Zweiter Zugriff auf dieselben Zustandsordner (Token, CAPTCHA).
        $this->context = AppContext::fromConfig($config, $this->appRoot, $this->tempRoot, '');
        AngebotModule::$runs = [];
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tempRoot);
    }

    public function testRateLimitAnswers429WhenSenderExceedsLimit(): void
    {
        foreach ([1, 2] as $round) {
            $response = $this->post('/angebot/rate');
            self::assertSame(200, $response->getStatusCode(), "Anfrage {$round}");
        }

        $response = $this->post('/angebot/rate');

        self::assertSame(429, $response->getStatusCode());
        self::assertStringContainsString(
            'Zu viele Anfragen',
            (string) $response->getBody()
        );
        self::assertSame(2, AngebotModule::$runs['rate'], 'Aktion läuft über der Grenze nicht');
    }

    public function testRateLimitCountsPerKeyAndSender(): void
    {
        $this->post('/angebot/rate');
        $this->post('/angebot/rate');

        self::assertSame(429, $this->post('/angebot/rate')->getStatusCode());
        self::assertSame(
            200,
            $this->post('/angebot/rate', [], 'de', '203.0.113.9')->getStatusCode(),
            'anderer Absender hat eigenen Zähler'
        );
        self::assertSame(
            200,
            $this->post('/angebot/rate-text')->getStatusCode(),
            'anderer Schlüssel hat eigenen Zähler'
        );
    }

    public function testRateLimitUsesOwnTextsWhenGiven(): void
    {
        $this->post('/angebot/rate-text');

        $response = $this->post('/angebot/rate-text');

        self::assertSame(429, $response->getStatusCode());
        $body = (string) $response->getBody();
        self::assertStringContainsString('Eigener Titel', $body);
        self::assertStringContainsString('Eigener Text', $body);
    }

    public function testCaptchaGuardRejectsWrongAnswerAndActionDoesNotRun(): void
    {
        [$id] = $this->challenge();

        $response = $this->post('/angebot/captcha', [
            'captcha_id' => $id,
            'captcha_answer' => 'falsch',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString(
            'Prüfung fehlgeschlagen',
            html_entity_decode((string) $response->getBody())
        );
        self::assertStringNotContainsString('Aktion', (string) $response->getBody());
        self::assertArrayNotHasKey('captcha', AngebotModule::$runs);
    }

    public function testCaptchaGuardRejectsMissingAnswerAndUnknownChallenge(): void
    {
        [$id] = $this->challenge();

        foreach (
            [
                'ohne Felder' => [],
                'ohne Antwort' => ['captcha_id' => $id],
                'ohne ID' => ['captcha_answer' => 'x'],
                'unbekannte ID' => ['captcha_id' => 'abc_1', 'captcha_answer' => 'x'],
            ] as $label => $fields
        ) {
            self::assertSame(
                400,
                $this->post('/angebot/captcha', $fields)->getStatusCode(),
                $label
            );
        }
        self::assertArrayNotHasKey('captcha', AngebotModule::$runs);
    }

    public function testCaptchaGuardPassesCorrectAnswerToAction(): void
    {
        [$id, $solution] = $this->challenge();

        $response = $this->post('/angebot/captcha', [
            'captcha_id' => $id,
            'captcha_answer' => " {$solution} ",
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Aktion captcha lief', (string) $response->getBody());
        self::assertSame(1, AngebotModule::$runs['captcha']);
    }

    public function testTokenGateRejectsMissingAndWrongToken(): void
    {
        foreach (['/angebot/token', '/angebot/token?token=falsch'] as $uri) {
            $response = $this->get($uri);

            self::assertSame(403, $response->getStatusCode(), $uri);
            self::assertSame(
                "<main>Token ungültig</main>\n",
                (string) $response->getBody(),
                $uri
            );
        }
        self::assertArrayNotHasKey('token', AngebotModule::$runs);
    }

    public function testTokenGateRejectsExpiredAndRevokedToken(): void
    {
        $expired = $this->context->tokenService->add('profil', time() - 10);
        self::assertSame(403, $this->get('/angebot/token?token=' . $expired)->getStatusCode());

        $token = $this->context->tokenService->add('profil', null, 'frei');
        self::assertSame(200, $this->get('/angebot/token?token=' . $token)->getStatusCode());
        $this->context->tokenService->revoke('profil', 'frei');

        self::assertSame(403, $this->get('/angebot/token?token=' . $token)->getStatusCode());
    }

    public function testTokenGatePassesValidTokenToRoute(): void
    {
        $token = $this->context->tokenService->add('profil', null);

        foreach (["?token={$token}", "?profile=profil&token={$token}"] as $query) {
            $response = $this->get('/angebot/token' . $query);

            self::assertSame(200, $response->getStatusCode(), $query);
            self::assertSame('Aktion token lief', (string) $response->getBody(), $query);
        }
        self::assertSame(2, AngebotModule::$runs['token']);
    }

    public function testAllThreeGuardsOnOneRoute(): void
    {
        $token = $this->context->tokenService->add('profil', null);
        $good = fn (): array => $this->answered();

        // Token fehlt: 403, obwohl CAPTCHA stimmt.
        self::assertSame(403, $this->post('/angebot/alle', $good())->getStatusCode());
        // CAPTCHA falsch: 400, obwohl der Token stimmt.
        [$id] = $this->challenge();
        self::assertSame(
            400,
            $this->post('/angebot/alle?token=' . $token, ['captcha_id' => $id, 'captcha_answer' => 'x'])
                ->getStatusCode()
        );
        self::assertArrayNotHasKey('alle', AngebotModule::$runs);

        // Beides stimmt: Aktion läuft (dritte Anfrage der Route, Grenze 3 ist erreicht).
        $ok = $this->post('/angebot/alle?token=' . $token, $good());
        self::assertSame(200, $ok->getStatusCode());
        self::assertSame(1, AngebotModule::$runs['alle']);

        // Ratenbegrenzung greift zuerst, auch bei gültiger Anfrage.
        self::assertSame(
            429,
            $this->post('/angebot/alle?token=' . $token, $good())->getStatusCode()
        );
        self::assertSame(1, AngebotModule::$runs['alle']);
    }

    public function testSecondFormWithOwnFieldsRunsBesideContactForm(): void
    {
        $response = $this->post('/angebot/anfrage', [
            'firma' => '  Muster GmbH ',
            'umfang' => 'zehn Stück',
            'name' => 'fremd',
        ]);

        self::assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true);
        self::assertSame(['firma', 'umfang', 'rueckruf'], $body['felder']);
        self::assertSame(
            ['firma' => 'Muster GmbH', 'umfang' => 'zehn Stück', 'rueckruf' => ''],
            $body['werte']
        );

        self::assertSame(
            422,
            $this->post('/angebot/anfrage', ['firma' => 'Muster GmbH'])->getStatusCode(),
            'Pflichtfeld umfang fehlt'
        );

        $contact = $this->get('/kontakt');
        self::assertSame(200, $contact->getStatusCode());
        self::assertStringContainsString('name="email"', (string) $contact->getBody());
        self::assertStringNotContainsString('name="firma"', (string) $contact->getBody());
    }

    /** @return array{captcha_id: string, captcha_answer: string} */
    private function answered(): array
    {
        [$id, $solution] = $this->challenge();
        return ['captcha_id' => $id, 'captcha_answer' => $solution];
    }

    /** @return array{0: string, 1: string} CAPTCHA-Kennung und Lösung */
    private function challenge(): array
    {
        $ipHash = $this->context->ipHashService->hashIp(self::REMOTE_ADDR);
        $challenge = $this->context->captchaService->createChallenge($ipHash);
        return [(string) $challenge['captcha_id'], (string) $challenge['solution_text']];
    }

    private function get(string $uri): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', $uri, ['REMOTE_ADDR' => self::REMOTE_ADDR])
            ->withHeader('Accept-Language', 'de');
        parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $query);
        return $this->app->handle($request->withQueryParams($query));
    }

    /** @param array<string, string> $fields */
    private function post(
        string $uri,
        array $fields = [],
        string $acceptLanguage = 'de',
        string $remoteAddr = self::REMOTE_ADDR
    ): ResponseInterface {
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', $uri, ['REMOTE_ADDR' => $remoteAddr])
            ->withHeader('Accept-Language', $acceptLanguage)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody((new StreamFactory())->createStream(http_build_query($fields)));
        parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $query);
        return $this->app->handle($request->withQueryParams($query));
    }
}
