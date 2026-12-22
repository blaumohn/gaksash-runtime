<?php

namespace Gaksash\Runtime\Task\Deploy;

use Gaksash\Runtime\Task\QueuedTask;
use Symfony\Component\Filesystem\Path;

/**
 * @internal
 */
final class SlotSwitchCommand
{
    private function __construct(
        private readonly string $pipelineRunId,
        private readonly SlotEntry $appSlot,
        private readonly SlotEntry $vendorSlot,
        private readonly string $vendorChecksum = '',
    ) {
        if ($pipelineRunId === '') {
            throw new \RuntimeException('Pipeline-Run-ID fehlt.');
        }
    }

    public static function fromQueuedTask(
        QueuedTask $task,
        string $deployRoot,
    ): self {
        $app = SlotEntry::app($task->get('app'));
        $vendor = SlotEntry::vendor($task->get('vendor'));
        $checksum = self::readVendorMeta($deployRoot, $vendor->directory());
        return new self($task->get('pipeline_run_id'), $app, $vendor, $checksum);
    }

    public static function fromParams(
        string $pipelineRunId,
        string $app,
        string $vendor,
    ): self {
        return new self(
            $pipelineRunId,
            SlotEntry::app($app),
            SlotEntry::vendor($vendor),
        );
    }

    private static function readVendorMeta(
        string $deployRoot,
        string $vendorDir,
    ): string {
        $path = Path::join($deployRoot, $vendorDir, '.meta');
        if (!is_file($path)) {
            throw new \RuntimeException(
                "Vendor-Sentinel fehlt: {$path}"
            );
        }

        $data = parse_ini_file($path, true);
        $checksum = $data['vendor']['checksum'] ?? null;
        if (!is_string($checksum) || trim($checksum) === '') {
            throw new \RuntimeException(
                "Vendor-Sentinel ungültig: {$path}"
            );
        }
        return trim($checksum);
    }

    public function pipelineRunId(): string
    {
        return $this->pipelineRunId;
    }

    public function appLabel(): string
    {
        return $this->appSlot->label();
    }

    public function vendorLabel(): string
    {
        return $this->vendorSlot->label();
    }

    public function appRunMarkerPath(): string
    {
        return $this->appSlot->runMarkerPath();
    }

    public function validatePreparedSlots(string $deployRoot): void
    {
        $this->validateAppSlot($deployRoot);
        $this->validateVendorSlot($deployRoot);
    }

    // deploy: Dieses Format wird von HtaccessSlotFile.read_slot() per Regex gelesen.
    // Änderung hier → _APP_SLOT_RE in src/cli/py/deploy/slot_store.py anpassen.
    public function toHtaccess(): string
    {
        $app = $this->appSlot->label();
        return "# deploy-slot: {$app}\n"
            . "RewriteEngine On\n"
            . "RewriteCond %{DOCUMENT_ROOT}/app-{$app}/public/%{REQUEST_URI} -f\n"
            . "RewriteRule ^(.*)$ /app-{$app}/public/\$1 [L]\n"
            . "RewriteRule ^ /app-{$app}/public/index.php [L,QSA]\n";
    }

    private function validateAppSlot(string $deployRoot): void
    {
        $markerPath = $this->appRunMarkerPath();
        $stored = $this->readSentinel(
            Path::join($deployRoot, $markerPath),
            "App-Sentinel",
        );
        if ($stored !== $this->pipelineRunId) {
            throw new \RuntimeException(
                "pipeline_run_id stimmt nicht überein: " . dirname($markerPath)
            );
        }
    }

    private function validateVendorSlot(string $deployRoot): void
    {
        $path = Path::join(
            $deployRoot,
            $this->vendorSlot->directory(),
            '.meta',
        );
        $this->readSentinel($path, "Vendor-Sentinel");
    }

    private function readSentinel(string $fullPath, string $label): string
    {
        if (!is_file($fullPath)) {
            throw new \RuntimeException("{$label} fehlt: {$fullPath}");
        }
        $content = trim((string) file_get_contents($fullPath));
        if ($content === '') {
            throw new \RuntimeException("{$label} leer: {$fullPath}");
        }
        return $content;
    }
}
