<?php

namespace Gaksash\Runtime\Task\Deploy;

use Gaksash\Runtime\Runtime\RuntimeAtomicWriter;
use Gaksash\Runtime\Runtime\RuntimeLockRunner;

/**
 * @internal
 */
final class DeploySwitcher
{
    public function __construct(
        private readonly RuntimeAtomicWriter $writer,
        private readonly RuntimeLockRunner $lockRunner,
        private readonly string $deployRoot,
    ) {
    }

    public function switchTo(SlotSwitchCommand $command, string $taskId): void
    {
        $reader = new CurrentSlotReader($this->deployRoot);
        $slotBefore = $reader->readCurrent();
        $historyWriter = new DeployHistoryWriter($this->writer, $this->deployRoot);
        $operation = $this->buildSwitchOperation($command, $taskId, $slotBefore, $historyWriter);
        $this->lockRunner->runWithLock('deploy-switch', $operation);
    }

    private function buildSwitchOperation(
        SlotSwitchCommand $command,
        string $taskId,
        ?SlotSnapshot $slotBefore,
        DeployHistoryWriter $historyWriter,
    ): \Closure {
        return function () use ($command, $taskId, $slotBefore, $historyWriter): void {
            $this->writer->writeText(
                $this->deployRoot . '/.htaccess',
                $command->toHtaccess(),
                0644,
            );
            $historyWriter->record(
                DeployEvent::fromSwitch($command, $taskId, $slotBefore),
            );
        };
    }
}
