# Öffentliche Schnittstelle der Laufzeit (Entwurf)

Entwurf zu Bead rt-epy (Zwischentor L „Laufzeit-Bibliothek“). Stand: Paket
`blaumohn/gaksash-runtime` auf Commit 49ec806, Namensraum heute `App\Http`.
Dieses Dokument ändert keinen Programmtext; der Mensch nimmt Einstufung und
Beispiele ab, erst danach wird gebaut (Folgevorgänge in Abschnitt 6).

Alle Zeilenangaben (`Datei:Zeile`) beziehen sich auf die Datei im Paket unter
`src/Http/` (Pfade ohne Präfix) bzw. auf das genannte Verbraucher-Repo. Vorschläge
und Annahmen sind als solche gekennzeichnet; was nicht so gekennzeichnet ist,
belegt der heutige Code.

## 1. Kurzfassung und Maßstab

**Maßstab (Mensch, 22.12.).** In die Bibliothek gehört jede dynamische
Funktion, die mehrere Vorlagen brauchen können, unabhängig vom Renderer (Twig,
Astro/HTML-Marken, später anderes). Token und Kontakt sind Beispiele, keine
Liste. Es gibt keine neuen Funktionen: dieser Entwurf legt nur die Form fest
(öffentliche Bausteine, Namensraum, Einstieg) für das, was die Laufzeit heute
kann.

**Drei Arten (Vorschlag des Beraters, hier übernommen).**

1. *Baustein*: liefert Daten und Entscheidungen, nie HTML; nutzbar an einer
   beliebigen Slim-Route und in einer eigenen Aktion, ohne den Sammelkontext
   `AppContext` zu kennen. Heute bekommen die Bausteine ihre Abhängigkeiten
   schon über den Konstruktor (etwa `TokenService.php:15`,
   `RateLimiter.php:17`, `CaptchaService.php:18`); nur ihre Verdrahtung steckt
   in `AppContext::fromConfig` (`AppContext.php:63-144`).
2. *Ansicht*: macht aus den Daten eines Bausteins HTML. Heute Twig
   (`TwigContactView`, `TwigRuntimePageView`) und Marken im fertigen HTML
   (`HtmlContactView`, `HtmlRuntimePageView`, `ContactHtmlMarkers`,
   `RuntimePageMarkers`). Eine weitere Ansicht (etwa JSON) muss möglich
   bleiben; sie wird nicht entworfen.
3. *Fertigteil*: setzt Bausteine und eine Ansicht zusammen (Kontaktformular,
   Token-Seite) und wird über `build/site.yaml` erzeugt, das gültig bleibt.
   Dazu zählen hier auch die Task-Handler, die jede Site ab Werk bekommt
   (`AppContext.php:211-225`), und der `ErrorHandler`.

Außerdem gibt es die Einstufung *intern*: Teil einer Funktion, kein Name für
Vorlagen.

**Hauptbefunde der Bestandsaufnahme.**

- Die Laufzeit hat 91 versionierte Dateien unter `src/` (87 PHP, 4 JSON), 15
  Funktionen (Abschnitt 2). Eine Vorlage erreicht sie heute nur über
  `build/site.yaml` und den kopierten Front-Controller; importiert wird
  außerhalb der CLI nur in Tests und beim Bauen (Karriere: `php/Site`,
  `php/Cv`, `php/Contact`). Karriere und Handwerk erklären keine eigene
  Laufzeitroute; die einzige Vorlagen-Route ist `EchoModule` der
  Testvorlage.
- Ein Baustein-Zugang für Vorlagen existiert schon: `SiteModule::register`
  (`Module/SiteModule.php:21-25`) bekommt Routen, `AppContext` und den
  `modules`-Eintrag; ein Modul mit Klassennamen wird in einer Routengruppe am
  `path` angemeldet (`Routes.php:32-39`).
- **Rate-Limit, CAPTCHA-Prüfung und IP-Hash stecken heute als Zeilen
  in `ContactSubmitAction` und `ContactFormAction`**, nicht als Middleware
  (`ContactSubmitAction.php:25-34`, `:96-107`; `ContactFormAction.php:34-46`).
  Die Skizze zu Fall H3 (`->add($rt->captcha()->guard())` usw.) beschreibt
  daher eine *neue Form* über unveränderten Bausteinen; Abschnitt 3 zeigt je
  Beispiel, welche Zeilen sie trägt.
- **Ein fehlender Token ist heute kein Fehler.** `TokenViewMiddleware` reicht
  eine Anfrage ohne `token` an die öffentliche Seite durch
  (`Middleware/TokenViewMiddleware.php:33-35`); nur ein falscher Token ergibt
  403 (`:45-56`). Eine Route, die einen Token *verlangt* (Fall H3), hat heute
  keinen Träger. Offene Frage 1 (Abschnitt 7).
- Der Kontakt ist an *ein* Formular fest verdrahtet (`build/contact-form.yaml`,
  `Contact/ContactForm.php:37`; Twig-Vorlagen `@generated/contact/{lang}.twig`
  und `contact_ok.html.twig`, `Contact/TwigContactView.php:31`, `:50`;
  Marken `data-contact-*`, `Contact/ContactHtmlMarkers.php:30-34`). Die
  Beispiele in Abschnitt 3 bleiben dabei: ein Formularschema je Vorlage, wie
  heute. Mehr als ein Formular wäre eine neue Funktion (A7, Offene Frage 3) und
  kommt in keinem Beispiel vor.
- `/captcha.png` wird nur von `ContactModule` angemeldet
  (`Module/ContactModule.php:62-63`). Eine Vorlage ohne Kontaktmodul, die
  CAPTCHA nutzt, hat keine Bildroute (Offene Frage 4).

**Annahmen dieses Entwurfs** (zu prüfen):

- **A1** Neuer Namensraum `Gaksash\Runtime` statt `App\Http` (das Paket heißt
  `gaksash-runtime`; „Http“ trifft Aufgaben, Deploy und Mail nicht).
