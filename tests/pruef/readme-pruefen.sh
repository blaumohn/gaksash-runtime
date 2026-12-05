#!/bin/sh
# Prüft die im README unter "## Öffentliche Schnittstelle" gelisteten Namen:
# Jede erwartete Klasse ist genannt, keine weitere, ihre Datei liegt unter
# src/Http, und run_bootstrap ist genannt und definiert.
# Exit 1 mit Liste der Abweichungen.
set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
readme="$root/README.md"

expected='App\Http\Module\SiteModule
App\Http\Task\TaskHandler
App\Http\Task\TaskResult
App\Http\Task\QueuedTask
App\Http\Security\TokenSubjectResolver
App\Http\AppContext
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
        'App\Http\'*)
            file="src/Http/$(printf '%s' "${name#'App\Http\'}" | tr '\\' '/').php"
            [ -f "$root/$file" ] || report "$name: Datei $file fehlt"
            ;;
    esac
done

grep -q '^function run_bootstrap(' "$root/src/Http/bootstrap.php" ||
    report "src/Http/bootstrap.php: run_bootstrap ist nicht definiert"

[ "$findings" -eq 0 ] || exit 1
echo "Öffentliche Schnittstelle im README stimmt mit src/Http überein."
