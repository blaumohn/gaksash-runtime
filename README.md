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

Der Einstieg ist `Gaksash\Runtime\Runtime::run($appRoot)`. Der Einstieg der
Anwendung bindet den Composer-Autoload ein und ruft die Methode auf, ohne den
Paketnamen im Pfad:

```php
<?php

$appRoot = dirname(__DIR__);

require $appRoot . '/vendor/autoload.php';

\Gaksash\Runtime\Runtime::run($appRoot);
```

`Runtime::run` liest die kompilierte Konfiguration aus
`$appRoot/var/config/config.json` und beantwortet die Anfrage. Als Deploy-Root
gilt der Elternordner von `$appRoot`.

`run_bootstrap($appRoot, $vendorDir)` bleibt als dünne Hülle: Composer lädt
`bootstrap.php` nicht selbst, der Einstieg bindet die Datei direkt ein; die
Funktion lädt `$vendorDir/autoload.php` und ruft `Runtime::run` auf.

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
- `Gaksash\Runtime\Runtime`: Einstieg (`run`) und Fassade, die ein Modul in
  `register` und `taskHandlers` erhält. Zugriffe: `config()`, `logger()`,
  `twig()`, `site()`, `pageView()`, `htmlCache()`, `langResolver()`,
  `responseFactory()`, `tokens()`, `captcha()`, `rateLimiter()`, `ipHash()`,
  `mailer()`, `ipResolver()`, `taskRunner()`, `appRoot()`, `packageRoot()`,
  `templateRoot()`. Bausteine als Middleware für eigene Routen: `lang()`
  (Sprachwahl, setzt das Attribut `lang`),
  `rateLimit($key, $max, $windowSeconds, $texts = [])` (429 über der Grenze),
  `captchaGuard()` (400 bei falscher CAPTCHA-Antwort) und `tokenGate()` (403
  bei fehlendem oder falschem Token).
- `run_bootstrap`: Funktion in `src/Http/bootstrap.php`, dünne Hülle um
  `Runtime::run`.

## Entwicklung

```sh
composer install
vendor/bin/phpunit
sh tests/pruef/require-pruefen.sh
sh tests/pruef/readme-pruefen.sh
```