- **A2** Das Verzeichnis `src/Http/` bleibt zunächst; `composer.json` bildet
  `Gaksash\Runtime\` per PSR-4 darauf ab. Ein Verschieben nach `src/` ist
  davon unabhängig.
- **A3** Der Einstieg ist die statische Klasse `Gaksash\Runtime\Runtime`
  (Abschnitt 4); Composers PSR-4-Autoload genügt, `index.php` braucht keinen
  Paketnamen.
- **A4** `Runtime` ist zugleich die Fassade, die Vorlagen statt `AppContext`
  bekommen. Ihre Zugriffsmethoden entsprechen eins zu eins den öffentlichen
  Eigenschaften von `AppContext` (`AppContext.php:36-56`); `AppContext` bleibt im
  Übergang.
- **A5** Die Zugriffe `rateLimit()`, `captchaGuard()`, `tokenGate()` und
  `lang()` auf der Fassade sind neue Form über heutigen Bausteinen und
  übernehmen nur heutiges Verhalten (Abschnitt 3, F03 bis F05, F09, F10).
  `lang()` liefert nur die `LangMiddleware`, die `Routes.php:42` heute selbst
  baut. `tokenGate()` lehnt einen *falschen* Token mit 403 ab und reicht einen
  *fehlenden* durch, wie `TokenViewMiddleware.php:31-56`; ein Wächter, der einen
  fehlenden Token ablehnt, wäre neu (Offene Frage 1). Die Antworten von
  `rateLimit()` und `captchaGuard()` bei Ablehnung sind Vorschlag.
- **A6** Die Zählregel für Verbraucher steht unter der Bestandstabelle.
- **A7** (*neue Funktion, nicht Teil der Beispiele*) Ein Namensparameter für
  `ContactForm::load` und `ContactMessages::load`, damit eine Vorlage mehr als
  ein Formular hat. Der heutige Code hat ihn nicht (`Contact/ContactForm.php:37`,
  fest `build/contact-form.yaml`). Er steht hier nur als Frage an den Menschen
  (Offene Frage 3, Bauschritt 4); alle Beispiele nutzen ein Formularschema je
  Vorlage.
  *Umgesetzt (rt-4x7):* Name N liest `build/N-form.yaml`
  (`ContactForm::load(…, $name = 'contact')`) und `contact/N.yaml`
  (`ContactMessages::load(…, $name = 'contact')`); die Vorgabe N=`contact` ergibt
  die heutigen Dateien. Ein Name mit Pfadzeichen oder `..` bricht mit Name und
  erwartetem Pfad ab. Das Kontaktmodul nimmt in `site.yaml` `form_name` mit
  demselben Namensmuster an. Offen bleiben die Twig-Pfade (Offene Frage 10).

## 2. Bestandstabelle

Je versionierter Datei unter `src/` eine Zeile: Funktion (Fn), Art, ob
öffentlich, und die heutigen Nutzer.

**Spalten.**

- *öffentlich*: `ja` = Name für Vorlagen; `Bauwerkzeug` = nur die CLI/Build
  importiert ihn heute (Abschnitt 5); seit L5 steht dafür `nein (Bauwerkzeug,
  nur CLI)` und die Art `intern`; `nein` = intern (`nein (ersetzen)`: die CLI
  nennt die Klasse heute, braucht sie aber nicht in dieser Form, Abschnitt 5);
  `site.yaml` = nur über die Erklärung in `build/site.yaml` erreichbar.
- *CLI*: Dateien des CLI-Repos (Stand 7f210ad, `/references/geruest`)
  unter `src/cli`, `src/Testing`, `scripts` und `bin`, die die Klasse per
  FQCN nennen.
- *Testvorlage*: Dateien unter `tests/` des CLI-Repos (Feature-Tests,
  `tests/vorlage/php/Runtime`, `tests/py`).
- *Karriere*, *Handwerk*: Dateien unter `vorlagen/karriere` bzw.
  `vorlagen/handwerk` (PHP-Tests und -Klassen der Vorlage), die die Klasse per
  FQCN nennen.
- *site.yaml*: Wird die Klasse allein durch eine Erklärung in `build/site.yaml`
  oder ab Werk benutzt? `k` = `modules: contact` (Testvorlage, Karriere,
  Handwerk), `h` = darin `view: html` (Handwerk), `p` = `pages` (alle drei), mit
  `private_artifact` zusätzlich Token-Seite (Testvorlage `/privat`, Karriere
  `/cv`), `v` = `views` (Handwerk; ohne `views` Twig-Weg bei Testvorlage und
  Karriere), `m` = `modules` mit Klassenname (Testvorlage `EchoModule`),
  `fest` = Teil des Aufbaus für jede Site, `fest (AppContext)` = Dienst, den
  `AppContext::fromConfig` für jede Site baut, ohne dass eine Erklärung ihn
  auslöst. Die Spalte zählt Nutzung über `build/site.yaml`, die die
  Import-Spalten nicht sehen.
- *alte Anwendung* (Stand 6065b60, `/references/alt`): `Http` = die Datei liegt
  dort in `src/Http` (und wird dort intern benutzt), `Http (geändert)` = sie
  liegt dort mit anderem Inhalt, `neu` = **neu nach der Trennung** (nicht in
  `alt/src/Http`); danach die Dateien außerhalb von `src/Http` in `alt/`
  (`src/cli`, `tests`, `vorlagen`, `public`, `scripts`, `bin`), die sie nennen
  (bei mehr als drei „+n“).

**Zählregel (Annahme A6).** Gezählt wird, wer den vollständigen Klassennamen
`App\Http\…` im Quelltext nennt (`use` oder Zeichenkette). Nicht gezählt werden
Zugriffe über Vererbung, Methodenketten und Dienste, die nur mittelbar entstehen
(etwa `CaptchaService` über `AppContext`); dafür steht die Spalte *site.yaml*.
Ist eine Zelle `–`, gibt es keinen solchen Nutzer. Namen ohne Endung sind
Dateinamen. Bei `bootstrap.php` steht der Verbraucher der Funktion
`run_bootstrap`.

### 2.1 Funktionen

| Fn | Funktion | Dateien |
|---|---|---|
| F01 | Einstieg und Aufbau | 7 |
| F02 | Site-Definition und Seiten | 4 |
| F03 | IP-Schutz | 13 |
| F04 | Ratenbegrenzung | 2 |
| F05 | CAPTCHA | 4 |
| F06 | Formular (Schema, Prüfung, Zustand, Ansicht) | 8 |
| F07 | Kontaktformular (Fertigteil) | 3 |
| F08 | Mail | 3 |
| F09 | Token und Token-Seite | 8 |
| F10 | Sprache | 8 |
| F11 | Aufgaben | 6 |
| F12 | Veröffentlichen und Slot-Wechsel | 10 |
| F13 | Laufzeit- und Fehlerseiten, HTML-Cache | 10 |
| F14 | Laufzeit-Module | 2 |
| F15 | Grundlagen | 10 |

Die Spalte „Dateien“ zählt die Zeilen von 2.2.

### 2.2 Dateien

| Datei | Fn | Art | öffentlich | CLI | Testvorlage | Karriere | Handwerk | site.yaml | alte Anwendung |
|---|---|---|---|---|---|---|---|---|---|
| `src/Http/Actions/Action.php` | F02 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Actions/CaptchaPngAction.php` | F05 | Fertigteil | nein (Route /captcha.png) | – | – | – | – | k | Http |
| `src/Http/Actions/ContactFormAction.php` | F07 | Fertigteil | nein | – | – | – | – | k | Http |
| `src/Http/Actions/ContactSubmitAction.php` | F07 | Fertigteil | nein | – | – | – | – | k | Http |
| `src/Http/Actions/PageAction.php` | F02 | Fertigteil | nein | – | – | – | – | p | Http |
| `src/Http/Actions/TaskAction.php` | F11 | Fertigteil | nein (Route /tasks/dispatch) | – | – | – | – | fest | Http |
| `src/Http/AppBuilder.php` | F01 | intern | nein (Bauwerkzeug, nur CLI) | FeatureTestCase | SeparateRootsFeatureTest, TestvorlageRuntimeModuleFeatureTest | – | – | fest | Http; FeatureTestCase, SeparateRootsFeatureTest |
| `src/Http/AppContext.php` | F01 | intern | ja (heute); ersetzt durch Runtime | – | EchoModule, ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest | – | HandwerkRuntimeFeatureTest | fest | Http (geändert); ErrorHandlerFeatureTest, HandwerkRuntimeFeatureTest, RuntimeHtmlFeatureTest |
| `src/Http/AppLogger.php` | F01 | intern | nein | – | – | – | – | fest | Http |
| `src/Http/Captcha/CaptchaAnswer.php` | F05 | intern | nein (liest die CAPTCHA-Antwort aus der Anfrage) | – | – | – | – | – | neu |
| `src/Http/Captcha/CaptchaService.php` | F05 | Baustein | ja | CaptchaCommand, FeatureTestCase | – | – | – | fest (AppContext) | Http; CaptchaCommand, CaptchaServiceTest, ConcurrencyTest +1 |
| `src/Http/ConfigCompiled.php` | F15 | Baustein | ja | FeatureTestCase | ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest, SeparateRootsFeatureTest, TestvorlageRuntimeModuleFeatureTest | – | HandwerkRuntimeFeatureTest | fest | Http; ConfigCompiledTest, ErrorHandlerFeatureTest, FeatureTestCase +5 |
| `src/Http/Contact/ContactForm.php` | F06 | Baustein | ja | ContactModuleValidator, SiteBuildService | ContactHtmlFeatureTest, ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest | KarriereContactTest | HandwerkRuntimeFeatureTest | k | Http; ContactFormTest, ContactHtmlFeatureTest, ContactHtmlMarkersTest +6 |
| `src/Http/Contact/ContactHtmlMarkers.php` | F06 | Ansicht | ja | ContactHtmlCheck, SiteBuildService | – | – | – | k+h | Http; ContactHtmlCheck, ContactHtmlMarkersTest, SiteBuildService |
| `src/Http/Contact/ContactMessages.php` | F06 | Baustein | ja | ContactModuleValidator | ContactHtmlFeatureTest, ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest | KarriereContactTest | HandwerkRuntimeFeatureTest | k | Http; ContactHtmlFeatureTest, ContactMessagesTest, ContactModuleValidator +3 |
| `src/Http/Contact/ContactView.php` | F06 | Ansicht | ja | – | – | – | – | k | Http |
| `src/Http/Contact/HtmlContactView.php` | F06 | Ansicht | ja | – | – | – | – | k+h | Http |
| `src/Http/Contact/MailService.php` | F08 | intern | nein (leere Datei, Rest) | – | – | – | – | – | Http |
| `src/Http/Contact/TwigContactView.php` | F06 | Ansicht | ja | – | – | – | – | k (Twig) | Http |
| `src/Http/ErrorHandler.php` | F13 | Fertigteil | nein | – | ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest | – | HandwerkRuntimeFeatureTest | fest | Http (geändert); ErrorHandlerFeatureTest, HandwerkRuntimeFeatureTest, RuntimeHtmlFeatureTest |
| `src/Http/IpResolver.php` | F03 | Baustein | ja | – | – | – | – | fest (AppContext) | Http |
| `src/Http/Lang/AcceptHeader.php` | F10 | intern | nein | – | – | – | – | – | Http; AcceptHeaderTest |
| `src/Http/Lang/AcceptHeaderItem.php` | F10 | intern | nein | – | – | – | – | – | Http; AcceptHeaderItemTest, AcceptHeaderTest |
| `src/Http/Lang/ErrorTexts.php` | F13 | intern | nein (Bauwerkzeug, nur CLI) | FeatureTestCase | ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest | – | HandwerkRuntimeFeatureTest | fest | Http; ErrorHandlerFeatureTest, ErrorTextsTest, FeatureTestCase +2 |
| `src/Http/Lang/HeaderUtils.php` | F10 | intern | nein | – | – | – | – | – | Http; HeaderUtilsTest |
| `src/Http/Lang/I18nResourceInterface.php` | F10 | Baustein | ja | LabelCatalog | I18nResourceTest | ContactContent, CvContent, KarriereI18nResourceTest | – | – | Http; ContactContent, CvContent, I18nResourceTest +1 |
| `src/Http/Lang/LangResolver.php` | F10 | Baustein | ja | – | – | – | – | fest (AppContext) | Http; LangResolverTest |
| `src/Http/Lang/LanguageProjection.php` | F10 | Baustein | ja | LabelCatalog | – | ContactContent, CvContent | – | – | Http; ContactContent, CvContent, LabelCatalog +1 |
| `src/Http/Lang/RequestLangResolver.php` | F10 | Baustein | ja | – | – | – | – | fest | Http |
| `src/Http/Mail/MailMessage.php` | F08 | Baustein | ja | – | – | – | – | – | Http; MailMessageTest, MailServiceTest |
| `src/Http/Mail/MailService.php` | F08 | Baustein | ja | – | – | – | – | fest (AppContext) | Http; MailServiceTest, TaskDeployTest |
| `src/Http/Middleware/CaptchaGuardMiddleware.php` | F05 | intern | nein (Vorlagen erhalten sie als `MiddlewareInterface` aus `Runtime::captchaGuard()`) | – | – | – | – | – | neu |
| `src/Http/Middleware/LangMiddleware.php` | F10 | Fertigteil | ja | – | EchoModule | – | – | p, k | Http |
| `src/Http/Middleware/RateLimitMiddleware.php` | F04 | intern | nein (Vorlagen erhalten sie als `MiddlewareInterface` aus `Runtime::rateLimit()`) | – | – | – | – | – | neu |
| `src/Http/Middleware/TokenGateMiddleware.php` | F09 | intern | nein (Vorlagen erhalten sie als `MiddlewareInterface` aus `Runtime::tokenGate()`) | – | – | – | – | – | neu |
| `src/Http/Middleware/TokenViewMiddleware.php` | F09 | Fertigteil | ja | – | – | – | – | p (private_artifact) | Http (geändert) |
| `src/Http/Module/ContactModule.php` | F07 | Fertigteil | site.yaml (module: contact) | – | – | – | – | k | neu |
| `src/Http/Module/ModuleRegistry.php` | F14 | intern | nein (Bauwerkzeug, nur CLI; die CLI nennt nur `AUTOLOAD_FILE`) | BuildPlan | – | – | – | fest | neu |
| `src/Http/Module/SiteModule.php` | F14 | Baustein | ja | – | EchoModule, TestvorlageRuntimeModuleFeatureTest | – | – | m (Klassenname) | neu |
| `src/Http/Request.php` | F15 | intern | nein (ohne Nutzer) | – | – | – | – | – | Http |
| `src/Http/Response.php` | F15 | intern | nein (ohne Nutzer) | – | – | – | – | – | Http; ResponseHeadersTest |
| `src/Http/ResponseHelper.php` | F13 | Baustein | ja | – | – | – | – | fest | Http; ResponseHeadersTest |
| `src/Http/Routes.php` | F01 | intern | nein | – | – | – | – | fest | Http (geändert) |
| `src/Http/Runtime.php` | F01 | Baustein | ja (Einstieg `run` und Fassade) | – | – | – | – | fest | neu |
| `src/Http/Runtime/RuntimeAtomicWriter.php` | F15 | Baustein | ja (auch Bauwerkzeug) | CaptchaCommand, FeatureTestCase, IpHashCommand, LocalTokenCli | – | – | – | fest | Http; CaptchaCommand, CaptchaServiceTest, ConcurrencyTest +10 |
| `src/Http/Runtime/RuntimeLockRunner.php` | F15 | Baustein | ja (auch Bauwerkzeug) | CaptchaCommand, FeatureTestCase, IpHashCommand, LocalTokenCli | – | – | – | fest | Http; CaptchaCommand, CaptchaServiceTest, ConcurrencyTest +10 |
| `src/Http/SchemaValidator.php` | F15 | Baustein | ja (auch Bauwerkzeug) | BaseSchemaValidator, BuildPlan | SiteDefinitionFeatureTest | CvContentRenderer, LebenslaufSchemaTest | – | fest | Http; BaseSchemaValidator, BuildPlan, CvContentRenderer +1 |
| `src/Http/Security/ClientIpHash.php` | F03 | intern | nein (IP-Hash des Absenders für Schlüssel) | – | – | – | – | – | neu |
| `src/Http/Security/FileIpSaltStateStore.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/IpHashService.php` | F03 | Baustein | ja | FeatureTestCase | – | – | – | fest (AppContext) | Http; FeatureTestCase |
| `src/Http/Security/IpSaltActionPlan.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/IpSaltDecisionPolicy.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/IpSaltResetExecutor.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/IpSaltRuntime.php` | F03 | intern | nein (in der Laufzeit ungenutzt) | – | – | – | – | – | Http; IpSaltRuntimeTest |
| `src/Http/Security/IpSaltService.php` | F03 | intern | nein (Bauwerkzeug, nur CLI) | FeatureTestCase, IpHashCommand | – | – | – | fest (AppContext) | Http; FeatureTestCase, IpHashCommand |
| `src/Http/Security/IpSaltState.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/IpSaltStateStore.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/IpSaltStateValidator.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Security/RateLimiter.php` | F04 | Baustein | ja | – | – | – | – | fest (AppContext) | Http; ConcurrencyTest, RateLimiterTest |
| `src/Http/Security/SiteTokenSubjectResolver.php` | F09 | intern | nein (Bauwerkzeug, nur CLI) | LocalTokenCli | – | – | – | fest (AppContext) | neu |
| `src/Http/Security/TokenIssuanceService.php` | F09 | intern | nein (Bauwerkzeug, nur CLI) | LocalTokenCli | – | – | – | fest (AppContext) | Http; LocalTokenCli, TaskDeployTest, TokenIssuanceServiceTest +1 |
| `src/Http/Security/TokenRequest.php` | F09 | intern | nein (liest das Token aus der Anfrage) | – | – | – | – | – | neu |
| `src/Http/Security/TokenService.php` | F09 | Baustein | ja | FeatureTestCase, LocalTokenCli | – | – | – | fest (AppContext) | Http (geändert); ConcurrencyTest, FeatureTestCase, LocalTokenCli +4 |
| `src/Http/Security/TokenSubjectResolver.php` | F09 | Baustein | ja | – | – | – | – | – | Http |
| `src/Http/Security/TriggerReason.php` | F03 | intern | nein | – | – | – | – | – | Http |
| `src/Http/SiteDefinition.php` | F02 | Baustein | ja (auch Bauwerkzeug) | BuildPlan, LocalTokenCli, SiteBuildService, SiteValidateService | SiteDefinitionFeatureTest | KarriereSiteDefinitionFeatureTest | – | fest | Http (geändert); BuildPlan, SiteBuildService, SiteDefinitionFeatureTest +1 |
| `src/Http/SiteHtmlCache.php` | F13 | Baustein | ja (auch Bauwerkzeug) | BaseContentRenderer, LocalTokenCli | – | CvContentRenderer | – | fest | Http (geändert); BaseContentRenderer, CvContentRenderer, LocalTokenCli +4 |
| `src/Http/Storage/FileStorage.php` | F15 | Baustein | ja (auch Bauwerkzeug) | BaseContentRenderer, CaptchaCommand, FeatureTestCase, IpHashCommand +1 | – | BlogIndexRenderer, BlogPostRenderer, HomeContentRenderer | – | fest | Http; BaseContentRenderer, BlogIndexRenderer, BlogPostRenderer +15 |
| `src/Http/Storage/StorageException.php` | F15 | Baustein | ja | – | ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest | – | – | fest | Http; ErrorHandlerFeatureTest, RuntimeHtmlFeatureTest, StorageExceptionTest |
| `src/Http/Task/Deploy/CurrentSlotReader.php` | F12 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Task/Deploy/DeployEvent.php` | F12 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Task/Deploy/DeployHistoryWriter.php` | F12 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Task/Deploy/DeploySwitchTaskHandler.php` | F12 | Fertigteil | nein (ab Werk, Typ deploy_switch) | – | – | – | – | fest | Http (geändert); TaskDeployTest |
| `src/Http/Task/Deploy/DeploySwitcher.php` | F12 | intern | nein | – | – | – | – | – | Http; TaskDeployTest |
| `src/Http/Task/Deploy/SlotEntry.php` | F12 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Task/Deploy/SlotSnapshot.php` | F12 | intern | nein | – | – | – | – | – | Http |
| `src/Http/Task/Deploy/SlotSwitchCommand.php` | F12 | intern | nein | – | – | – | – | – | Http; TaskDeployTest |
| `src/Http/Task/Publish/PublishTaskHandler.php` | F12 | Fertigteil | nein (ab Werk, Typ publish) | – | – | – | – | fest | neu |
| `src/Http/Task/QueuedTask.php` | F11 | Baustein | ja | – | EchoTaskHandler | – | – | – | Http; CvPublishTaskHandlerTest, TaskDeployTest, TokenTaskHandlerTest |
| `src/Http/Task/QueuedTaskFile.php` | F11 | intern | nein | – | – | – | – | – | Http; CvPublishTaskHandlerTest, TaskDeployTest, TokenTaskHandlerTest |
| `src/Http/Task/TaskHandler.php` | F11 | Baustein | ja | – | EchoTaskHandler | – | – | m (Klassenname) | Http (geändert) |
| `src/Http/Task/TaskResult.php` | F11 | Baustein | ja | – | EchoTaskHandler | – | – | m (Klassenname) | Http |
| `src/Http/Task/TaskRunner.php` | F11 | intern | nein | – | – | – | – | fest (AppContext) | Http (geändert); TaskDeployTest |
| `src/Http/Task/Token/TokenTaskHandler.php` | F09 | Fertigteil | nein (ab Werk, Typen token_*) | – | – | – | – | fest | Http (geändert); TaskDeployTest, TokenTaskHandlerTest |
| `src/Http/TemplateRoot.php` | F01 | intern | nein (Bauwerkzeug, nur CLI) | BuildCommand, PublishCommand, SetupCommand, SiteBuildService +5 | CommandBuilderFeatureTest, TemplateRootCommandTest, TemplateRootTest, template_app.py | – | – | fest | Http; BuildCommand, CommandBuilderFeatureTest, SetupCommand +8 |
| `src/Http/Templating/TwigFactory.php` | F15 | intern | nein (Bauwerkzeug, nur CLI) | BaseContentRenderer | – | MarkdownContentRendererTest | – | fest | Http; BaseContentRenderer, MarkdownContentRendererTest |
| `src/Http/Url/QueryString.php` | F15 | intern | nein (Bauwerkzeug, nur CLI) | MarkdownContentRenderer | RuntimeHtmlFeatureTest | – | – | fest | Http; MarkdownContentRenderer, QueryStringTest, RuntimeHtmlFeatureTest |
| `src/Http/View/HtmlDom.php` | F13 | intern | nein | – | – | – | – | – | Http |
| `src/Http/View/HtmlRuntimePageView.php` | F13 | Ansicht | ja | – | RuntimeHtmlFeatureTest | – | HandwerkRuntimeFeatureTest | v (views) | Http; HandwerkRuntimeFeatureTest, RuntimeHtmlFeatureTest |
| `src/Http/View/PageViewBuilder.php` | F13 | Ansicht | ja | – | – | – | – | – | Http |
| `src/Http/View/RuntimePageMarkers.php` | F13 | intern | nein (Bauwerkzeug, nur CLI) | RuntimeViewsCheck | – | – | – | v (views) | Http (geändert); RuntimePageAllLangsMarkersTest, RuntimePageMarkersTest, RuntimeViewsCheck |
| `src/Http/View/RuntimePageView.php` | F13 | Ansicht | ja | – | – | – | – | fest | Http (geändert) |
| `src/Http/View/TwigRuntimePageView.php` | F13 | Ansicht | ja | – | – | – | – | v (ohne views) | Http (geändert) |
| `src/Http/bootstrap.php` | F01 | Fertigteil | ja (Einstieg run_bootstrap) | index.php (ProjectPublicFiles) | – | – | – | fest | Http (geändert); index |
| `src/resources/schemas/contact-form.schema.json` | F06 | intern | nein (Daten) | – | – | – | – | k | Http |
| `src/resources/schemas/contact-messages.schema.json` | F06 | intern | nein (Daten) | – | – | – | – | k | Http |
| `src/resources/schemas/site.schema.json` | F02 | intern | nein (Daten) | – | – | – | – | fest | Http (geändert) |
| `src/resources/slot-patterns.json` | F12 | intern | nein (Daten) | – | – | – | – | – | Http |

