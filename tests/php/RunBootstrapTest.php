<?php

use Gaksash\Runtime\AppBuilder;
use Gaksash\Runtime\ConfigCompiled;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Startet die Laufzeit gegen eine Kopie des fertigen Artefaktbaums
 * tests/fixtures/app-root, über run_bootstrap (router.php) und über
 * Runtime::run mit dem Composer-Autoload (router-run.php).
 */
final class RunBootstrapTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';
    private const START_TIMEOUT_SECONDS = 10;

    private string $tempRoot;
    private string $appRoot;

    /** @var resource|null */
    private $server = null;

    protected function setUp(): void
    {
        $tempRoot = sys_get_temp_dir() . '/run-bootstrap-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0700);
        $this->tempRoot = realpath($tempRoot);
        // Eine Ebene tiefer: Der Deploy-Root ist der Elternordner des App-Roots.
        $this->appRoot = $this->tempRoot . '/app-root';
        (new Filesystem())->mirror(self::FIXTURES . '/app-root', $this->appRoot);
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }
        (new Filesystem())->remove($this->tempRoot);
    }

    /** @return iterable<string, array{string}> */
    public static function entryRouters(): iterable
    {
        yield 'run_bootstrap' => ['router.php'];
        yield 'Runtime::run' => ['router-run.php'];
    }

    #[DataProvider('entryRouters')]
    public function testEntryServesStartPage(string $router): void
    {
        $port = $this->freePort();
        $this->startServer($port, $router);

        $context = stream_context_create(['http' => [
            // Ohne passende Sprache antwortet / mit der Sprachauswahl (300).
            'header' => 'Accept-Language: de',
            'ignore_errors' => true,
            'timeout' => self::START_TIMEOUT_SECONDS,
        ]]);
        $body = file_get_contents("http://127.0.0.1:{$port}/", false, $context);

        $this->assertNotFalse($body, $this->serverLog());
        $this->assertMatchesRegularExpression(
            '#^HTTP/\S+ 200\b#',
            $http_response_header[0],
            $body . $this->serverLog()
        );
        $this->assertStringContainsString('Fertige Startseite aus app-root', $body);
    }

    /**
     * Ohne var/config/config.json bricht der Start mit der Ausnahme von
     * ConfigCompiled ab: Der Server antwortet 500 ohne Inhalt und meldet
     * die Ausnahme mit dem Pfad der fehlenden Datei, gleich bei beiden
     * Einstiegen.
     */
    #[DataProvider('entryRouters')]
    public function testEntryWithoutCompiledConfigFailsLikeRunBootstrap(string $router): void
    {
        $configPath = $this->appRoot . '/var/config/config.json';
        unlink($configPath);
        $port = $this->freePort();
        $this->startServer($port, $router);

        $context = stream_context_create(['http' => [
            'header' => 'Accept-Language: de',
            'ignore_errors' => true,
            'timeout' => self::START_TIMEOUT_SECONDS,
        ]]);
        $body = file_get_contents("http://127.0.0.1:{$port}/", false, $context);

        $this->assertNotFalse($body, $this->serverLog());
        $this->assertMatchesRegularExpression(
            '#^HTTP/\S+ 500\b#',
            $http_response_header[0],
            $this->serverLog()
        );
        $this->assertSame('', $body);
        $this->assertStringContainsString(
            "Uncaught RuntimeException: Compiled config fehlt: {$configPath}.",
            $this->serverLog()
        );
    }

    public function testBuildFailsWithoutSiteDefinition(): void
    {
        $sitePath = $this->appRoot . '/vorlage/build/site.yaml';
        unlink($sitePath);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($sitePath);

        AppBuilder::build(new ConfigCompiled($this->appRoot), $this->appRoot, $this->tempRoot);
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($socket, 'Kein freier Port');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        return (int) substr(strrchr($name, ':'), 1);
    }

    private function startServer(int $port, string $router): void
    {
        $log = ['file', $this->logPath(), 'a'];
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $this->tempRoot, self::FIXTURES . '/' . $router],
            [1 => $log, 2 => $log],
            $pipes,
            $this->tempRoot,
            ['APP_ROOT' => $this->appRoot] + getenv()
        );
        $this->assertIsResource($server, 'PHP-Server startet nicht');
        $this->server = $server;

        $deadline = microtime(true) + self::START_TIMEOUT_SECONDS;
        while (microtime(true) < $deadline && proc_get_status($server)['running']) {
            $connection = @fsockopen('127.0.0.1', $port);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(50_000);
        }
        $this->fail('PHP-Server nicht erreichbar: ' . $this->serverLog());
    }

    private function logPath(): string
    {
        return $this->tempRoot . '/server.log';
    }

    private function serverLog(): string
    {
        return "\nServer-Log:\n" . (string) @file_get_contents($this->logPath());
    }
}
