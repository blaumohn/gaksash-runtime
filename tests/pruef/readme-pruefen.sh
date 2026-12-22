#!/bin/sh
# Prüft die im README unter "## Öffentliche Schnittstelle" gelisteten Namen:
# Jede erwartete Klasse ist genannt, keine weitere, ihre Datei liegt unter
# src/Http, und run_bootstrap ist genannt und definiert. Die Liste muss den
# Klassen ohne @internal entsprechen (Gegenprobe: tests/php/PublicApiReadmeTest.php).
# Exit 1 mit Liste der Abweichungen.
set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
readme="$root/README.md"

expected='Gaksash\Runtime\Module\SiteModule
Gaksash\Runtime\Task\TaskHandler
Gaksash\Runtime\Task\TaskResult
Gaksash\Runtime\Task\QueuedTask
Gaksash\Runtime\Security\TokenSubjectResolver
Gaksash\Runtime\Runtime
Gaksash\Runtime\Captcha\CaptchaService
Gaksash\Runtime\ConfigCompiled
Gaksash\Runtime\Contact\ContactForm
Gaksash\Runtime\Contact\ContactMessages
Gaksash\Runtime\Contact\ContactView
Gaksash\Runtime\Contact\ContactHtmlMarkers
Gaksash\Runtime\Contact\HtmlContactView
Gaksash\Runtime\Contact\TwigContactView
Gaksash\Runtime\IpResolver
Gaksash\Runtime\Lang\I18nResourceInterface
Gaksash\Runtime\Lang\LangResolver
Gaksash\Runtime\Lang\LanguageProjection
Gaksash\Runtime\Lang\RequestLangResolver
Gaksash\Runtime\Mail\MailMessage
Gaksash\Runtime\Mail\MailService
Gaksash\Runtime\Middleware\LangMiddleware
Gaksash\Runtime\Middleware\TokenViewMiddleware
Gaksash\Runtime\ResponseHelper
Gaksash\Runtime\Runtime\RuntimeAtomicWriter
Gaksash\Runtime\Runtime\RuntimeLockRunner
Gaksash\Runtime\SchemaValidator
Gaksash\Runtime\Security\IpHashService
Gaksash\Runtime\Security\RateLimiter
Gaksash\Runtime\Security\TokenService
Gaksash\Runtime\SiteDefinition
Gaksash\Runtime\SiteHtmlCache
Gaksash\Runtime\Storage\FileStorage
Gaksash\Runtime\Storage\StorageException
Gaksash\Runtime\View\HtmlRuntimePageView
Gaksash\Runtime\View\PageViewBuilder
Gaksash\Runtime\View\RuntimePageView
Gaksash\Runtime\View\TwigRuntimePageView
run_bootstrap'

if [ ! -f "$readme" ]; then
    echo "README.md fehlt" >&2
    exit 1
fi

# Je Listeneintrag des Abschnitts der erste Name in Backticks.
listed=$(awk '
    /^## / { inside = ($0 == "## Öffentliche Schnittstelle"); next }
    inside && /^- `[^`]+`/ { split($0, part, "`"); print part[2] }
' "$readme")

findings=0
report() {
    echo "$1" >&2
    findings=1
}

for name in $expected; do
    printf '%s\n' "$listed" | grep -qxF -- "$name" ||
        report "README: $name fehlt unter \"Öffentliche Schnittstelle\""
done

set -f
for name in $listed; do
    printf '%s\n' "$expected" | grep -qxF -- "$name" ||
        report "README: $name gehört nicht zur öffentlichen Schnittstelle"
    case $name in
        'Gaksash\Runtime\'*)
            file="src/Http/$(printf '%s' "${name#'Gaksash\Runtime\'}" | tr '\\' '/').php"
            [ -f "$root/$file" ] || report "$name: Datei $file fehlt"
            ;;
    esac
done

grep -q '^function run_bootstrap(' "$root/src/Http/bootstrap.php" ||
    report "src/Http/bootstrap.php: run_bootstrap ist nicht definiert"

[ "$findings" -eq 0 ] || exit 1
echo "Öffentliche Schnittstelle im README stimmt mit src/Http überein."