## 3. Funktionen, Namen und Beispiele

Je Funktion: Einstufung, vorgeschlagene öffentliche Namen (Namensraum
`Gaksash\Runtime`, Annahme A1; Klassennamen bleiben, sofern nicht anders
gesagt), die tragende heutige Klasse mit `Datei:Zeile`, ein kurzes Beispiel aus
Sicht einer Vorlage und das Verhalten bei Fehlbenutzung laut heutigem Code. Ein
Beispiel nutzt nur Dinge, die der heutige Code hat; wo eine Zeile eine *neue
Form* ist (Annahme A5), steht dabei, welche heutigen Zeilen sie trägt.

Die Fassade `Runtime` (A4) heißt in den Beispielen `$rt`. Ihre Zugriffe
entsprechen `AppContext.php:36-56` eins zu eins: `config()`, `logger()`,
`twig()`, `site()`, `pageView()`, `htmlCache()`, `langResolver()`,
`responseFactory()`, `tokens()`, `captcha()`, `rateLimiter()`, `ipHash()`,
`mailer()`, `ipResolver()`, `taskRunner()`, `appRoot()`, `packageRoot()`,
`templateRoot()`.

### F01 Einstieg und Aufbau

Art: `bootstrap.php` Fertigteil (Einstieg); `AppContext`, `AppBuilder`, `Routes`,
`AppLogger` intern (`Runtime` ersetzt `AppContext`); `AppBuilder` und
`TemplateRoot` Bausteine nur für Bauwerkzeuge (Abschnitt 5).

Träger: `bootstrap.php:6-14` (`run_bootstrap`), `AppBuilder.php:31-53`
(`build`), `AppContext.php:63-144` (`fromConfig`), `Routes.php:21-57`.

```php
<?php
// public/index.php (Vorschlag, Annahme A3): kein Paketname im Pfad
$appSlot   = dirname(__DIR__);
$vendorDir = $appSlot . '/vendor';            // deploy-inject-Zeile bleibt
require $vendorDir . '/autoload.php';
\Gaksash\Runtime\Runtime::run($appSlot);      // heute: run_bootstrap($appSlot, $vendorDir)
```

Fehlbenutzung:

- `var/config/config.json` fehlt: `RuntimeException` „Compiled config fehlt“
  (`ConfigCompiled.php:17-20`, ausgelöst in `bootstrap.php:11`, also vor dem
  Fehlerhandler). Der Front-Controller schreibt den Fatal ins Log
  (`project-public/index.php:17`, `:23-43`; CLI-Repo).
- Config-Schlüssel fehlt: `RuntimeException` (`ConfigCompiled.php:28-30`).
- Sprache aus `CONTENT_LANGS` ohne Fehlertexte: Start bricht ab
  (`AppBuilder.php:41-42`, `Lang/ErrorTexts.php:68`); leeres `CONTENT_LANGS`:
  `Lang/RequestLangResolver.php:32-35`.
- Ohne `templates/` und ohne `views`: Start bricht ab
  (`AppContext.php:192-198`).
- Nach dem Start fängt `ErrorHandler` alles (`AppBuilder.php:49-50`): 404 für
  unbekannte Adressen (`ErrorHandler.php:47-49`), sonst 500 mit Fehlerseite
  oder fester Minimalseite (`:54-92`).

### F02 Site-Definition und Seiten

Art: `SiteDefinition` Baustein; `PageAction` Fertigteil;
`Actions/Action.php` intern. Namen: `SiteDefinition`.

Träger: `SiteDefinition.php:53` (`load`), `:400` (`pages`), `:412`
(`tokenPages`), `Routes.php:43-53`, `Actions/PageAction.php:19-35`.

