<?php

use Gaksash\Runtime\Runtime;

function run_bootstrap(string $appRoot, string $vendorDir): void
{
    require $vendorDir . '/autoload.php';

    Runtime::run($appRoot);
}
