<?php

declare(strict_types=1);

namespace App\Tests\Task;

use Gaksash\Runtime\Runtime\RuntimeAtomicWriter;
use Gaksash\Runtime\Task\Publish\PublishTaskHandler;
use Gaksash\Runtime\Task\QueuedTask;
use Gaksash\Runtime\Task\QueuedTaskFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublishTaskHandlerTest extends TestCase
{
    private const HTML = '/var/tmp/publish/html';
    private const PUBLIC = '/var/tmp/publish/public';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/publish-handler-' . bin2hex(random_bytes(4));
        foreach ([self::HTML, self::PUBLIC, '/var/cache/html', '/public'] as $dir) {
            mkdir($this->root . $dir, 0775, true);
        }
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->root);
    }

    public function testCanHandlePublishType(): void
    {
        $handler = $this->makeHandler();
        $this->assertTrue($handler->canHandle('publish'));
        $this->assertFalse($handler->canHandle('token_add'));
    }

    public function testPublishesHtmlFilesToCache(): void
    {
        $this->put(self::HTML . '/home/de/index.html', '<html>A</html>');
        $this->put(self::HTML . '/home/en/index.html', '<html>B</html>');

        $result = $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertTrue($result->success);
        $this->assertStringEqualsFile($this->root . '/var/cache/html/home/de/index.html', '<html>A</html>');
        $this->assertStringEqualsFile($this->root . '/var/cache/html/home/en/index.html', '<html>B</html>');
    }

    public function testPublishesPublicFilesIncludingBinary(): void
    {
        $binary = "\x89PNG\r\n\x1a\n\x00\xff";
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put(self::PUBLIC . '/_astro/app.abc.js', 'js');
        $this->put(self::PUBLIC . '/media/bild.png', $binary);

        $result = $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertTrue($result->success);
        $this->assertStringEqualsFile($this->root . '/public/_astro/app.abc.js', 'js');
        $this->assertStringEqualsFile($this->root . '/public/media/bild.png', $binary);
    }

    public function testResultBodyContainsFileCounts(): void
    {
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put(self::PUBLIC . '/a.css', 'a');
        $this->put(self::PUBLIC . '/b.css', 'b');

        $result = $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertStringContainsString('1 HTML', $result->body);
        $this->assertStringContainsString('2 public', $result->body);
    }

    public function testCleansStagingAfterPublish(): void
    {
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put(self::PUBLIC . '/a.css', 'a');

        $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertDirectoryDoesNotExist($this->root . '/var/tmp/publish');
    }

    public function testFailsWhenHtmlStagingIsEmpty(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Keine HTML-Dateien');
        $this->makeHandler()->handle($this->makeTask(), $this->root);
    }

    public function testFailsWithoutHtmlAndLeavesPublicUnchanged(): void
    {
        $this->put(self::PUBLIC . '/a.css', 'neu');
        $this->put('/public/a.css', 'alt');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Keine HTML-Dateien', $e->getMessage());
        }

        $this->assertStringEqualsFile($this->root . '/public/a.css', 'alt');
        $this->assertDirectoryDoesNotExist($this->root . '/var/tmp/publish');
    }

    #[DataProvider('appEntryProvider')]
    public function testRejectsAppEntryInPublicStaging(string $entry): void
    {
        $this->put(self::HTML . '/index.html', '<html>neu</html>');
        $this->put('/var/cache/html/index.html', '<html>alt</html>');
        $this->put(self::PUBLIC . '/a.css', 'neu');
        $this->put('/public/a.css', 'alt');
        $this->put(self::PUBLIC . '/' . $entry, 'boese');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Einstieg der App', $e->getMessage());
        }

        $this->assertStringEqualsFile($this->root . '/public/a.css', 'alt');
        $this->assertFileDoesNotExist($this->root . '/public/' . $entry);
        $this->assertStringEqualsFile($this->root . '/var/cache/html/index.html', '<html>alt</html>');
        $this->assertDirectoryDoesNotExist($this->root . '/var/tmp/publish');
    }

    /** @return array<string, array{string}> */
    public static function appEntryProvider(): array
    {
        return [
            'index.php' => ['index.php'],
            '.htaccess' => ['.htaccess'],
            'Groß geschrieben' => ['INDEX.PHP'],
            'in Unterordner' => ['media/.htaccess'],
        ];
    }

    public function testRemovesStaleHtmlFilesIncludingSubfolders(): void
    {
        $this->put(self::HTML . '/index.html', '<html>neu</html>');
        $this->put('/var/cache/html/index.html', '<html>alt</html>');
        $this->put('/var/cache/html/angebot/privat/kundin.de.html', 'weg');
        $this->put('/var/cache/html/start.html', 'weg');

        $result = $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertTrue($result->success);
        $this->assertStringEqualsFile($this->root . '/var/cache/html/index.html', '<html>neu</html>');
        $this->assertFileDoesNotExist($this->root . '/var/cache/html/angebot/privat/kundin.de.html');
        $this->assertFileDoesNotExist($this->root . '/var/cache/html/start.html');
        $this->assertSame(['index.html'], $this->listFiles($this->root . '/var/cache/html'));
    }

    public function testRemovesEmptiedFoldersButKeepsHtmlRoot(): void
    {
        $this->put(self::HTML . '/home/index.html', '<html/>');
        $this->put('/var/cache/html/angebot/privat/kundin.de.html', 'weg');

        $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertDirectoryDoesNotExist($this->root . '/var/cache/html/angebot');
        $this->assertDirectoryExists($this->root . '/var/cache/html/home');
        $this->assertDirectoryExists($this->root . '/var/cache/html');
    }

    public function testKeepsHtmlRootWhenNothingElseRemains(): void
    {
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put('/var/cache/html/a/b.html', 'weg');

        $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertSame(['index.html'], $this->listFiles($this->root . '/var/cache/html'));
    }

    public function testResultBodyContainsRemovedCount(): void
    {
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put('/var/cache/html/a.html', 'weg');
        $this->put('/var/cache/html/x/b.html', 'weg');

        $result = $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertStringContainsString('1 HTML', $result->body);
        $this->assertStringContainsString('0 public', $result->body);
        $this->assertStringContainsString('2 Datei(en) gelöscht', $result->body);
    }

    public function testLeavesPublicFilesOutsideStagingUntouched(): void
    {
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put(self::PUBLIC . '/neu.css', 'neu');
        $this->put('/public/index.php', 'einstieg');
        $this->put('/public/fremd/datei.txt', 'fremd');

        $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertStringEqualsFile($this->root . '/public/index.php', 'einstieg');
        $this->assertStringEqualsFile($this->root . '/public/fremd/datei.txt', 'fremd');
        $this->assertStringEqualsFile($this->root . '/public/neu.css', 'neu');
    }

    public function testDeletesNothingWhenAppEntryInPublicStaging(): void
    {
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put('/var/cache/html/alt.html', 'bleibt');
        $this->put(self::PUBLIC . '/index.php', 'boese');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException) {
        }

        $this->assertStringEqualsFile($this->root . '/var/cache/html/alt.html', 'bleibt');
    }

    public function testDeletesNothingWhenHtmlStagingIsEmpty(): void
    {
        $this->put('/var/cache/html/alt.html', 'bleibt');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException) {
        }

        $this->assertStringEqualsFile($this->root . '/var/cache/html/alt.html', 'bleibt');
    }

    public function testDeletesNothingWhenWritingAFileFails(): void
    {
        $this->put(self::HTML . '/a.html', 'a');
        // b/c.html braucht den Ordner b, an dessen Stelle liegt eine Datei.
        $this->put(self::HTML . '/b/c.html', 'c');
        $this->put('/var/cache/html/b', 'datei statt ordner');
        $this->put('/var/cache/html/alt.html', 'bleibt');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }

        $this->assertStringEqualsFile($this->root . '/var/cache/html/alt.html', 'bleibt');
    }

    public function testFailsNamingFileWhenStaleFileCannotBeDeleted(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('Als root lässt sich das Löschen nicht verhindern.');
        }
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put('/var/cache/html/gesperrt/alt.html', 'bleibt');
        chmod($this->root . '/var/cache/html/gesperrt', 0555);

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('gesperrt/alt.html', $e->getMessage());
        } finally {
            chmod($this->root . '/var/cache/html/gesperrt', 0775);
        }
    }

    public function testRemovesStaleSymlinkButNotItsTarget(): void
    {
        $outside = $this->root . '/ausserhalb';
        mkdir($outside . '/ordner', 0775, true);
        file_put_contents($outside . '/datei.txt', 'ziel');
        file_put_contents($outside . '/ordner/innen.txt', 'innen');
        $this->put(self::HTML . '/index.html', '<html/>');
        symlink($outside . '/datei.txt', $this->root . '/var/cache/html/dateilink.html');
        symlink($outside . '/ordner', $this->root . '/var/cache/html/ordnerlink');

        $result = $this->makeHandler()->handle($this->makeTask(), $this->root);

        $this->assertTrue($result->success);
        $this->assertFalse(is_link($this->root . '/var/cache/html/dateilink.html'));
        $this->assertFalse(is_link($this->root . '/var/cache/html/ordnerlink'));
        $this->assertStringEqualsFile($outside . '/datei.txt', 'ziel');
        $this->assertStringEqualsFile($outside . '/ordner/innen.txt', 'innen');
        $this->assertStringContainsString('2 Datei(en) gelöscht', $result->body);
    }

    public function testFailsWhenHtmlRootIsSymlink(): void
    {
        $outside = $this->root . '/ausserhalb';
        mkdir($outside, 0775, true);
        file_put_contents($outside . '/alt.html', 'alt');
        $this->removeDir($this->root . '/var/cache/html');
        symlink($outside, $this->root . '/var/cache/html');
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put(self::PUBLIC . '/neu.css', 'neu');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($this->root . '/var/cache/html', $e->getMessage());
        }

        $this->assertSame(['alt.html'], $this->listFiles($outside));
        $this->assertStringEqualsFile($outside . '/alt.html', 'alt');
        $this->assertFileDoesNotExist($this->root . '/public/neu.css');
        $this->assertDirectoryDoesNotExist($this->root . '/var/tmp/publish');
    }

    public function testFailsWhenFolderOnPathToTargetIsSymlink(): void
    {
        $outside = $this->root . '/ausserhalb';
        mkdir($outside, 0775, true);
        file_put_contents($outside . '/x.html', 'aussen');
        $this->put(self::HTML . '/index.html', '<html>neu</html>');
        $this->put(self::HTML . '/angebot/x.html', 'neu');
        $this->put('/var/cache/html/index.html', '<html>alt</html>');
        $this->put('/var/cache/html/alt.html', 'bleibt');
        symlink($outside, $this->root . '/var/cache/html/angebot');

        try {
            $this->makeHandler()->handle($this->makeTask(), $this->root);
            $this->fail('Erwartete Ausnahme fehlt');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($this->root . '/var/cache/html/angebot', $e->getMessage());
        }

        $this->assertStringEqualsFile($outside . '/x.html', 'aussen');
        $this->assertTrue(is_link($this->root . '/var/cache/html/angebot'));
        $this->assertStringEqualsFile($this->root . '/var/cache/html/index.html', '<html>alt</html>');
        $this->assertStringEqualsFile($this->root . '/var/cache/html/alt.html', 'bleibt');
    }

    public function testFailsWhenDeepFolderOnPathToTargetIsSymlink(): void
    {
        $outside = $this->root . '/ausserhalb';
        mkdir($outside, 0775, true);
        $this->put(self::HTML . '/index.html', '<html/>');
        $this->put(self::HTML . '/a/b/x.html', 'neu');
        mkdir($this->root . '/var/cache/html/a', 0775, true);
        symlink($outside, $this->root . '/var/cache/html/a/b');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($this->root . '/var/cache/html/a/b');
        $this->makeHandler()->handle($this->makeTask(), $this->root);
    }

    /** @return list<string> */
    private function listFiles(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $files[] = substr($file->getPathname(), strlen($dir) + 1);
        }
        sort($files);
        return $files;
    }

    private function put(string $relative, string $content): void
    {
        $path = $this->root . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $content);
    }

    private function makeHandler(): PublishTaskHandler
    {
        return new PublishTaskHandler(new RuntimeAtomicWriter());
    }

    private function makeTask(): QueuedTask
    {
        $file = $this->root . '/task.ini';
        file_put_contents($file, "[task]\ntype = publish\n");
        return QueuedTaskFile::load($file);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