```yaml
# build/site.yaml
pages:
  - path: /leistungen
    artifact: leistungen/{lang}/index.html     # Artefakt unter var/cache/html
  - path: /notizen/{slug}
    artifact: notizen/{lang}/{slug}.html
```

```php
// Seiten einer Vorlage lesen (Bauwerkzeug und Tests):
foreach ($rt->site()->pages() as $page) { echo $page['path']; }
```

Fehlbenutzung:

- Artefakt fehlt: 404 mit Fehlerfragment `not-found`
  (`Actions/PageAction.php:30-32`, `Actions/Action.php:26-28`, `:15-24`); fehlt auch das
  Fragment: `RuntimeException` (`ResponseHelper.php:17-22`), dann 500.
- Seitenpfad `/captcha.png` oder `/tasks/dispatch`: Start bricht ab
  (`SiteDefinition.php:21`, `:318-320`).
- `{slug}` erlaubt nur `[A-Za-z0-9_-]` (`Routes.php:44`).
- `site.yaml` verletzt das Schema: `RuntimeException`
  (`SiteDefinition.php:62-65` Datei fehlt, `:72-76` YAML, `:84-90` Schema).

### F03 IP-Schutz

Art: Baustein. Namen: `IpResolver`, `IpHashService`, `IpSaltService`
(Bauwerkzeug). Alles unter `Security/IpSalt*`, `FileIpSaltStateStore`,
`TriggerReason` bleibt intern.

Träger: `IpResolver.php:9-20`, `Security/IpHashService.php:14`,
`Security/IpSaltService.php:39` (`resolveSalt`), `:45` (`resetSalt`);
verdrahtet in `AppContext.php:113-116`.

```php
$trust  = (bool) $rt->config()->get('TRUST_PROXY');
$ip     = $rt->ipResolver()->resolve($request, $trust);
$ipHash = $rt->ipHash()->hashIp($ip);   // Schlüssel für Ratenbegrenzung und CAPTCHA
```

Dieselben drei Zeilen stehen heute in `Actions/ContactSubmitAction.php:25-27`
und `Actions/ContactFormAction.php:36-38`.

Fehlbenutzung:

- `TRUST_PROXY` wahr: erstes Element von `X-Forwarded-For`, ungeprüft
  (`IpResolver.php:24-31`); ohne vorgeschalteten Proxy frei fälschbar, ein
  Angreifer wählt damit seinen Zähler.
- Kein `REMOTE_ADDR`: Rückfall `0.0.0.0` (`IpResolver.php:19`); alle
  teilen sich dann einen Zähler.
- Salzwechsel (`IpSaltService::resetSalt`) leert die CAPTCHA- und
  Zählerdateien (`Security/IpSaltResetExecutor.php:56-57`); offene Formulare
  erhalten dann „session_expired“ (siehe F05).
- Salzzustand unbrauchbar: neues Salz je nach Grund
  (`Security/IpSaltDecisionPolicy.php:14-27`).

### F04 Ratenbegrenzung

Art: Baustein. Namen: `RateLimiter` (Middleware-Form `rateLimit()` als neue
Form, A5).

Träger: `Security/RateLimiter.php:30-37` (`allow`), `:39-58`; Verbraucher:
`Actions/ContactSubmitAction.php:29-34`, `Actions/ContactFormAction.php:41-46`.

```php
// Baustein, heutiger Weg: 5 Anfragen je 600 s und IP
if (!$rt->rateLimiter()->allow('angebot_' . $ipHash, 5, 600)) {
    // Antwort liegt bei der Vorlage (siehe Fehlbenutzung)
}
// Middleware-Form (Vorschlag, trägt dieselbe Zeile): $routes->post(...)->add($rt->rateLimit('angebot', 5, 600))
```

Fehlbenutzung:

- Überschritten: `allow` liefert `false` und zählt nicht weiter
  (`Security/RateLimiter.php:51-53`). Der Kontakt antwortet 429 über
  `pageView->error()` mit den Texten `rate_limited_title` und
  `rate_limited_text` aus `contact/contact.yaml`
  (`Actions/ContactSubmitAction.php:72-81`; GET: `Actions/ContactFormAction.php:48-57`).
  Die Texte gehören zum Kontakt (`Contact/ContactMessages.php:141-150`); eine
  Vorlagen-Route muss eigene mitgeben. Die Antwort einer Middleware-Form ist
  ein Vorschlag (Offene Frage 2).
- Schlüssel werden auf `[a-zA-Z0-9_-]` gekürzt (`RateLimiter.php:69-72`):
  verschiedene Schlüssel können kollidieren.
- `max` ≤ 0 sperrt immer (`count >= max`, `:51`). Das Fenster steht nicht im
  Zustand; jeder Aufruf bestimmt es neu (`:46`).
- `windowSeconds` ≤ 0 ist Fehlbenutzung, kein Fehler: der Code prüft den Wert
  nicht. Bei 0 zählt nur, was in derselben Sekunde liegt; bei negativem Wert
  fällt jeder alte Zeitstempel aus dem Fenster (`:46`, `$timestamp >= $now -
  $windowSeconds`), `allow` liefert dann immer `true` (sofern `max` > 0). Es gibt
  keine Ausnahme und keine Sperre.
- Schreibfehler: `StorageException`/`RuntimeException` (`:60-66`), dann 500.

### F05 CAPTCHA

Art: Baustein `CaptchaService`; Fertigteil `Actions/CaptchaPngAction` (Route
`/captcha.png`, nur über `ContactModule`). Namen: `CaptchaService`
(Middleware-Form `captchaGuard()`, A5).

Träger: `Captcha/CaptchaService.php:33-50` (`createChallenge`), `:52-55`
(`getChallenge`), `:57-61` (`verify`), `:126-150` (`verifyLocked`), `:91-124`
(`renderPng`); `Actions/CaptchaPngAction.php:19-38`.

```php
$c   = $rt->captcha()->createChallenge($ipHash);        // captcha_id, solution_text, ...
$src = '/captcha.png?id=' . urlencode($c['captcha_id']); // Bild für das Formular
// beim Absenden (id und Antwort aus dem Formular, Felder captcha_id / captcha_answer):
$ok  = $rt->captcha()->verify($id, $answer, $ipHash);
// Middleware-Form (Vorschlag): ->add($rt->captchaGuard())  setzt nur das Attribut captcha_ok
```

Die Prüfzeilen stehen heute in `Actions/ContactSubmitAction.php:36-41`,
`:96-107`; die Challenge in `Actions/ContactFormAction.php:59-73`.

Fehlbenutzung:

- Falsche Antwort: `verify` liefert `false` und erhöht `fail_count`
  (`CaptchaService.php:141-144`); der Zähler wird sonst nirgends gelesen
  (nur `:45`, `:142`), die Challenge bleibt bis zum Ablauf benutzbar
  (`:172-180`, `:202-205`). Bremse ist allein die Ratenbegrenzung.
- Falscher IP-Hash, abgelaufene oder benutzte Challenge, unbekannte ID:
  `false` (`:129-136`).
- Leere ID oder Antwort: `false` ohne Aufruf des Dienstes
  (`Actions/ContactSubmitAction.php:98-100`).
- Kontakt bei falschem CAPTCHA: Status 400, Meldung `invalid`, oder
  `session_expired`, wenn der Zeitstempel in der ID noch in der TTL liegt, die
  Challenge aber fehlt (`ContactSubmitAction.php:121-127`, `:139-150`);
  das Formular bekommt eine neue Challenge und die eingegebenen Werte zurück
  (`:153-173`, `:162`). Der Vorschlag `captchaGuard()` bricht deshalb nicht
  ab, sondern setzt `captcha_ok`; die Aktion entscheidet wie `:43-52`.
- Bildroute: ID fehlt oder unbekannt: 404 „Not found“ als Text
  (`CaptchaPngAction.php:22-30`); ohne `ext-gd`: 500 „Captcha rendering
  failed“ (`CaptchaService.php:93-95`, `CaptchaPngAction.php:33-35`).
- Die Bild-URL ist absolut `/captcha.png` ohne Basispfad
  (`Actions/ContactFormAction.php:64`); mit `APP_BASE_PATH` zeigt sie neben
  die Route (Beobachtung, nicht Gegenstand dieses Entwurfs).

### F06 Formular (Schema, Prüfung, Zustand nach Fehler, Ansicht)

Art: `ContactForm`, `ContactMessages` Bausteine; `ContactView`,
`TwigContactView`, `HtmlContactView`, `ContactHtmlMarkers` Ansichten; die zwei
Schemadateien intern. Namen: wie heute. Eine Vorlage hat heute *ein*
Formularschema (`build/contact-form.yaml`, `Contact/ContactForm.php:37`); die
Beispiele unten und Fall H3 benutzen genau dieses. Ein Namensparameter für
mehrere Formulare (A7) wäre eine neue Funktion und steht nur als Offene Frage 3.

Träger: `Contact/ContactForm.php:33` (`load`), `:105` (`fields`), `:117`
(`extract`), `:130` (`isValid`), `:154` (`emptyValues`);
`Contact/ContactView.php:9-25`; `Contact/TwigContactView.php:24-55`;
`Contact/HtmlContactView.php:29-52`; `Contact/ContactHtmlMarkers.php:55-81`
(`fillForm`), `:84-96` (`fillSent`).

**Beispiel mit Twig** (eigene Ansicht, die `ContactView` erfüllt wie
`TwigContactView`; das Schema ist `build/contact-form.yaml` der Vorlage):

```php
$form = ContactForm::load($rt->templateRoot(), $rt->packageRoot()); // ein Schema je Vorlage
$view = new AngebotTwigView($rt->twig(), $rt->htmlCache());   // implements ContactView
// POST /angebot, nach IP-Hash und CAPTCHA wie in F03 bis F05:
$values = $form->extract((array) $request->getParsedBody());   // trimmt, Skalare
if (!$form->isValid($values)) {                                // Pflicht, E-Mail
    $c    = $rt->captcha()->createChallenge($ipHash);          // neue Challenge
    $html = $view->form($lang, $values, $c['captcha_id'],
        '/captcha.png?id=' . urlencode($c['captcha_id']), 'Bitte prüfen.');
    return ResponseHelper::html($response, $html, 400);        // Werte bleiben erhalten
}
```

`AngebotTwigView::form` rendert wie `Contact/TwigContactView.php:24-46` ein
eigenes Template und setzt Kopf und Fuß über `View/PageViewBuilder::base`
(`:7`, `TwigContactView.php:57-63`).

**Beispiel mit HTML-Marken** (Astro und andere Generatoren; das fertige HTML
liegt unter `var/cache/html`):

```php
$markers = new ContactHtmlMarkers($form);                       // data-contact-*
$view    = new HtmlContactView($rt->htmlCache(), $markers,
    'angebot/{lang}/index.html', 'angebot/{lang}/gesendet.html', '/angebot');
$html = $view->form($lang, $values, $captchaId, $captchaUrl, 'Bitte prüfen.');
```

`ContactHtmlMarkers::fillForm` setzt `action`, die Werte, `captcha_id`,
`captcha_answer` (immer geleert), das Bild und die Fehlerstelle
(`Contact/ContactHtmlMarkers.php:67-78`). Die Markenmenge ist fest:
`data-contact-form`, `-captcha`, `-error`, `-sent`, `-fields` (`:30-34`).

Fehlbenutzung:

