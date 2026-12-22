<?php

declare(strict_types=1);

use Gaksash\Runtime\AppBuilder;
use Gaksash\Runtime\ConfigCompiled;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Das Kontaktmodul trägt in site.yaml einen Formularnamen (form_name):
 * Felder aus build/<name>.yaml, Meldungen aus contact/<name>.yaml.
 * Fixture: tests/fixtures/app-requests, im Test umbenannt und angepasst.
 */
final class ContactFormNameTest extends TestCase
{
    private string $tempRoot;
    private string $appRoot;

    protected function setUp(): void
    {
        $tempRoot = sys_get_temp_dir() . '/contact-form-name-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0700);
        $this->tempRoot = realpath($tempRoot);
        $this->appRoot = $this->tempRoot . '/app-root';
        (new Filesystem())->mirror(__DIR__ . '/../fixtures/app-requests', $this->appRoot);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tempRoot);
    }

    public function testModuleWithFormNameUsesNamedSchemaAndMessages(): void
    {
        $vorlage = $this->appRoot . '/vorlage';
        rename($vorlage . '/build/contact-form.yaml', $vorlage . '/build/anfrage-form.yaml');
        rename($vorlage . '/contact/contact.yaml', $vorlage . '/contact/anfrage.yaml');
        $this->setFormName('anfrage');

        $app = $this->app();

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/kontakt', ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', 'de');
        $response = $app->handle($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('name="email"', (string) $response->getBody());
    }

    public function testModuleWithFormNameWithoutFilesNamesNameAndPath(): void
    {
        $this->setFormName('anfrage');
        $path = $this->appRoot . '/vorlage/build/anfrage-form.yaml';

        try {
            $this->app();
            self::fail('RuntimeException erwartet');
        } catch (RuntimeException $e) {
            self::assertStringContainsString($path, $e->getMessage());
            self::assertStringContainsString('anfrage', $e->getMessage());
        }
    }

    public function testModuleWithPathCharactersInFormNameAborts(): void
    {
        $this->setFormName('../contact');

        try {
            $this->app();
            self::fail('RuntimeException erwartet');
        } catch (RuntimeException $e) {
            // Das Schema von site.yaml lehnt den Namen schon ab.
            self::assertStringContainsString('site.yaml', $e->getMessage());
            self::assertStringContainsString('form_name', $e->getMessage());
        }
    }

    public function testModuleWithoutFormNameKeepsContactFormYaml(): void
    {
        $app = $this->app();

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/kontakt', ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('Accept-Language', 'de');
        self::assertSame(200, $app->handle($request)->getStatusCode());
    }

    private function setFormName(string $name): void
    {
        $site = $this->appRoot . '/vorlage/build/site.yaml';
        $yaml = (string) file_get_contents($site);
        $yaml = str_replace(
            "    path: /kontakt\n",
            "    path: /kontakt\n    form_name: '{$name}'\n",
            $yaml
        );
        file_put_contents($site, $yaml);
    }

    private function app(): \Slim\App
    {
        return AppBuilder::build(
            new ConfigCompiled($this->appRoot),
            $this->appRoot,
            $this->tempRoot
        );
    }
}
