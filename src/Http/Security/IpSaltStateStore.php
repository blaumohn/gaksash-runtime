<?php

namespace Gaksash\Runtime\Security;

/**
 * @internal
 */
interface IpSaltStateStore
{
    public function readState(): IpSaltState;

    public function writeState(IpSaltState $state): void;
}