- Ungültige Werte: Pflichtfeld leer oder E-Mail ungültig
  (`Contact/ContactForm.php:146-150`); Nicht-Skalar wird zu `''`
  (`:122-124`). Der Kontakt antwortet 400 mit den eingegebenen Werten und neuer
  Challenge (`Actions/ContactSubmitAction.php:43-52`, `:128`).
- Schema nennt `captcha_id`/`captcha_answer` oder ein Feld doppelt: Start
  bricht ab (`ContactForm.php:82-92`); Schemadatei fehlt:
  `ContactForm.php:42-44`; Schema ungültig: `:57-63`.
- Marke fehlt oder doppelt: `RuntimeException` „Kontakt-HTML unvollständig
  markiert“ (`ContactHtmlMarkers.php:65`, `:88`, `:291-298`); Prüfung vorab:
  `formProblems` (`:41`), `sentProblems` (`:47`).
- Artefakt fehlt: `RuntimeException` „Kontakt-HTML fehlt“
  (`Contact/HtmlContactView.php:58-60`).
- Meldung fehlt für eine Sprache: `ContactMessages::text` wirft
  (`Contact/ContactMessages.php:141-147`).
- Modus Twig ohne `templates/`: Start bricht ab
  (`Module/ContactModule.php:88-93`).
- Ein zweites Formular gibt es heute nicht: `load` liest immer
  `build/contact-form.yaml` (`ContactForm.php:37`); ein eigener Name wäre A7.

### F07 Kontaktformular und Token-Seite als Fertigteil aus site.yaml

Art: `ContactModule` Fertigteil (Name für `site.yaml`: `module: contact`);
`ContactFormAction`, `ContactSubmitAction` Fertigteil (kein öffentlicher Name);
`TokenViewMiddleware` Fertigteil (aus `pages`). Beide Fertigteile stehen
unverändert zur Verfügung; die Vorlage schreibt nur `build/site.yaml` und ihre
Artefakte.

Träger: `Module/ContactModule.php:32-64` (`register`), `:81-113` (`view`);
`Actions/ContactFormAction.php:23-32`; `Actions/ContactSubmitAction.php:23-70`;
`Routes.php:25-40` (Module), `:43-53` (Seiten, Token-Seite).

```yaml
# build/site.yaml (Karriere und Testvorlage; Handwerk setzt zusätzlich view: html)
modules:
  - module: contact
    path: /kontakt
    # view: html, form: kontakt/{lang}/index.html, sent: kontakt/{lang}/gesendet.html
pages:
  - path: /cv
    artifact: cv-public.{lang}.html
    private_artifact: cv-private-{profile}.{lang}.html   # Token-Seite
```

Die Vorlage liefert außerdem `build/contact-form.yaml` (Felder) und
`contact/contact.yaml` (Meldungen, Mail), siehe `vorlagen/karriere/build` und
`vorlagen/karriere/contact` im CLI-Repo.

Verhalten bei Fehlbenutzung (die Fälle CAPTCHA, Ratenbegrenzung, Formularwerte und
Token sowie Versand und Konfiguration):

| Fall | Folge | Beleg |
|---|---|---|
| CAPTCHA falsch oder fehlt | 400, Formular mit Werten und neuer Challenge, Meldung `invalid`/`session_expired` | `Actions/ContactSubmitAction.php:41-52`, `:121-137` |
| Ratenbegrenzung überschritten | POST und GET: 429 mit Fehlerseite aus `contact.yaml`-Texten | `ContactSubmitAction.php:32-33`, `:72-81`; `ContactFormAction.php:27-28`, `:48-57` |
| Ungültige Formularwerte | 400, Werte bleiben, `captcha_answer` leer | `ContactSubmitAction.php:43-52`; `Contact/ContactHtmlMarkers.php:74` |
| Token falsch oder abgelaufen (Token-Seite) | 403 Fragment `token-invalid` | `Middleware/TokenViewMiddleware.php:45-56`; `Security/TokenService.php:164-171` |
| Token fehlt (Token-Seite) | öffentliche Seite, kein Fehler | `Middleware/TokenViewMiddleware.php:33-35` |
| Gültiger Token, privates Artefakt fehlt | 404 `not-found` | `Middleware/TokenViewMiddleware.php:65-73` |
| Versand schlägt fehl | `send` liefert `false`: 500 mit Meldung `send_failed` und Formular; PHPMailer wirft dagegen (`new PHPMailer(true)`, `Mail/MailService.php:47`): 500 über `ErrorHandler` | `ContactSubmitAction.php:54-65`; `ErrorHandler.php:51-80` |
| Modul unbekannt oder Klasse fehlt | Start bricht ab | `Module/ModuleRegistry.php:54-56`, `:81-92` |

### F08 Mail

Art: Baustein. Namen: `MailService`, `MailMessage` (aus `Mail/`; die leere
Datei `Contact/MailService.php` ist ein Rest und fällt weg).

Träger: `Mail/MailService.php:12-22` (`send`), `:44-54`, `:56-70`;
`Mail/MailMessage.php:13-16` (`subject`); Verbraucher:
`Actions/ContactSubmitAction.php:54-56`, `Task/TaskRunner.php:131-138`.

```php
$sent = $rt->mailer()->send(new MailMessage(
    module: 'Angebot', title: 'Neue Anfrage von ' . $name, body: $text));
```

Fehlbenutzung:

- `MAIL_TO_EMAIL` keine gültige Adresse: `RuntimeException`
  (`Mail/MailService.php:14-17`).
- `MAIL_STDOUT` an: nichts wird versendet, `send` liefert `true`
  (`:18-19`, `:25-42`).
- `SMTP_ENCRYPTION` weder `none` noch `tls`: `RuntimeException` (`:64-69`).
- Versandfehler: PHPMailer ist mit Ausnahmen angelegt (`:47`); die Ausnahme
  läuft in den `ErrorHandler` (500). Der Zweig `send_failed` bei `false`
  (`Actions/ContactSubmitAction.php:56-65`) greift danach nur, wenn `send`
  `false` liefert. Ein einziger Empfänger aus der Konfiguration (`:14`, `:50`).
- Der Task-Runner fängt Mailfehler und loggt sie (`Task/TaskRunner.php:122-129`).

### F09 Token und Token-Seite

Art: `TokenService`, `TokenIssuanceService`, `TokenSubjectResolver`,
`SiteTokenSubjectResolver` Bausteine; `TokenViewMiddleware` und
`TokenTaskHandler` Fertigteile. Namen für Vorlagen: `TokenService`,
`TokenSubjectResolver`, `TokenViewMiddleware`; `TokenIssuanceService` und
`SiteTokenSubjectResolver` sind Bauwerkzeug (nur `LocalTokenCli`,
Abschnitt 5); `tokenGate()` als neue Form (A5).

Träger: `Security/TokenService.php:24-38` (`verify`, `findProfileForToken`),
`:44-51` (`isExpired`), `:93-114` (`add`), `:120` (`list`), `:133`
(`revoke`), `:164-171` (nur aktive Einträge), `:224` (`isValidProfile`);
`Security/TokenIssuanceService.php:17-25`, `:39-43`;
`Security/SiteTokenSubjectResolver.php:25-45`, `:48-57`;
`Middleware/TokenViewMiddleware.php:27-75`; `Task/Token/TokenTaskHandler.php:27-81`.

```php
// Token prüfen (eigene Aktion oder Middleware); heute nur über den Query-Parameter token
$token = (string) ($request->getQueryParams()['token'] ?? '');
if ($token !== '') {                                          // TokenViewMiddleware.php:31-35
    $profile = $rt->tokens()->findProfileForToken($token);    // null: unbekannt oder abgelaufen
    $ok      = $profile !== null && $rt->tokens()->verify($profile, $token);
}   // $token === '': die Anfrage läuft weiter, wie heute (kein Fehler)
// Middleware-Form (Vorschlag): ->add($rt->tokenGate())  trägt TokenViewMiddleware.php:31-56;
// falscher Token: 403, fehlender Token: durchgereicht (Offene Frage 1)
```

Ausgabe von Token läuft heute als Aufgabe (`token_add`, `token_list`,
`token_revoke`, `Task/Token/TokenTaskHandler.php:38-44`) und über die CLI
(`LocalTokenCli`, CLI-Repo); eine Vorlage schreibt dafür keinen Code.

Fehlbenutzung:

- **Token fehlt**: `TokenViewMiddleware` reicht die Anfrage an die öffentliche
  Seite durch (`:33-35`); der Baustein selbst lehnt `''` nicht ab, er findet
  nur kein Profil (`TokenService.php:29-38`). Es gibt keine „Token
  verlangt“-Entscheidung; Offene Frage 1.
- Token unbekannt, abgelaufen oder Profilname ungültig: 403 mit dem Fragment
  `token-invalid` (`:45-56`). Abgelaufen und nie gültig sind nicht
  unterscheidbar (`TokenService.php:164-171`); `isExpired` (`:44`) nutzt die
  Middleware nicht.
- Gültiger Token, privates Artefakt fehlt: 404 `not-found` (`:65-73`); fehlt
  das Fragment, `RuntimeException` (`ResponseHelper.php:17-22`), dann 500.
- Das Profil kommt aus `profile` oder wird über den Token gefunden (`:41-44`);
  ein Token eines anderen Profils ergibt 403.
- Ausgabe für ein Profil ohne Seite: `InvalidArgumentException`
  (`Security/TokenIssuanceService.php:39-43`); ungültiger Profilname zuerst
  (`SiteTokenSubjectResolver.php:27-31`, `TokenService.php:95-97`).

### F10 Sprache

Art: `LangResolver`, `RequestLangResolver`, `LanguageProjection`,
`I18nResourceInterface` Bausteine; `LangMiddleware` Fertigteil;
`AcceptHeader`, `AcceptHeaderItem`, `HeaderUtils` intern. Namen: wie heute;
Middleware-Zugang `$rt->lang()` (neue Form, A5: liefert die `LangMiddleware`,
die `Routes.php:42` heute baut).

Träger: `Middleware/LangMiddleware.php:24-33`, `:35-42`;
`Lang/RequestLangResolver.php:12-24`, `:28-38`; `Lang/LangResolver.php:24`
(`fromHeader`); `Lang/LanguageProjection.php:12-24`;
`Lang/I18nResourceInterface.php:8`.

```php
$routes->get('/preise', $aktion)->add($rt->lang());            // setzt das Attribut lang
$lang = (string) $request->getAttribute('lang');

// Inhalt je Sprache aus einer Vorlagenklasse (Karriere: Contact/ContactContent.php:8-16)
final class PreisInhalt implements I18nResourceInterface {
    public function forLanguage(string $language): array { /* ... */ }
}
```

Fehlbenutzung:

- Weder `?lang` noch passender `Accept-Language`: Antwort 300 mit
  Sprachauswahl (`LangMiddleware.php:28-30`, `:35-42`).
- `?lang` außerhalb von `CONTENT_LANGS`: ignoriert, der Header entscheidet
  (`RequestLangResolver.php:12-24`); leeres `CONTENT_LANGS`: `RuntimeException`
  (`:32-35`).
- Aktion ohne `lang()`-Middleware: das Attribut fehlt, `(string) null` ist `''`
  (etwa `Actions/PageAction.php:24`) und der Artefaktpfad hat eine leere Sprache.
- `LanguageProjection` mit leerer Sprache: `InvalidArgumentException`
  (`Lang/LanguageProjection.php:14-16`).

### F11 Aufgaben

