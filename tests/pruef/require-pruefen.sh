#!/bin/sh
# Prüft, dass jede fremde Klasse in src zu einem Paket aus require gehört
# und require keines der verbotenen CLI-/Build-Pakete nennt.
# Voraussetzung: composer install. Exit 1 mit Liste der Funde.
set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)

exec php -- "$root" <<'PHP'
<?php

$root = $argv[1];
$forbidden = [
    'symfony/console',
    'symfony/process',
    'symfony/config',
    'league/commonmark',
    'pipeline-config-spec/lib',
];

function readJson(string $path): array
{
    $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;
    if (!is_array($data)) {
        file_put_contents('php://stderr', "Nicht lesbar (composer install gelaufen?): $path\n");
        exit(2);
    }
    return $data;
}

/** Namen aus use-Anweisungen und voll qualifizierte Namen einer Datei. */
function referencedNames(string $path): array
{
    $skip = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
    $tokens = array_values(array_filter(
        PhpToken::tokenize(file_get_contents($path), TOKEN_PARSE),
        fn (PhpToken $token): bool => !$token->is($skip),
    ));
    $names = [];
    for ($i = 0; $i < count($tokens); $i++) {
        $token = $tokens[$i];
        if ($token->is(T_NAME_FULLY_QUALIFIED)) {
            $names[] = [ltrim($token->text, '\\'), $token->line];
            continue;
        }
        if (!$token->is(T_USE) || $tokens[$i + 1]->text === '(') {
            continue;
        }
        // use function/const importiert keine Klassen.
        if ($tokens[$i + 1]->is([T_FUNCTION, T_CONST])) {
            while (!in_array($tokens[$i]->text, [';', '{'], true)) {
                $i++;
            }
            continue;
        }
        $prefix = '';
        $alias = false;
        for ($i++; $tokens[$i]->text !== ';'; $i++) {
            $part = $tokens[$i];
            if ($part->is(T_AS)) {
                $alias = true;
            } elseif ($part->text === ',') {
                $alias = false;
            } elseif ($part->text === '{') {
                if ($prefix === '') {
                    break; // Anpassungsblock einer Trait-Nutzung
                }
            } elseif ($part->is(T_NS_SEPARATOR)) {
                $prefix = ltrim(array_pop($names)[0], '\\') . '\\';
            } elseif (!$alias && $part->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                $names[] = [$prefix . ltrim($part->text, '\\'), $part->line];
            }
        }
    }
    return $names;
}

/** PHP-Kernklassen, -Funktionen und -Konstanten; DOM* stammt aus ext-dom. */
function isBuiltin(string $name): bool
{
    if (str_starts_with($name, 'DOM') && !str_contains($name, '\\')) {
        return true;
    }
    if (class_exists($name, false) || interface_exists($name, false)) {
        return (new ReflectionClass($name))->isInternal();
    }
    return defined($name) || function_exists($name);
}

/** Pakete, deren psr-4/psr-0-Eintrag die Datei der Klasse liefert (längstes Präfix). */
function packagesFor(string $class, array $packages, string $composerDir): array
{
    $found = [];
    $best = -1;
    foreach ($packages as $package) {
        foreach (['psr-4', 'psr-0'] as $standard) {
            foreach ($package['autoload'][$standard] ?? [] as $prefix => $dirs) {
                if (!str_starts_with($class, $prefix) || strlen($prefix) < $best) {
                    continue;
                }
                $relative = $standard === 'psr-4'
                    ? str_replace('\\', '/', substr($class, strlen($prefix)))
                    : str_replace(['\\', '_'], '/', $class);
                foreach ((array) $dirs as $dir) {
                    $base = $composerDir . '/' . $package['install-path'] . '/' . rtrim($dir, '/');
                    if (!is_file($base . '/' . $relative . '.php')) {
                        continue;
                    }
                    if (strlen($prefix) > $best) {
                        $found = [];
                        $best = strlen($prefix);
                    }
                    $found[$package['name']] = true;
                }
            }
        }
    }
    return array_keys($found);
}

$composer = readJson("$root/composer.json");
$require = $composer['require'] ?? [];
$ownPrefixes = array_keys($composer['autoload']['psr-4'] ?? []);
$composerDir = "$root/vendor/composer";
$packages = readJson("$composerDir/installed.json")['packages'] ?? [];

$findings = [];
foreach (array_intersect($forbidden, array_keys($require)) as $name) {
    $findings[] = "composer.json: verbotenes Paket in require: $name";
}

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS),
);
$checked = 0;
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $checked++;
    $path = substr($file->getPathname(), strlen($root) + 1);
    foreach (referencedNames($file->getPathname()) as [$name, $line]) {
        foreach ($ownPrefixes as $own) {
            if (str_starts_with($name, $own)) {
                continue 2;
            }
        }
        if (isBuiltin($name)) {
            continue;
        }
        $owners = packagesFor($name, $packages, $composerDir);
        if ($owners === []) {
            $findings[] = "$path:$line: $name gehört zu keinem installierten Paket";
        } elseif (array_intersect($owners, array_keys($require)) === []) {
            $findings[] = "$path:$line: $name aus " . implode(', ', $owners) . ' fehlt in require';
        }
    }
}

if ($checked === 0) {
    $findings[] = 'src: keine PHP-Dateien gefunden';
}
if ($findings !== []) {
    file_put_contents('php://stderr', implode("\n", $findings) . "\n");
    exit(1);
}
echo "require deckt alle fremden Klassen in $checked Dateien.\n";
PHP
