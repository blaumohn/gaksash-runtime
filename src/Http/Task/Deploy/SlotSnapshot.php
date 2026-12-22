<?php

namespace Gaksash\Runtime\Task\Deploy;

/**
 * @internal
 */
final class SlotSnapshot
{
    public function __construct(
        public readonly string $appLabel,
        public readonly string $vendorLabel,
    ) {
    }
}