Art: `TaskHandler`, `TaskResult`, `QueuedTask` Bausteine (Erweiterungspunkt);
`TaskRunner`, `QueuedTaskFile` intern; `TaskAction` Fertigteil (Route
`/tasks/dispatch`). Namen: `TaskHandler`, `TaskResult`, `QueuedTask`.

Träger: `Task/TaskHandler.php:5-18`, `Task/TaskResult.php:13-21`,
`Task/QueuedTask.php:17-25`, `Task/TaskRunner.php:23-62`, `:75-98`,
`Module/SiteModule.php:31` (`taskHandlers`), `Module/ModuleRegistry.php:66-75`,
`AppContext.php:122-134`, `Actions/TaskAction.php:13-18`.

Eigene Aufgabe mit Handler (so heute in der Testvorlage, CLI-Repo
`tests/vorlage/php/Runtime/EchoTaskHandler.php:10-28`,
`EchoModule.php:42-45`):

```php
final class EchoTaskHandler implements TaskHandler {
    public const TYPE = 'echo';
    public function types(): array { return [self::TYPE]; }
    public function canHandle(string $type): bool { return $type === self::TYPE; }
    public function handle(QueuedTask $task, string $appRoot): TaskResult {
        return TaskResult::ok($task->get('argument'));        // oder TaskResult::fail('...')
    }
}
// im SiteModule der Vorlage:
public function taskHandlers(Runtime $rt, array $entry): array { return [new EchoTaskHandler()]; }
```

```yaml
modules:
  - module: Testvorlage\Runtime\EchoModule      # Klassenname: Modul der Vorlage
    path: /echo
```

```ini
; var/tasks/echo-1.ini, wird von außen abgelegt (CLI, Deploy); GET /tasks/dispatch führt aus
[task]
type = echo
task_id = echo-1
argument = hallo
```

Fehlbenutzung:

- Zwei Handler für denselben Typ: `RuntimeException`, der Start bricht ab
  (`Task/TaskRunner.php:42-48`).
- Typ ohne Handler: Ergebnis `fail` „Kein Handler für Task-Typ“ (`:113-120`).
- Handler wirft: abgefangen, `TaskResult::fail` (`:95-97`); die Ergebnisdatei
  `var/tasks/results/<task_id>.result` enthält `error: <Text>` (`:101-110`).
- `.ini` ohne `type`: `RuntimeException` (`Task/QueuedTaskFile.php:18-20`) und
  damit `fail`; ohne `task_id` gibt es keine Ergebnisdatei
  (`TaskRunner.php:103-105`).
- Die Aufgabendatei wird nach dem Lauf gelöscht (`:79-81`). Mailfehler bei der
  Meldung werden nur geloggt (`:122-129`).
- Nichts im Paket legt Aufgaben ab (`TaskRunner.php:12-13` liest nur);
  `/tasks/dispatch` hat keine Prüfung (`Routes.php:55-56`) und antwortet
  `ok:<n>` oder `idle` (`Actions/TaskAction.php:15-17`).

### F12 Veröffentlichen und Slot-Wechsel

Art: `PublishTaskHandler`, `DeploySwitchTaskHandler` Fertigteile (ab Werk,
`AppContext.php:211-225`); alles unter `Task/Deploy/` sonst und
`slot-patterns.json` intern. Keine Namen für Vorlagen; die Aufgaben sind
Schnittstelle zur CLI.

Träger: `Task/Publish/PublishTaskHandler.php:33` (`TYPE`), `:59-` (`handle`),
`:69` (`publish`), `:113` (`removeStale`);
`Task/Deploy/DeploySwitchTaskHandler.php:30` (`handle`),
`Task/Deploy/SlotSwitchCommand.php:21-30`, `:84` (`validatePreparedSlots`),
`Task/Deploy/DeploySwitcher.php:17` (`switchTo`).

```ini
[task]
type = publish          ; übernimmt var/tmp/publish/html nach var/cache/html
task_id = pub-1

[task]
type = deploy_switch    ; Schlüssel app, vendor, pipeline_run_id
task_id = dep-1
```

`var/cache/html` gehört dem Build: Nach dem Schreiben aller neuen Dateien
löscht `publish` dort jede Datei, die nicht im HTML-Staging liegt (Vergleich
über den relativen Pfad, auch in Unterordnern), und entfernt dabei leer
gewordene Unterordner; `var/cache/html` selbst bleibt. Ein symbolischer Link,
der im Staging fehlt, wird selbst gelöscht, sein Ziel bleibt. `public/` bleibt
unberührt: Dort wird nur geschrieben, nie gelöscht. Die Ergebnismeldung nennt
die Zahl der gelöschten Dateien („Veröffentlicht: n HTML-Datei(en), m
public-Datei(en), k Datei(en) gelöscht“).

Fehlbenutzung:

- `publish` ohne HTML im Staging: `RuntimeException` (`PublishTaskHandler.php:162`);
  `index.php` oder `.htaccess` im `public`-Staging: `RuntimeException`
  (`:166-175`, `:42`). Das Staging wird danach gelöscht (`:62-66`).
- `publish` mit `var/cache/html` als symbolischem Link oder mit einem Link
  als Ordner auf dem Weg zu einer Zieldatei: `RuntimeException`, die den Pfad
  nennt (`:185-202`, `checkHtmlTarget`). Die Prüfung läuft vor dem ersten
  Schreiben.
- Bei den Prüffehlern oben wird weder geschrieben noch gelöscht. Scheitert
  das Schreiben einer Datei, wird nichts gelöscht; bereits geschriebene Dateien
  bleiben liegen (Schreiben `:80-81`, Aufräumen erst danach `:82-85`).
- `publish`: Lässt sich eine nicht im Staging vorhandene Datei unter
  `var/cache/html` nicht löschen, endet der Task mit `RuntimeException`, die
  den Pfad nennt (`:147`; Ergebnis `fail`).
- `deploy_switch` ohne `pipeline_run_id`: `RuntimeException`
  (`SlotSwitchCommand.php:17`); Vendor-Sentinel fehlt oder ungültig:
  `:49-58`; Slot fehlt oder leer: `:110-133`.
- Alle Fehler enden als `fail` im Ergebnis (`Task/TaskRunner.php:95-97`).

### F13 Laufzeit- und Fehlerseiten, HTML-Cache

Art: `SiteHtmlCache` Baustein; `ResponseHelper`, `ErrorTexts` Bausteine;
`RuntimePageView`, `TwigRuntimePageView`, `HtmlRuntimePageView`,
`RuntimePageMarkers`, `PageViewBuilder` Ansichten; `ErrorHandler`
Fertigteil; `HtmlDom` intern. Namen für Vorlagen: wie heute, außer `ErrorTexts`
und `RuntimePageMarkers`: beide sind Bauwerkzeug (nur `FeatureTestCase` bzw.
`RuntimeViewsCheck`, Abschnitt 5).

Träger: `SiteHtmlCache.php:20-24` (`getPageHtml`), `:26-` (`savePageHtml`),
`:91-100` (Fehlerfragmente); `ResponseHelper.php:10-62`;
`View/RuntimePageView.php:15-38`; `View/TwigRuntimePageView.php:26`, `:52`,
`:68`; `View/HtmlRuntimePageView.php:30`, `:38`, `:52`; `ErrorHandler.php:25-52`;
`AppContext.php:181-203` (Wahl Twig oder HTML).

```php
$html = $rt->htmlCache()->getPageHtml('angebot/' . $lang . '/index.html'); // null, wenn nicht gebaut
if ($html === null) {
    return ResponseHelper::errorFragment($response, $rt->htmlCache(), 'not-found', $lang, 404);
}
return ResponseHelper::html($response, $html);                // Content-Type, nosniff
// Fehlerseite in der Sprache der Anfrage (Twig oder views je nach Vorlage):
$page = $rt->pageView()->error($lang, 'Zu viele Anfragen', 'Bitte später erneut.');
```

Fehlbenutzung:

- Pfad mit `..` oder absolut: `InvalidArgumentException`
  (`SiteHtmlCache.php:36-48`).
- Fehlerfragment fehlt: `RuntimeException` (`ResponseHelper.php:17-22`,
  `ErrorHandler.php:177-183`).
- Marke fehlt in Sprachauswahl oder Fehlerseite (HTML-Weg):
  `RuntimeException` über `RuntimePageMarkers` (`View/RuntimePageMarkers.php:88`,
  `:119`, `:135`); Titel und Meldung der Sprachauswahl fehlen im Twig-Weg:
  `TwigRuntimePageView.php:28-33`.
- Fehlerseite selbst nicht darstellbar: feste Minimalseite
  (`ErrorHandler.php:71-77`, `:84-92`); Sprache ohne `ErrorTexts`:
  `RuntimeException` (`Lang/ErrorTexts.php:52-58`).

### F14 Laufzeit-Module

Art: `SiteModule` Baustein (Erweiterungspunkt, öffentlich); `ModuleRegistry`
intern, Baustein nur für Bauwerkzeuge (die CLI importiert nur `AUTOLOAD_FILE`,
`BuildPlan.php:25`, CLI-Repo; Abschnitt 5). Namen: `SiteModule`; Signatur im Entwurf mit `Runtime` statt
`AppContext` (A4).

Träger: `Module/SiteModule.php:21-31`; `Module/ModuleRegistry.php:48-58`
(`module`), `:78-106` (Klasse der Vorlage laden); `Routes.php:25-40`
(eingebaut: am Anwendungsobjekt; Klasse: Gruppe am `path`).

```php
final class AngebotModule implements SiteModule {
    public function register(RouteCollectorProxyInterface $routes, Runtime $rt, array $entry): void { /* Fall H3 */ }
    public function taskHandlers(Runtime $rt, array $entry): array { return []; }
}
```

Fehlbenutzung (alle brechen den Start ab, `Module/ModuleRegistry.php`):

- Name ohne Namensraum und nicht `contact`: „Unbekanntes Modul“ (`:54-56`).
- `autoload.php` der Vorlage fehlt: `:96-106`; Klasse fehlt: `:81-86`;
  Klasse erfüllt `SiteModule` nicht: `:87-92`.
- Bei Klassenmodulen steht `path` für die Gruppe (`Routes.php:32-39`); der
  Pfad `''` in der Route meint die Gruppe selbst (Testvorlage `EchoModule.php:30`).

### F15 Grundlagen

Art: `ConfigCompiled`, `SchemaValidator`, `FileStorage`, `StorageException`,
`RuntimeAtomicWriter`, `RuntimeLockRunner`, `TwigFactory`, `QueryString`
Bausteine; `Request`, `Response` intern (ohne Nutzer). Namen für Vorlagen: wie
heute, außer `TwigFactory` und `QueryString` (Bauwerkzeug, Abschnitt 5).

Träger: `ConfigCompiled.php:13-30`; `SchemaValidator.php:12-14`;
`Storage/FileStorage.php:9-84`; `Runtime/RuntimeLockRunner.php:21`
(`runWithLock`); `Runtime/RuntimeAtomicWriter.php:7`; `Templating/TwigFactory.php:11-40`;
`Url/QueryString.php:28-57`.

```php
$mailTo = $rt->config()->get('MAIL_TO_EMAIL');                // Schlüssel fehlt: RuntimeException
$errors = (new SchemaValidator($schemaPath))->validate($data); // list<string>, leer = gültig
(new RuntimeLockRunner($rt->appRoot() . '/var/state/locks'))->runWithLock('angebot_zaehler', fn () => 1);
```

Fehlbenutzung:

