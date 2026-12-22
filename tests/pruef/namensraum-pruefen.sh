#!/bin/sh
# Prüft den Namensraum der Laufzeit über den Composer-Autoload:
# - jede Klasse unter src/Http lädt als Gaksash\Runtime\<Name>,
# - dieselbe Klasse unter dem alten Namensraum (App, Http) existiert nicht (kein Alias).
# Voraussetzung: composer install. Exit 1 mit Liste der Abweichungen.
set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)

exec php -- "$root" <<'PHP'
<?php

$root = $argv[1];
require $root . '/vendor/autoload.php';

$findings = [];
$count = 0;
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/src/Http', FilesystemIterator::SKIP_DOTS)
);
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    if (!preg_match('/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s/m', file_get_contents($file->getPathname()))) {
        continue; // Datei ohne Typdeklaration (etwa Stub mit nur namespace)
    }
    $relative = substr($file->getPathname(), strlen($root . '/src/Http/'), -4);
    if (!preg_match('/^[A-Z]/', $relative)) {
        continue; // Skripte wie bootstrap.php sind keine Klassen
    }
    $name = str_replace('/', '\\', $relative);
    $count++;
    $new = 'Gaksash\\Runtime\\' . $name;
    $old = 'App\\Http\\' . $name;
    if (!class_exists($new) && !interface_exists($new) && !trait_exists($new) && !enum_exists($new)) {
        $findings[] = "$new lädt nicht über den Autoload";
    }
    if (class_exists($old, true) || interface_exists($old, true) || trait_exists($old, true) || enum_exists($old, true)) {
        $findings[] = "$old existiert noch (Alias?)";
    }
}

if ($count === 0) {
    $findings[] = 'keine Klassen unter src/Http gefunden';
}
if ($findings !== []) {
    fwrite(fopen("php://stderr", "w"), implode("\n", $findings) . "\n");
    exit(1);
}
echo "$count Klassen laden als Gaksash\\Runtime\\…, App\\Http\\… besteht nicht.\n";
PHP
