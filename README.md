# gaksash-runtime

HTTP-Laufzeit von gaksash als Composer-Bibliothek
`blaumohn/gaksash-runtime` (Namensraum `Gaksash\Runtime`). Sie liefert die
fertigen Artefakte einer Site aus und führt ihre Laufzeit-Module und Tasks
aus. Vorlagen importieren sie für eigene Module, das CLI-Repo für Build und
Prüfungen; auf den Host kommt nur sie.

## Installation

```sh
composer require blaumohn/gaksash-runtime
```

Benötigt PHP 8.2 oder neuer mit `ext-dom`. `ext-gd` braucht es, um
Captcha-Bilder zu erzeugen.

## Einstieg

Der Einstieg ist `run_bootstrap($appRoot, $vendorDir)`. Composer lädt
`bootstrap.php` nicht selbst; der Einstieg der Anwendung bindet die Datei
direkt ein:

```php
<?php

$appRoot = dirname(__DIR__);
$vendorDir = $appRoot . '/vendor';

require $vendorDir . '/blaumohn/gaksash-runtime/src/Http/bootstrap.php';

run_bootstrap($appRoot, $vendorDir);
```

`run_bootstrap` lädt `$vendorDir/autoload.php`, liest die kompilierte
Konfiguration aus `$appRoot/var/config/config.json` und beantwortet die
Anfrage. Als Deploy-Root gilt der Elternordner von `$appRoot`.

## Öffentliche Schnittstelle

Nur die folgenden Namen sind öffentlich. Alles andere gilt als intern und
kann sich ohne Ankündigung ändern.

- `Gaksash\Runtime\Module\SiteModule`: Interface eines Laufzeit-Moduls; meldet
  Routen an und liefert Task-Handler.
- `Gaksash\Runtime\Task\TaskHandler`: Interface für die Bearbeitung von Tasks.
- `Gaksash\Runtime\Task\TaskResult`: Ergebnis eines Tasks (`ok` oder `fail`).
- `Gaksash\Runtime\Task\QueuedTask`: Eingereihter Task mit Typ und Daten.
- `Gaksash\Runtime\Security\TokenSubjectResolver`: Interface, das prüft, ob zu
  einem Token-Profil privater Inhalt existiert.
- `Gaksash\Runtime\AppContext`: Dienste, die Module erhalten, als öffentliche
  Eigenschaften:
  `config`, `logger`, `twig`, `site`, `pageView`, `htmlCache`,
  `langResolver`, `responseFactory`, `tokenService`, `captchaService`,
  `rateLimiter`, `ipHashService`, `mailService`, `ipResolver`,
  `taskRunner`.
- `run_bootstrap`: Funktion in `src/Http/bootstrap.php`, der Einstieg.

## Entwicklung

```sh
composer install
vendor/bin/phpunit
sh tests/pruef/require-pruefen.sh
sh tests/pruef/readme-pruefen.sh
```