- Unbekannter Config-Schlüssel: `RuntimeException`
  (`ConfigCompiled.php:28-30`).
- Schreibfehler im Speicher: `StorageException` (`Storage/FileStorage.php:43`,
  `:46`, `:57`, `:60`); `ErrorHandler` zeigt dafür den Text `storage`
  (`ErrorHandler.php:56-59`).
- Sperre nicht rechtzeitig erhalten (`timeoutMs`, Standard 300):
  `RuntimeLockRunner.php:14-21`.

### 3.1 Fall H3: eigene Route mit IP-Schutz, CAPTCHA und Token-Prüfung

Angebotsformular der Handwerk-Vorlage: eigene POST-Route mit
Ratenbegrenzung, CAPTCHA, Token-Prüfung und Mail. Zeilenträger je Schritt in
der Kommentarspalte. Das Beispiel entspricht der Skizze aus dem Bead; die vier
Middleware-Zeilen sind *neue Form* (A5). Es zeigt nur heutiges Verhalten:
`tokenGate()` lehnt einen falschen Token mit 403 ab und reicht einen fehlenden
durch (`TokenViewMiddleware.php:33-35`); ein Wächter, der einen fehlenden Token
ablehnt, ist Offene Frage 1 und nicht Teil des Beispiels. Das Formular nutzt das
eine Formularschema der Vorlage (`build/contact-form.yaml`); A7 kommt nicht vor.

```php
final class AngebotModule implements SiteModule        // build/site.yaml: module: Handwerk\Runtime\AngebotModule, path: /angebot
{
    public function register(RouteCollectorProxyInterface $routes, Runtime $rt, array $entry): void
    {
        // Slim führt die zuletzt hinzugefügte Middleware zuerst aus:
        // Sprache, dann Ratenbegrenzung, dann CAPTCHA, dann Token (wie ContactSubmitAction.php:29-41).
        $routes->post('', new AngebotSenden($rt))
            ->add($rt->tokenGate())                    // trägt TokenViewMiddleware.php:31-56, TokenService::verify :24;
                                                       // falscher Token 403, fehlender wird durchgereicht (Offene Frage 1)
            ->add($rt->captchaGuard())                 // trägt CaptchaService::verify :57, ContactSubmitAction.php:96-107
            ->add($rt->rateLimit('angebot', 5, 600))   // trägt RateLimiter::allow :30, ContactSubmitAction.php:29-34
            ->add($rt->lang());                        // LangMiddleware.php:24-33
    }
    public function taskHandlers(Runtime $rt, array $entry): array { return []; }
}

final class AngebotSenden
{
    public function __construct(private Runtime $rt) {}
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $lang   = (string) $request->getAttribute('lang');
        $form   = ContactForm::load($this->rt->templateRoot(), $this->rt->packageRoot()); // ein Schema je Vorlage, ContactForm.php:33
        $values = $form->extract((array) $request->getParsedBody());         // ContactForm.php:117
        if (!$form->isValid($values) || $request->getAttribute('captcha_ok') !== true) {
            // Formular erneut mit Werten und neuer Challenge, Status 400 (ContactSubmitAction.php:113-137, :153-173)
        }
        $this->rt->mailer()->send(new MailMessage('Angebot', 'Neue Anfrage', /* ... */));  // MailService.php:12
        return ResponseHelper::html($response, '...gesendet...');
    }
}
```

Ohne die neuen Middleware-Formen (heutiger Weg, nur Bausteine; in jeder
Aktion einer Vorlage möglich):

```php
$ipHash = $rt->ipHash()->hashIp($rt->ipResolver()->resolve($request, (bool) $rt->config()->get('TRUST_PROXY')));
if (!$rt->rateLimiter()->allow('angebot_' . $ipHash, 5, 600)) { /* 429 */ }
$token = (string) ($request->getQueryParams()['token'] ?? '');
if ($token !== '') {                                      // fehlender Token: durchgereicht, TokenViewMiddleware.php:33-35
    $profile = $rt->tokens()->findProfileForToken($token);
    if ($profile === null || !$rt->tokens()->verify($profile, $token)) {   // TokenViewMiddleware.php:45-56
        return ResponseHelper::errorFragment($response, $rt->htmlCache(), 'token-invalid', $lang, 403);
    }
}
$post = (array) $request->getParsedBody();
$ok   = $rt->captcha()->verify(trim((string) ($post['captcha_id'] ?? '')), trim((string) ($post['captcha_answer'] ?? '')), $ipHash);
```

Was die Vorlage bei Fehlbenutzung erhält (heutiger Code des einzigen Nutzers
dieser Bausteine, `ContactSubmitAction`/`TokenViewMiddleware`; die Antworten der
neuen Middleware-Formen sind Vorschlag und folgen diesem Verhalten):

| Fehlbenutzung | heutiges Verhalten | Beleg |
|---|---|---|
| Token fehlt | heute durchgereicht, kein Fehler: die Token-Seite liefert die öffentliche Seite, der „heutige Weg“ oben lässt die Anfrage weiterlaufen; ein Wächter gegen fehlenden Token ist Offene Frage 1 | `Middleware/TokenViewMiddleware.php:33-35` |
| Token falsch, abgelaufen, Profilname ungültig | 403, Fragment `token-invalid` | `TokenViewMiddleware.php:45-56`; `Security/TokenService.php:164-171`, `:224` |
| CAPTCHA falsch, leer oder ohne Challenge | Prüfung `false`; Kontakt: 400 mit Werten, neuer Challenge und Meldung `invalid` bzw. `session_expired` | `Captcha/CaptchaService.php:57-61`, `:126-150`; `ContactSubmitAction.php:41-52`, `:121-137`, `:162` |
| Ratenbegrenzung überschritten | `allow` liefert `false`; Kontakt: 429 mit Fehlerseite (Texte der Vorlage nötig) | `Security/RateLimiter.php:51-53`; `ContactSubmitAction.php:32-33`, `:72-81` |
| Ungültige Formularwerte | 400, Werte bleiben, `captcha_answer` leer | `Contact/ContactForm.php:130-151`; `ContactSubmitAction.php:43-52`; `ContactHtmlMarkers.php:74` |
| Mailversand scheitert | `false`: 500 mit Meldung `send_failed`; PHPMailer-Ausnahme: 500 über `ErrorHandler` | `ContactSubmitAction.php:54-65`; `Mail/MailService.php:47`; `ErrorHandler.php:51-80` |
| Fehlerfragment oder Artefakt fehlt | `RuntimeException`, dann 500 | `ResponseHelper.php:17-22` |
| Route fehlt (kein `/captcha.png`) | Bild 404, sofern kein Kontaktmodul die Route anmeldet | `Module/ContactModule.php:62-63`; `Actions/CaptchaPngAction.php:22-30` |

## 4. Namensraum und Einstieg

**Namensraum (A1, A2).** `Gaksash\Runtime` ersetzt `App\Http`; die
Unternamensräume bleiben (`Gaksash\Runtime\Security`, `\Captcha`, `\Contact`,
`\Lang`, `\Mail`, `\Middleware`, `\Module`, `\Task`, `\View`, `\Storage`,
`\Runtime` (Dateisperre und Schreiber), `\Templating`, `\Url`). Das
Verzeichnis `src/Http/` bleibt zunächst:

```json
"autoload": { "psr-4": { "Gaksash\\Runtime\\": "src/Http/" } }
```

Die Fassade `Gaksash\Runtime\Runtime` liegt dann in `src/Http/Runtime.php`
neben dem Unternamensraum `Gaksash\Runtime\Runtime\` (Dateisperre und
Schreiber, `src/Http/Runtime/`). Beides ist zulässig, aber missverständlich.
Alternative: die Fassade heißt `Gaksash\Runtime\App` (Offene Frage 6).

**Liste öffentlicher Namen (Vorschlag).**

- Einstieg: `Runtime` (`run`, Zugriffe aus Abschnitt 3).
- Bausteine: `ConfigCompiled`, `SiteDefinition`, `SiteHtmlCache`, `IpResolver`,
  `IpHashService`, `RateLimiter`, `TokenService`, `TokenSubjectResolver`,
  `CaptchaService`, `ContactForm`, `ContactMessages`, `MailService`,
  `MailMessage`, `LangResolver`, `RequestLangResolver`, `LanguageProjection`,
  `I18nResourceInterface`, `SchemaValidator`, `FileStorage`,
  `StorageException`, `RuntimeAtomicWriter`, `RuntimeLockRunner`, `SiteModule`,
  `TaskHandler`, `TaskResult`, `QueuedTask`, `ResponseHelper`.
- Ansichten: `ContactView`, `TwigContactView`, `HtmlContactView`,
  `ContactHtmlMarkers`, `RuntimePageView`, `TwigRuntimePageView`,
  `HtmlRuntimePageView`, `PageViewBuilder`.
- Fertigteile: `LangMiddleware`, `TokenViewMiddleware` als Klassen; als
  Erklärung in `build/site.yaml`: `module: contact`, `view: html`, `pages`,
  `private_artifact`, `views`, `module: <Klasse>`.
- Neue Formen (A5): `Runtime::rateLimit()`, `captchaGuard()`, `tokenGate()`,
  `lang()`.
- Bauwerkzeuge (Abschnitt 5; `@internal`, nur CLI, keine Zusage für Vorlagen):
  `IpSaltService`, `TokenIssuanceService`, `SiteTokenSubjectResolver`,
  `ErrorTexts`, `RuntimePageMarkers`, `TemplateRoot`, `TwigFactory`,
  `QueryString`, `AppBuilder`, `ModuleRegistry`. Zu ersetzen, nicht
  öffentlich: `AppContext` durch `Runtime`.
- Alles andere gilt als intern und wird mit `@internal` gekennzeichnet; die
  README listet heute weniger (`README.md:30-60`: `SiteModule`, `TaskHandler`,
  `TaskResult`, `QueuedTask`, `TokenSubjectResolver`, `AppContext`,
  `run_bootstrap`) und wäre nachzuziehen.
- Umgesetzt (L5): Öffentlich sind `Runtime`, `LangMiddleware`,
  `TokenViewMiddleware` und jede Klasse, deren *Art* in Abschnitt 2.2
  Baustein oder Ansicht lautet. Die acht Bauwerkzeug-Klassen (oben) stehen
  dort als Art `intern`, öffentlich `nein (Bauwerkzeug, nur CLI)`; in
  Abschnitt 3 erscheinen sie weiter bei ihrer Funktion. Alle übrigen Klassen
  tragen `@internal` im Klassen-Docblock, die Bauwerkzeuge mit dem Vermerk
  „Nur für die CLI“. Die README-Liste „Öffentliche Schnittstelle“
  nennt genau die Klassen ohne `@internal`; ein Test prüft das.

**Einstieg ohne Paketnamen (A3).** Heute steht in
`project-public/index.php:19` (CLI-Repo) die Zeile
`require $vendorDir . '/{{RUNTIME_PACKAGE}}/src/Http/bootstrap.php';`; der
Platzhalter wird beim Einrichten ersetzt (`ProjectPublicFiles.php:20`,
`:106-109`, Test `tests/py/test_slot_store.py:188`). Composer lädt Funktionen
nicht selbst, deshalb braucht `bootstrap.php` den Pfad.

Vorschlag A (empfohlen): `Gaksash\Runtime\Runtime::run($appRoot)` als
statische Methode; Composers PSR-4-Autoload findet sie, `index.php` kommt
ohne Paketnamen aus (Beispiel in F01). `run` macht, was
`bootstrap.php:8-13` macht, ohne `require autoload` (das tut `index.php`).
Die `deploy-inject`-Zeile (`index.php:13-14`) bleibt.

Vorschlag B: `composer.json` bekommt `autoload.files` auf `bootstrap.php`;
`index.php` ruft nach `require vendor/autoload.php` weiter
`run_bootstrap($appSlot, $vendorDir)`. Der Preis: eine globale Funktion und der
Eintrag in `composer.json` (hier nicht geändert).

Beide Vorschläge sind Annahmen und ändern `README.md` (Einstieg) sowie die
Prüfskripte `tests/pruef/require-pruefen.sh` und `readme-pruefen.sh`
(Folgevorgang).

## 5. Folgen für die Laufzeit-Klassen der CLI

Die Vorgabe nannte 24 Laufzeit-Klassen, die die CLI importiert. Die Zahl wird
hier nicht übernommen, sondern mit diesem Befehl gezählt (im Verbraucher-Repo,
Stand 7f210ad, `/references/geruest`):

```sh
grep -rhoE 'App\\{1,2}Http(\\{1,2}[A-Za-z0-9]+)+' src/cli scripts bin \
  | sed 's/\\\\/\\/g' | sort -u | wc -l
