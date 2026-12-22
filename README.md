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
kann sich ohne Ankündigung ändern. Intern sind auch die Klassen, die nur die
CLI als Bauwerkzeug nutzt; sie tragen `@internal` und stehen unten im Abschnitt
„Bauwerkzeuge (nur CLI)“.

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
- `Gaksash\Runtime\Captcha\CaptchaService`: CAPTCHA erzeugen und prüfen.
- `Gaksash\Runtime\ConfigCompiled`: Zugriff auf die kompilierte Konfiguration.
- `Gaksash\Runtime\Contact\ContactForm`: Formularschema: Felder mit Art und Pflicht.
- `Gaksash\Runtime\Contact\ContactMessages`: Meldungen und Mailtexte des Kontaktformulars je Sprache.
- `Gaksash\Runtime\Contact\ContactView`: Ansicht von Formular und Bestätigung.
- `Gaksash\Runtime\Contact\ContactHtmlMarkers`: Marken im fertigen Kontakt-HTML (Ansicht).
- `Gaksash\Runtime\Contact\HtmlContactView`: Kontakt-Ansicht aus fertigem HTML.
- `Gaksash\Runtime\Contact\TwigContactView`: Kontakt-Ansicht über Twig.
- `Gaksash\Runtime\IpResolver`: Ermittelt die Adresse des Absenders.
- `Gaksash\Runtime\Lang\I18nResourceInterface`: Quelle für Texte je Sprache.
- `Gaksash\Runtime\Lang\LangResolver`: Sprachwahl aus `Accept-Language`.
- `Gaksash\Runtime\Lang\LanguageProjection`: Projektion der Sprachen einer Site.
- `Gaksash\Runtime\Lang\RequestLangResolver`: Sprache einer Anfrage (Parameter, Header).
- `Gaksash\Runtime\Mail\MailMessage`: Eine Mail.
- `Gaksash\Runtime\Mail\MailService`: Versand von Mails.
- `Gaksash\Runtime\Middleware\LangMiddleware`: Middleware: Sprachwahl, setzt das Attribut `lang`.
- `Gaksash\Runtime\Middleware\TokenViewMiddleware`: Middleware: Token-Seite mit privatem Artefakt.
- `Gaksash\Runtime\ResponseHelper`: Hilfen für Antworten.
- `Gaksash\Runtime\Runtime\RuntimeAtomicWriter`: Schreibt Dateien atomar.
- `Gaksash\Runtime\Runtime\RuntimeLockRunner`: Führt Code unter Dateisperre aus.
- `Gaksash\Runtime\SchemaValidator`: Prüft Daten gegen ein JSON-Schema.
- `Gaksash\Runtime\Security\IpHashService`: Hash der Absenderadresse mit dem Salz der Site.
- `Gaksash\Runtime\Security\RateLimiter`: Ratenbegrenzung.
- `Gaksash\Runtime\Security\TokenService`: Token speichern und prüfen.
- `Gaksash\Runtime\SiteDefinition`: Site-Definition (`site.yaml`) mit Seiten, Modulen und Ansichten.
- `Gaksash\Runtime\SiteHtmlCache`: Fertiges HTML der Site.
- `Gaksash\Runtime\Storage\FileStorage`: Dateispeicher.
- `Gaksash\Runtime\Storage\StorageException`: Fehler des Dateispeichers.
- `Gaksash\Runtime\View\HtmlRuntimePageView`: Laufzeitseiten aus fertigem HTML.
- `Gaksash\Runtime\View\PageViewBuilder`: Baut die Ansicht der Laufzeitseiten.
- `Gaksash\Runtime\View\RuntimePageView`: Ansicht der Laufzeitseiten.
- `Gaksash\Runtime\View\TwigRuntimePageView`: Laufzeitseiten über Twig.
- `run_bootstrap`: Funktion in `src/Http/bootstrap.php`, dünne Hülle um
  `Runtime::run`.

## Bauwerkzeuge (nur CLI)

Diese Klassen nutzt nur die CLI, etwa beim Bauen und in ihrer Testbasis. Sie
tragen im Docblock `@internal Nur für die CLI (Bauwerkzeug), keine Zusage für
Vorlagen.`; Vorlagen dürfen sich nicht auf sie verlassen.

- `Gaksash\Runtime\AppBuilder`: Baut die Slim-Anwendung (Testbasis der CLI).
- `Gaksash\Runtime\Lang\ErrorTexts`: Fehlertexte der Laufzeit.
- `Gaksash\Runtime\Module\ModuleRegistry`: Module einer Site nach Name oder
  Klasse; die CLI nutzt den Einstieg der Vorlage.
- `Gaksash\Runtime\Security\IpSaltService`: Salz der Absenderadresse.
- `Gaksash\Runtime\Security\SiteTokenSubjectResolver`: Prüft Token-Profile
  gegen die Site.
- `Gaksash\Runtime\Security\TokenIssuanceService`: Gibt Token aus.
- `Gaksash\Runtime\TemplateRoot`: Wurzel der Vorlage.
- `Gaksash\Runtime\Templating\TwigFactory`: Baut die Twig-Umgebung.
- `Gaksash\Runtime\Url\QueryString`: Abfragezeichenfolgen von Adressen.
- `Gaksash\Runtime\View\RuntimePageMarkers`: Marken der Laufzeitseiten.

## Entwicklung

```sh
composer install
vendor/bin/phpunit
sh tests/pruef/require-pruefen.sh
sh tests/pruef/readme-pruefen.sh
```
