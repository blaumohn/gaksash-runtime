<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

/**
 * Die README-Liste der öffentlichen Namen stimmt genau mit den Klassen in
 * src/ überein, die im Klassen-Docblock kein @internal tragen.
 */
final class PublicApiReadmeTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const NAMESPACE_PREFIX = 'Gaksash\\Runtime\\';
    private const SECTION = '## Öffentliche Schnittstelle';

    public function testReadmeListMatchesClassesWithoutInternal(): void
    {
        $readme = self::readReadme(self::ROOT . '/README.md');

        $classes = self::sourceClasses();
        self::assertNotSame([], $classes, 'Keine Klassen in src/ gefunden.');

        self::assertSame([], self::findings($readme, $classes));
    }

    public function testEveryClassIsEitherListedOrInternal(): void
    {
        $readme = self::readReadme(self::ROOT . '/README.md');
        $listed = self::listedNames($readme);

        foreach (self::sourceClasses() as $name => $internal) {
            self::assertSame(
                !$internal,
                in_array($name, $listed, true),
                $internal
                    ? "$name trägt @internal und darf nicht im README stehen."
                    : "$name trägt kein @internal und gehört ins README.",
            );
        }
    }

    public function testProbeListNamesPublicClassMissingInReadme(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => false,
            'Gaksash\\Runtime\\Beta' => false,
        ];

        $findings = self::findings($readme, $classes);

        self::assertCount(1, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Beta', $findings[0]);
        self::assertStringContainsString('README', $findings[0]);
    }

    public function testProbeListNamesInternalClassListedInReadme(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha', 'Gaksash\\Runtime\\Gamma']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => false,
            'Gaksash\\Runtime\\Gamma' => true,
        ];

        $findings = self::findings($readme, $classes);

        self::assertCount(1, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Gamma', $findings[0]);
        self::assertStringContainsString('@internal', $findings[0]);
    }

    public function testProbeListNamesUnknownClassInReadme(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha', 'Gaksash\\Runtime\\Fehlt']);
        $classes = ['Gaksash\\Runtime\\Alpha' => false];

        $findings = self::findings($readme, $classes);

        self::assertCount(1, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Fehlt', $findings[0]);
    }

    public function testMissingReadmeFailsWithClearMessage(): void
    {
        try {
            self::readReadme(self::ROOT . '/README-gibt-es-nicht.md');
            self::fail('Ein fehlendes README muss den Test scheitern lassen.');
        } catch (AssertionFailedError $error) {
            self::assertStringContainsString('README-gibt-es-nicht.md fehlt', $error->getMessage());
        }
    }

    public function testReadmeWithoutSectionFailsWithClearMessage(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'readme-');
        file_put_contents($path, "# Titel\n\n## Entwicklung\n");
        try {
            self::readReadme($path);
            self::fail('Ein README ohne den Abschnitt muss den Test scheitern lassen.');
        } catch (AssertionFailedError $error) {
            self::assertStringContainsString('hat keinen Abschnitt "Öffentliche Schnittstelle"', $error->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function testProbeListAcceptsMatchingLists(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => false,
            'Gaksash\\Runtime\\Beta' => true,
        ];

        self::assertSame([], self::findings($readme, $classes));
    }

    /**
     * Eintrag außerhalb des Abschnitts zählt nicht; Namen ohne den Präfix
     * (etwa die Funktion run_bootstrap) gehören nicht zum Klassenvergleich.
     */
    public function testProbeListReadsOnlyTheSectionAndOnlyClassNames(): void
    {
        $readme = "# Titel\n\n- `Gaksash\\Runtime\\Beta`: außerhalb\n\n"
            . self::SECTION . "\n\n- `Gaksash\\Runtime\\Alpha`: ja\n- `run_bootstrap`: Funktion\n\n"
            . "## Entwicklung\n\n- `Gaksash\\Runtime\\Gamma`: außerhalb\n";
        $classes = [
            'Gaksash\\Runtime\\Alpha' => false,
            'Gaksash\\Runtime\\Beta' => true,
            'Gaksash\\Runtime\\Gamma' => true,
        ];

        self::assertSame([], self::findings($readme, $classes));
    }

    #[DataProvider('docblocks')]
    public function testInternalMarkerIsReadFromTheClassDocblock(string $source, bool $expected): void
    {
        $name = 'ProbeInternal' . bin2hex(random_bytes(4));
        eval(str_replace('Probe', $name, $source));

        self::assertSame($expected, self::isInternal(new ReflectionClass($name)));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function docblocks(): iterable
    {
        yield 'Klassen-Docblock' => ["/**\n * Text.\n *\n * @internal\n */\nfinal class Probe {}", true];
        yield 'nur am Konstruktor' => [
            "final class Probe {\n    /** @internal */\n    public function __construct() {}\n}",
            false,
        ];
        yield 'ohne Docblock' => ['final class Probe {}', false];
    }

    /**
     * @param array<string, bool> $classes Klassenname => trägt @internal
     * @return list<string>
     */
    private static function findings(string $readme, array $classes): array
    {
        $listed = self::listedNames($readme);
        $findings = [];

        foreach ($classes as $name => $internal) {
            $isListed = in_array($name, $listed, true);
            if (!$internal && !$isListed) {
                $findings[] = "$name trägt kein @internal, steht aber nicht im README unter \""
                    . substr(self::SECTION, 3) . '".';
            }
            if ($internal && $isListed) {
                $findings[] = "$name steht im README, trägt aber @internal.";
            }
        }
        foreach ($listed as $name) {
            if (!array_key_exists($name, $classes)) {
                $findings[] = "$name steht im README, aber die Klasse gibt es in src/ nicht.";
            }
        }

        return $findings;
    }

    /**
     * Klassennamen der Liste: je Eintrag der erste Name in Backticks im
     * Abschnitt; Namen außerhalb des Namensraums (run_bootstrap) fehlen.
     *
     * @return list<string>
     */
    private static function listedNames(string $readme): array
    {
        $names = [];
        $inside = false;
        foreach (explode("\n", $readme) as $line) {
            if (str_starts_with($line, '## ')) {
                $inside = rtrim($line) === self::SECTION;
                continue;
            }
            if ($inside && preg_match('/^- `([^`]+)`/', $line, $match)
                && str_starts_with($match[1], self::NAMESPACE_PREFIX)) {
                $names[] = $match[1];
            }
        }

        return $names;
    }

    /**
     * @param list<string> $names
     */
    private static function readmeWith(array $names): string
    {
        $items = array_map(static fn(string $name): string => "- `$name`: Probe", $names);

        return "# Titel\n\n" . self::SECTION . "\n\nText.\n\n" . implode("\n", $items) . "\n\n## Entwicklung\n";
    }

    private static function readReadme(string $path): string
    {
        if (!is_file($path)) {
            self::fail(basename($path) . ' fehlt; die Liste der öffentlichen Namen steht dort.');
        }
        $readme = file_get_contents($path);
        if (!preg_match('/^' . preg_quote(self::SECTION, '/') . '\s*$/m', $readme)) {
            self::fail(basename($path) . ' hat keinen Abschnitt "' . substr(self::SECTION, 3) . '".');
        }

        return $readme;
    }

    /**
     * Alle Klassen, Schnittstellen, Traits und Enums unter src/,
     * Klassenname => trägt @internal im Klassen-Docblock.
     *
     * @return array<string, bool>
     */
    private static function sourceClasses(): array
    {
        $base = realpath(self::ROOT . '/src');
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
        );
        $classes = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($base) + 1);
            $source = file_get_contents($file->getPathname());
            if (!preg_match('/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)/m', $source, $type)) {
                continue; // Datei ohne Typdeklaration (leerer Rest, Funktionsdatei)
            }
            if (!preg_match('/^namespace\s+([^;\s]+);/m', $source, $space)) {
                self::fail("src/$relative deklariert $type[1] ohne Namensraum.");
            }
            $name = $space[1] . '\\' . $type[1];
            if (!str_starts_with($name, self::NAMESPACE_PREFIX)) {
                self::fail("src/$relative: $name liegt nicht unter " . self::NAMESPACE_PREFIX . '.');
            }
            if (!class_exists($name) && !interface_exists($name) && !trait_exists($name) && !enum_exists($name)) {
                self::fail("src/$relative deklariert $name, der Autoload findet den Typ nicht.");
            }
            $classes[$name] = self::isInternal(new ReflectionClass($name));
        }
        ksort($classes);

        return $classes;
    }

    private static function isInternal(ReflectionClass $class): bool
    {
        $doc = $class->getDocComment();

        return $doc !== false && preg_match('/(?:^\s*\*|\/\*\*)\s*@internal\b/m', $doc) === 1;
    }
}
