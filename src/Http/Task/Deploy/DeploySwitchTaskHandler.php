<?php

namespace Gaksash\Runtime\Task\Deploy;

use Gaksash\Runtime\Task\QueuedTask;
use Gaksash\Runtime\Task\TaskHandler;
use Gaksash\Runtime\Task\TaskResult;

/**
 * @internal
 */
final class DeploySwitchTaskHandler implements TaskHandler
{
    public const TYPE = 'deploy_switch';

    public function __construct(
        private readonly DeploySwitcher $switcher,
        private readonly string $deployRoot,
    ) {
    }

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
        $target = SlotSwitchCommand::fromQueuedTask($task, $this->deployRoot);
        $target->validatePreparedSlots($this->deployRoot);
        $this->switcher->switchTo($target, $task->get('task_id'));
        return TaskResult::ok($this->formatResult($target));
    }

    private function formatResult(SlotSwitchCommand $command): string
    {
        return "app={$command->appLabel()} "
            . "vendor={$command->vendorLabel()} "
            . "pipeline_run_id={$command->pipelineRunId()}";
    }
}
