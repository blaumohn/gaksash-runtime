<?php

declare(strict_types=1);

use Gaksash\Runtime\AppBuilder;
use Gaksash\Runtime\ConfigCompiled;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Kontakt über der Grenze der Ratenbegrenzung (Fixture app-requests mit
 * Grenze 1): GET und POST antworten 429 mit den Texten aus contact.yaml.
 */
final class ContactRateLimitTest extends TestCase
{
    private string $tempRoot;
    private App $app;

    protected function setUp(): void
    {
        $tempRoot = sys_get_temp_dir() . '/contact-rate-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0700);
        $this->tempRoot = realpath($tempRoot);
        $appRoot = $this->tempRoot . '/app-root';
        (new Filesystem())->mirror(__DIR__ . '/../fixtures/app-requests', $appRoot);

        $file = $appRoot . '/var/config/config.json';
        $config = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $config['values']['CAPTCHA_MAX_GET'] = '1';
        $config['values']['CONTACT_MAX_POST'] = '1';
        file_put_contents($file, json_encode($config, JSON_THROW_ON_ERROR));

        $this->app = AppBuilder::build(new ConfigCompiled($appRoot), $appRoot, $this->tempRoot);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tempRoot);
    }

    public function testContactFormGetOverTheLimitAnswers429WithTextsFromContactYaml(): void
    {
        self::assertSame(200, $this->get('/kontakt')->getStatusCode());

        $response = $this->get('/kontakt');

        self::assertSame(429, $response->getStatusCode());
        $this->assertContactTexts((string) $response->getBody());
    }

    public function testContactPostOverTheLimitAnswers429WithTextsFromContactYaml(): void
    {
        self::assertSame(400, $this->post('/kontakt')->getStatusCode());

        $response = $this->post('/kontakt');

        self::assertSame(429, $response->getStatusCode());
        $this->assertContactTexts((string) $response->getBody());
    }

    public function testLimitsOfGetAndPostCountSeparately(): void
    {
        $this->get('/kontakt');

        self::assertSame(400, $this->post('/kontakt')->getStatusCode());
    }

    private function assertContactTexts(string $body): void
    {
        $text = html_entity_decode($body);
        self::assertStringContainsString('Zu viele Anfragen', $text);
        self::assertStringContainsString('Bitte später erneut.', $text);
    }

    private function get(string $uri): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', $uri, ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', 'de');
        return $this->app->handle($request);
    }

    private function post(string $uri): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', $uri, ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', 'de')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody((new StreamFactory())->createStream(http_build_query(['name' => 'Erika'])));
        return $this->app->handle($request);
    }
}
