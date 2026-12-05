<?php

use App\Http\AppBuilder;
use App\Http\ConfigCompiled;

function run_bootstrap(string $appRoot, string $vendorDir): void
{
    $deployRoot = dirname($appRoot);
    require $vendorDir . '/autoload.php';

    $config = new ConfigCompiled($appRoot);
    $app = AppBuilder::build($config, $appRoot, $deployRoot);
    $app->run();
}
