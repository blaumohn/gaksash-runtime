<?php

// Router für den eingebauten PHP-Server in RunBootstrapTest: Einstieg über
// Runtime::run und den Composer-Autoload, ohne Pfad im Paket.
$repo = dirname(__DIR__, 2);

require $repo . '/vendor/autoload.php';

\Gaksash\Runtime\Runtime::run((string) getenv('APP_ROOT'));
