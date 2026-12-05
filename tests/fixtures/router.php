<?php

// Router für den eingebauten PHP-Server in RunBootstrapTest.
$repo = dirname(__DIR__, 2);

require $repo . '/src/Http/bootstrap.php';

run_bootstrap((string) getenv('APP_ROOT'), $repo . '/vendor');
