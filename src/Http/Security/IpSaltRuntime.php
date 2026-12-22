<?php

namespace Gaksash\Runtime\Security;

use Gaksash\Runtime\Runtime\RuntimeAtomicWriter;
use Gaksash\Runtime\Runtime\RuntimeLockRunner;
use Gaksash\Runtime\Storage\FileStorage;

/**
 * @internal
 */
final class IpSaltRuntime
{
    private IpSaltService $service;

    public function __construct(
        FileStorage $storage,
        RuntimeLockRunner $lockRunner,
        RuntimeAtomicWriter $writer,
        string $stateDir,
        string $captchaDir,
        string $rateLimitDir
    ) {
        $this->service = new IpSaltService(
            $storage,
            $lockRunner,
            $writer,
            $stateDir,
            $captchaDir,
            $rateLimitDir
        );
    }

    public function resolveSalt(): string
    {
        return $this->service->resolveSalt();
    }

    public function resetSalt(): string
    {
        return $this->service->resetSalt();
    }

    public function resolveSaltLocked(): string
    {
        return $this->service->resolveSaltLocked();
    }

    public function resetSaltLocked(): string
    {
        return $this->service->resetSaltLocked();
    }
}