```

Ergebnis: **21** verschiedene Klassen. Mit `src/Testing` (Testhilfe
`FeatureTestCase`) im Pfad ergibt derselbe Befehl **25**; die vier zusätzlichen
sind `AppBuilder`, `ErrorTexts`, `IpHashService` und `ConfigCompiled`, die
`src/cli` nicht nennt. Die Tabelle unten umfasst die 25 und trennt nach
Herkunft; die Zahl 24 lässt sich damit nicht reproduzieren (Offene Frage 5).

Empfehlung: **öffentlich** = Teil der Zusage für Vorlagen (Abschnitt 4);
**Bauwerkzeug** = von der CLI genutzt, aber ohne Zusage für Vorlagen
(`@internal` mit Vermerk „nur CLI“; im README-Abschnitt „Bauwerkzeuge (nur CLI)“, nicht in der Liste der öffentlichen Namen); **ersetzen** = die CLI braucht die Klasse
nicht in dieser Form.

| Klasse (`App\Http\…`, künftig `Gaksash\Runtime\…`) | genannt von (CLI-Repo) | Empfehlung |
|---|---|---|
| `Captcha\CaptchaService` | `CaptchaCommand`, `FeatureTestCase` | öffentlich |
| `Contact\ContactForm` | `ContactModuleValidator`, `SiteBuildService` | öffentlich |
| `Contact\ContactHtmlMarkers` | `ContactHtmlCheck`, `SiteBuildService` | öffentlich (Ansicht; `formProblems`, `sentProblems`) |
| `Contact\ContactMessages` | `ContactModuleValidator` | öffentlich |
| `Lang\I18nResourceInterface` | `LabelCatalog` | öffentlich |
| `Lang\LanguageProjection` | `LabelCatalog` | öffentlich |
| `Module\ModuleRegistry` | `BuildPlan` | Bauwerkzeug (nur die Konstante `AUTOLOAD_FILE`, `BuildPlan.php:25`) |
| `Runtime\RuntimeAtomicWriter` | `CaptchaCommand`, `IpHashCommand`, `LocalTokenCli`, `FeatureTestCase` | öffentlich |
| `Runtime\RuntimeLockRunner` | wie `RuntimeAtomicWriter` | öffentlich |
| `SchemaValidator` | `BaseSchemaValidator`, `BuildPlan` | öffentlich |
| `Security\IpSaltService` | `IpHashCommand`, `FeatureTestCase` | Bauwerkzeug |
| `Security\SiteTokenSubjectResolver` | `LocalTokenCli` | Bauwerkzeug |
| `Security\TokenIssuanceService` | `LocalTokenCli` | Bauwerkzeug |
| `Security\TokenService` | `LocalTokenCli`, `FeatureTestCase` | öffentlich |
| `SiteDefinition` | `BuildPlan`, `SiteBuildService`, `SiteValidateService`, `LocalTokenCli` | öffentlich |
| `SiteHtmlCache` | `BaseContentRenderer`, `LocalTokenCli` | öffentlich |
| `Storage\FileStorage` | `CaptchaCommand`, `IpHashCommand`, `BaseContentRenderer`, `LocalTokenCli`, `FeatureTestCase` | öffentlich |
| `TemplateRoot` | neun Dateien (`BuildCommand`, `PublishCommand`, `SetupCommand`, `TemplateCommand`, `TokenCommand`, `SiteBuildService`, `SiteValidateService`, `TemplateCssScript`, `scripts/template-css.mjs`) | Bauwerkzeug |
| `Templating\TwigFactory` | `BaseContentRenderer` | Bauwerkzeug |
| `Url\QueryString` | `MarkdownContentRenderer` | Bauwerkzeug |
| `View\RuntimePageMarkers` | `RuntimeViewsCheck` | Bauwerkzeug (Ansicht; `*Problems`) |
| `AppBuilder` | nur `FeatureTestCase` | Bauwerkzeug |
| `ConfigCompiled` | nur `FeatureTestCase` | öffentlich |
| `Lang\ErrorTexts` | nur `FeatureTestCase` | Bauwerkzeug |
| `Security\IpHashService` | nur `FeatureTestCase` | öffentlich |

Die Tabelle ist die Grundlage für „öffentlich für Bauwerkzeuge oder ersetzen“;
die Spalte *CLI* in Abschnitt 2 nennt dieselben Verbraucher je Datei.

## 6. Bauschritte (Vorschlag für Folgevorgänge)

Reihenfolge nach Abhängigkeit; jeder Schritt ist ein eigener Vorgang (Namen
laut Bead: Namensraum, Bausteine, Fertigteile, Einstieg; Anpassung im CLI-Repo).

1. **Namensraum.** `composer.json` auf `Gaksash\Runtime\` (A1, A2), alle
   `namespace`- und `use`-Zeilen, `src/`, `tests/`, `README.md`,
   Prüfskripte. Rein mechanisch, kein Verhalten ändert sich.
2. **Fassade und Einstieg.** `Runtime` mit den Zugriffen aus Abschnitt 3 (A4),
   `Runtime::run` (A3); `AppContext` bleibt für den Übergang.
3. **Bausteine herauslösen** (nur Form): `rateLimit()`, `captchaGuard()`,
   `tokenGate()`; `ContactSubmitAction`/`ContactFormAction` benutzen sie, ihre
   Tests bleiben grün. Hier fällt die Entscheidung zu Offene Frage 1 und 2.
4. **Formular parametrisieren** (A7, *neue Funktion*), nur falls der Mensch ein
   zweites Formular will (Offene Frage 3): Namensparameter für `ContactForm::load`,
   `ContactMessages::load`, Twig-Pfade, Markenpräfix.
5. **Fertigteile.** `ContactModule`, `TokenViewMiddleware` bleiben über
   `site.yaml`; Kennzeichnung öffentlicher und interner Klassen (`@internal`).
6. **CLI-Repo.** Importe auf den neuen Namensraum (21 Klassen in
   `src/cli`, `scripts`, `bin`; `src/Testing`), `project-public/index.php`
   ohne Platzhalter (`ProjectPublicFiles.php`, `test_slot_store.py`), Vorlagen
   Karriere und Handwerk (Importe in `php/` und `tests/`).
7. **Aufräumen.** `Contact/MailService.php` (leer), `Request.php`,
   `Response.php`, `Security/IpSaltRuntime.php` (laut Code ohne Nutzer in der
   Laufzeit) entfernen, falls der Mensch zustimmt; README und
   Vorlagen-Doku nachziehen.

## 7. Offene Fragen an den Menschen

1. **Fehlender Token.** Die Token-Seite reicht eine Anfrage ohne `token` an die
   öffentliche Seite durch (`TokenViewMiddleware.php:33-35`). Soll `tokenGate()`
   für eine Route wie `/angebot` ohne Token ablehnen (Vorschlag: 403, Fragment
   `token-invalid`)? Das ist eine neue Entscheidung, kein heutiges Verhalten.
2. **Antwort der Ratenbegrenzung.** Heute kommen die 429-Texte aus
   `contact/contact.yaml` (`ContactMessages.php:141-150`). Soll `rateLimit()`
   Titel und Text als Argumente nehmen, oder gibt es gemeinsame Texte (etwa in
   `ErrorTexts`)?
3. **Ein zweites Formular (A7, neue Funktion).** `ContactForm::load` (`:37`),
   `TwigContactView` (`:31`, `:50`) und die Marken (`data-contact-*`) sind auf
   *ein* Kontaktformular festgelegt; alle Beispiele dieses Entwurfs nutzen
   deshalb ein Formularschema je Vorlage. Soll ein Namensparameter kommen (A7),
   oder bleibt es dabei?
4. **`/captcha.png` ohne Kontaktmodul.** Die Route kommt nur mit
   `ContactModule` (`:62-63`). Soll sie unabhängig davon verfügbar sein, wenn
   eine Vorlage CAPTCHA nutzt? (`SiteDefinition.php:21` hält den Pfad schon frei.)
5. **Zahl der CLI-Klassen.** Der Zählbefehl aus Abschnitt 5 ergibt 21 (ohne
   `src/Testing`) oder 25 (mit) statt 24; welche Zählung gilt, und soll
   `src/Testing` zum Bauwerkzeug zählen?
6. **Name der Fassade.** `Runtime` (Klasse neben dem Unternamensraum
   `Runtime\`) oder `App`?
7. **Reste.** `Contact/MailService.php` ist eine leere Datei,
   `Request.php` und `Response.php` haben keinen Nutzer in der Laufzeit
   (nur ein Test der alten Anwendung nennt `Response`), `IpSaltRuntime.php`
   wird nur dort getestet; entfernen oder behalten?
8. **Namensraum und Verzeichnis.** Bleibt `src/Http/` hinter
   `Gaksash\Runtime\` (A2) oder zieht der Code nach `src/`?
9. **Öffentlicher Umfang.** Gelten `ErrorHandler`, `LangMiddleware` und
   `TokenViewMiddleware` als öffentlich (Abschnitt 4 sagt: `LangMiddleware` und
   `TokenViewMiddleware` ja, `ErrorHandler` nein)? Die Einstufung als
   Bauwerkzeug (Abschnitt 4 und 5) ist ebenfalls Vorschlag.
10. **Twig-Ansicht benannter Formulare.** `TwigContactView` rendert fest
    `@generated/contact/{lang}.twig` und `contact_ok.html.twig`
    (`TwigContactView.php:31`). Ein Kontaktmodul mit `form_name` im Modus Twig
    zeigt deshalb weiter die generierte Kontaktvorlage. Wie legt der Generator
    ein benanntes Formular ab (Generatorvertrag für benannte Twig-Ansichten),
    und wie bekommt die Ansicht den Pfad?
11. **`TaskRunner` als Rückgabetyp der Fassade.** `Runtime::taskRunner()` liefert
    `TaskRunner`, die Tabelle (Abschnitt 2.2) führt die Klasse als `intern`
    (`@internal`). Eine Vorlage erreicht den Typ also über die Fassade, ohne
    dass er zugesagt ist. Wird `TaskRunner` öffentlich (README, ohne
    `@internal`), oder fällt `taskRunner()` weg beziehungsweise liefert eine
    schmalere Schnittstelle?
