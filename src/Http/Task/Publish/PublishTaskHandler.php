<?php

namespace Gaksash\Runtime\Task\Publish;

use Gaksash\Runtime\Runtime\RuntimeAtomicWriter;
use Gaksash\Runtime\Task\QueuedTask;
use Gaksash\Runtime\Task\TaskHandler;
use Gaksash\Runtime\Task\TaskResult;
use Symfony\Component\Filesystem\Path;

/**
 * Task publish: übernimmt den hochgeladenen Inhalt einer Vorlage ohne
 * Deploy. var/tmp/publish/html geht nach var/cache/html,
 * var/tmp/publish/public nach public. Geprüft wird vor dem ersten
 * Schreiben: Im HTML-Staging liegt mindestens eine HTML-Datei, im
 * public-Staging kein Einstieg der App (index.php, .htaccess), und weder
 * var/cache/html noch ein Ordner auf dem Weg zu einer Zieldatei darunter
 * ist ein symbolischer Link (sonst Fehler mit dem Pfad). Das
 * Staging wird danach geleert, auch nach einem Fehler.
 *
 * var/cache/html gehört dem Build: Nachdem alle neuen Dateien geschrieben
 * sind, werden dort alle Dateien gelöscht, die nicht im HTML-Staging
 * liegen (Vergleich über den relativen Pfad), und dabei leer gewordene
 * Unterordner entfernt. Symbolische Links werden nie verfolgt; ein Link
 * außerhalb des Stagings wird selbst entfernt, sein Ziel bleibt. Lässt sich
 * eine Datei nicht löschen, endet der Task mit einem Fehler, der sie nennt.
 * public bleibt unberührt: dort wird nur geschrieben, nie gelöscht.
 *
 * @internal
 */
final class PublishTaskHandler implements TaskHandler
{
    public const TYPE = 'publish';

    private const STAGING_PATH = 'var/tmp/publish';
    private const HTML_STAGING = 'html';
    private const PUBLIC_STAGING = 'public';
    private const HTML_TARGET = 'var/cache/html';
    private const PUBLIC_TARGET = 'public';

    /** Einstieg der App unter public/; das Staging darf ihn nicht ersetzen. */
    private const APP_ENTRY_FILES = ['index.php', '.htaccess'];

    public function __construct(
        private readonly RuntimeAtomicWriter $writer,
    ) {}

    /** @return list<string> */
    public function types(): array
    {
        return [self::TYPE];
    }

    public function canHandle(string $type): bool
    {
        return in_array($type, $this->types(), true);
    }

    public function handle(QueuedTask $task, string $appRoot): TaskResult
    {
        $staging = Path::join($appRoot, self::STAGING_PATH);
        try {
            return $this->publish($staging, $appRoot);
        } finally {
            $this->removeDir($staging);
        }
    }

    private function publish(string $staging, string $appRoot): TaskResult
    {
        $htmlStaging = Path::join($staging, self::HTML_STAGING);
        $publicStaging = Path::join($staging, self::PUBLIC_STAGING);
        $htmlFiles = $this->findFiles($htmlStaging);
        $publicFiles = $this->findFiles($publicStaging);
        $this->checkHtml($htmlStaging, $htmlFiles);
        $this->checkPublic($publicStaging, $publicFiles);
        $htmlTarget = Path::join($appRoot, self::HTML_TARGET);
        $this->checkHtmlTarget($htmlTarget, $htmlStaging, $htmlFiles);

        $this->copyFiles($htmlStaging, $htmlFiles, $htmlTarget);
        $this->copyFiles($publicStaging, $publicFiles, Path::join($appRoot, self::PUBLIC_TARGET));
        $removed = $this->removeStale(
            $htmlTarget,
            $this->relativeSet($htmlStaging, $htmlFiles)
        );
        $html = count($htmlFiles);
        $public = count($publicFiles);
        return TaskResult::ok(
            "Veröffentlicht: {$html} HTML-Datei(en), {$public} public-Datei(en), {$removed} Datei(en) gelöscht"
        );
    }

    /**
     * @param list<string> $files
     * @return array<string, true>
     */
    private function relativeSet(string $staging, array $files): array
    {
        $set = [];
        foreach ($files as $file) {
            $set[$this->relativePath($staging, $file)] = true;
        }
        return $set;
    }

    /**
     * Löscht unter $target alles, dessen relativer Pfad nicht in $keep steht,
     * und entfernt leere Unterordner ($target selbst bleibt).
     *
     * @param array<string, true> $keep
     * @return int Zahl der gelöschten Dateien und Links
     */
    private function removeStale(string $target, array $keep): int
    {
        if (!is_dir($target) || is_link($target)) {
            return 0;
        }
        return $this->pruneDir($target, '', $keep);
    }

    /** @param array<string, true> $keep */
    private function pruneDir(string $dir, string $relative, array $keep): int
    {
        $names = scandir($dir);
        if ($names === false) {
            throw new \RuntimeException("Ordner nicht lesbar: {$dir}");
        }
        $removed = 0;
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            $rel = $relative === '' ? $name : $relative . DIRECTORY_SEPARATOR . $name;
            // Links zuerst: is_dir() folgt Links, der Link selbst ist der Eintrag.
            if (!is_link($path) && is_dir($path)) {
                $removed += $this->pruneDir($path, $rel, $keep);
                if ((scandir($path) ?: []) === ['.', '..'] && !@rmdir($path)) {
                    throw new \RuntimeException("Ordner nicht löschbar: {$path}");
                }
                continue;
            }
            if (isset($keep[$rel])) {
                continue;
            }
            if (!@unlink($path)) {
                throw new \RuntimeException("Überzählige Datei nicht löschbar: {$path}");
            }
            $removed++;
        }
        return $removed;
    }

    /** @param list<string> $files */
    private function checkHtml(string $staging, array $files): void
    {
        foreach ($files as $file) {
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'html') {
                return;
            }
        }
        throw new \RuntimeException("Keine HTML-Dateien in: {$staging}");
    }

    /** @param list<string> $files */
    private function checkPublic(string $staging, array $files): void
    {
        foreach ($files as $file) {
            if (in_array(strtolower(basename($file)), self::APP_ENTRY_FILES, true)) {
                throw new \RuntimeException(
                    'public-Staging enthält Einstieg der App: '
                        . $this->relativePath($staging, $file)
                );
            }
        }
    }

    /**
     * var/cache/html und jeder vorhandene Ordner auf dem Weg zu einer
     * Zieldatei darf kein Link sein: Das Schreiben ginge durch den Link, das
     * Aufräumen entfernte ihn danach oder liefe ins Leere.
     *
     * @param list<string> $files
     */
    private function checkHtmlTarget(string $target, string $staging, array $files): void
    {
        if (is_link($target)) {
            throw new \RuntimeException("var/cache/html ist ein symbolischer Link: {$target}");
        }
        $checked = [];
        foreach ($files as $file) {
            $dir = dirname($this->relativePath($staging, $file));
            while ($dir !== '.' && $dir !== '' && !isset($checked[$dir])) {
                $checked[$dir] = true;
                $path = $target . DIRECTORY_SEPARATOR . $dir;
                if (is_link($path)) {
                    throw new \RuntimeException("Ordner im HTML-Ziel ist ein symbolischer Link: {$path}");
                }
                $dir = dirname($dir);
            }
        }
    }

    /**
     * @param list<string> $files
     */
    private function copyFiles(string $staging, array $files, string $target): void
    {
        foreach ($files as $file) {
            $content = file_get_contents($file);
            if ($content === false) {
                throw new \RuntimeException("Datei nicht lesbar: {$file}");
            }
            $this->writer->writeText(
                Path::join($target, $this->relativePath($staging, $file)),
                $content,
                0644
            );
        }
    }

    /** @return list<string> */
    private function findFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);
        return $files;
    }

    private function relativePath(string $base, string $path): string
    {
        $prefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($path, $prefix)) {
            throw new \RuntimeException("Pfad liegt nicht im Staging: {$path}");
        }
        return substr($path, strlen($prefix));
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                @rmdir($entry->getPathname());
                continue;
            }
            @unlink($entry->getPathname());
        }
        @rmdir($dir);
    }
}
