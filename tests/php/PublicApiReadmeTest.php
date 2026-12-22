<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

/**
 * Die README-Liste der öffentlichen Namen stimmt genau mit den Klassen in
 * src/ überein, die im Klassen-Docblock kein @internal tragen. Der Abschnitt
 * "Bauwerkzeuge (nur CLI)" nennt genau die Klassen mit dem Vermerk
 * "@internal Nur für die CLI (Bauwerkzeug)".
 */
final class PublicApiReadmeTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const NAMESPACE_PREFIX = 'Gaksash\\Runtime\\';
    private const SECTION = '## Öffentliche Schnittstelle';
    private const TOOLS_SECTION = '## Bauwerkzeuge (nur CLI)';

    private const PUBLIC = 'öffentlich';
    private const INTERNAL = 'intern';
    private const TOOL = 'Bauwerkzeug';

    public function testReadmeListMatchesClassesWithoutInternal(): void
    {
        $readme = self::readReadme(self::ROOT . '/README.md');

        $classes = self::sourceClasses();
        self::assertNotSame([], $classes, 'Keine Klassen in src/ gefunden.');

        self::assertSame([], self::findings($readme, $classes));
    }

    public function testExactlyTenClassesCarryTheToolMarker(): void
    {
        $tools = array_keys(array_filter(
            self::sourceClasses(),
            static fn(string $kind): bool => $kind === self::TOOL,
        ));

        self::assertCount(10, $tools, implode(', ', $tools));
        self::assertContains('Gaksash\\Runtime\\AppBuilder', $tools);
        self::assertContains('Gaksash\\Runtime\\Module\\ModuleRegistry', $tools);
    }

    public function testProbeListNamesPublicClassMissingInReadme(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => self::PUBLIC,
            'Gaksash\\Runtime\\Beta' => self::PUBLIC,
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
            'Gaksash\\Runtime\\Alpha' => self::PUBLIC,
            'Gaksash\\Runtime\\Gamma' => self::INTERNAL,
        ];

        $findings = self::findings($readme, $classes);

        self::assertCount(1, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Gamma', $findings[0]);
        self::assertStringContainsString('@internal', $findings[0]);
    }

    public function testProbeListNamesUnknownClassInReadme(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha', 'Gaksash\\Runtime\\Fehlt']);
        $classes = ['Gaksash\\Runtime\\Alpha' => self::PUBLIC];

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

    public function testReadmeWithoutToolsSectionFailsWithClearMessage(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'readme-');
        file_put_contents($path, "# Titel\n\n" . self::SECTION . "\n\n## Entwicklung\n");
        try {
            self::readReadme($path);
            self::fail('Ein README ohne den Abschnitt muss den Test scheitern lassen.');
        } catch (AssertionFailedError $error) {
            self::assertStringContainsString('hat keinen Abschnitt "Bauwerkzeuge (nur CLI)"', $error->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function testProbeListNamesToolClassMissingInReadme(): void
    {
        $readme = self::readmeWith([], ['Gaksash\\Runtime\\Alpha']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => self::TOOL,
            'Gaksash\\Runtime\\Beta' => self::TOOL,
        ];

        $findings = self::findings($readme, $classes);

        self::assertCount(1, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Beta', $findings[0]);
        self::assertStringContainsString('Bauwerkzeuge (nur CLI)', $findings[0]);
    }

    public function testProbeListNamesToolEntryWithoutMarker(): void
    {
        $readme = self::readmeWith([], ['Gaksash\\Runtime\\Alpha', 'Gaksash\\Runtime\\Gamma', 'Gaksash\\Runtime\\Delta']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => self::TOOL,
            'Gaksash\\Runtime\\Gamma' => self::INTERNAL,
            'Gaksash\\Runtime\\Delta' => self::PUBLIC,
        ];

        $findings = self::findings($readme, $classes);

        self::assertCount(3, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Gamma', $findings[0]);
        self::assertStringContainsString('Gaksash\\Runtime\\Delta', $findings[1]);
        self::assertStringContainsString('Gaksash\\Runtime\\Delta', $findings[2]);
    }

    public function testProbeListNamesToolClassInPublicSection(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha']);
        $classes = ['Gaksash\\Runtime\\Alpha' => self::TOOL];

        $findings = self::findings($readme, $classes);

        self::assertCount(2, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Alpha', $findings[0]);
        self::assertStringContainsString('Gaksash\\Runtime\\Alpha', $findings[1]);
    }

    public function testProbeListNamesUnknownClassInToolsSection(): void
    {
        $readme = self::readmeWith([], ['Gaksash\\Runtime\\Fehlt']);

        $findings = self::findings($readme, []);

        self::assertCount(1, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Fehlt', $findings[0]);
    }

    public function testProbeListNamesDuplicateEntries(): void
    {
        $readme = self::readmeWith(
            ['Gaksash\\Runtime\\Alpha', 'Gaksash\\Runtime\\Alpha'],
            ['Gaksash\\Runtime\\Beta', 'Gaksash\\Runtime\\Beta', 'Gaksash\\Runtime\\Beta'],
        );
        $classes = [
            'Gaksash\\Runtime\\Alpha' => self::PUBLIC,
            'Gaksash\\Runtime\\Beta' => self::TOOL,
        ];

        $findings = self::findings($readme, $classes);

        self::assertCount(2, $findings);
        self::assertStringContainsString('Gaksash\\Runtime\\Alpha steht 2-mal', $findings[0]);
        self::assertStringContainsString('Öffentliche Schnittstelle', $findings[0]);
        self::assertStringContainsString('Gaksash\\Runtime\\Beta steht 3-mal', $findings[1]);
        self::assertStringContainsString('Bauwerkzeuge (nur CLI)', $findings[1]);
    }

    public function testProbeListAcceptsMatchingLists(): void
    {
        $readme = self::readmeWith(['Gaksash\\Runtime\\Alpha']);
        $classes = [
            'Gaksash\\Runtime\\Alpha' => self::PUBLIC,
            'Gaksash\\Runtime\\Beta' => self::INTERNAL,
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
            'Gaksash\\Runtime\\Alpha' => self::PUBLIC,
            'Gaksash\\Runtime\\Beta' => self::INTERNAL,
            'Gaksash\\Runtime\\Gamma' => self::INTERNAL,
        ];

        self::assertSame([], self::findings($readme, $classes));
    }

    #[DataProvider('docblocks')]
    public function testMarkerIsReadFromTheClassDocblock(string $source, string $expected): void
    {
        $name = 'ProbeInternal' . bin2hex(random_bytes(4));
        eval(str_replace('Probe', $name, $source));

        self::assertSame($expected, self::kindOf(new ReflectionClass($name)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function docblocks(): iterable
    {
        yield 'Klassen-Docblock' => ["/**\n * Text.\n *\n * @internal\n */\nfinal class Probe {}", self::INTERNAL];
        yield 'Vermerk Bauwerkzeug' => [
            "/**\n * Text.\n *\n * @internal Nur für die CLI (Bauwerkzeug), keine Zusage für Vorlagen.\n */\nfinal class Probe {}",
            self::TOOL,
        ];
        yield 'internal mit anderem Zusatz' => [
            "/**\n * @internal Nur für den Test.\n */\nfinal class Probe {}",
            self::INTERNAL,
        ];
        yield 'Vermerk nur im Text' => [
            "/**\n * Nur für die CLI (Bauwerkzeug).\n */\nfinal class Probe {}",
            self::PUBLIC,
        ];
        yield 'nur am Konstruktor' => [
            "final class Probe {\n    /** @internal */\n    public function __construct() {}\n}",
            self::PUBLIC,
        ];
        yield 'ohne Docblock' => ['final class Probe {}', self::PUBLIC];
    }

    /**
     * @param array<string, string> $classes Klassenname => Art (öffentlich, intern, Bauwerkzeug)
     * @return list<string>
     */
    private static function findings(string $readme, array $classes): array
    {
        $public = self::listedNames($readme, self::SECTION);
        $tools = self::listedNames($readme, self::TOOLS_SECTION);
        $publicTitle = substr(self::SECTION, 3);
        $toolsTitle = substr(self::TOOLS_SECTION, 3);
        $findings = [];

        foreach ($classes as $name => $kind) {
            $isPublic = in_array($name, $public, true);
            $isTool = in_array($name, $tools, true);
            if ($kind === self::PUBLIC && !$isPublic) {
                $findings[] = "$name trägt kein @internal, steht aber nicht im README unter \"$publicTitle\".";
            }
            if ($kind !== self::PUBLIC && $isPublic) {
                $findings[] = "$name steht im README unter \"$publicTitle\", trägt aber @internal.";
            }
            if ($kind === self::TOOL && !$isTool) {
                $findings[] = "$name trägt den Vermerk Bauwerkzeug, steht aber nicht im README unter \"$toolsTitle\".";
            }
            if ($kind !== self::TOOL && $isTool) {
                $findings[] = "$name steht im README unter \"$toolsTitle\", trägt aber den Vermerk Bauwerkzeug nicht.";
            }
        }
        foreach ([$publicTitle => $public, $toolsTitle => $tools] as $title => $listed) {
            foreach (array_count_values($listed) as $name => $count) {
                if ($count > 1) {
                    $findings[] = "$name steht $count-mal im README unter \"$title\".";
                }
            }
        }
        foreach (array_unique(array_merge($public, $tools)) as $name) {
            if (!array_key_exists($name, $classes)) {
                $findings[] = "$name steht im README, aber die Klasse gibt es in src/ nicht.";
            }
        }

        return $findings;
    }

    /**
     * Klassennamen eines Abschnitts: je Eintrag der erste Name in Backticks;
     * Namen außerhalb des Namensraums (run_bootstrap) fehlen.
     *
     * @return list<string>
     */
    private static function listedNames(string $readme, string $section): array
    {
        $names = [];
        $inside = false;
        foreach (explode("\n", $readme) as $line) {
            if (str_starts_with($line, '## ')) {
                $inside = rtrim($line) === $section;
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
     * @param list<string> $names Einträge unter der öffentlichen Schnittstelle
     * @param list<string> $tools Einträge unter den Bauwerkzeugen
     */
    private static function readmeWith(array $names, array $tools = []): string
    {
        $item = static fn(string $name): string => "- `$name`: Probe";

        return "# Titel\n\n" . self::SECTION . "\n\nText.\n\n" . implode("\n", array_map($item, $names))
            . "\n\n" . self::TOOLS_SECTION . "\n\nText.\n\n" . implode("\n", array_map($item, $tools))
            . "\n\n## Entwicklung\n";
    }

    private static function readReadme(string $path): string
    {
        if (!is_file($path)) {
            self::fail(basename($path) . ' fehlt; die Liste der öffentlichen Namen steht dort.');
        }
        $readme = file_get_contents($path);
        foreach ([self::SECTION, self::TOOLS_SECTION] as $section) {
            if (!preg_match('/^' . preg_quote($section, '/') . '\s*$/m', $readme)) {
                self::fail(basename($path) . ' hat keinen Abschnitt "' . substr($section, 3) . '".');
            }
        }

        return $readme;
    }

    /**
     * Alle Klassen, Schnittstellen, Traits und Enums unter src/,
     * Klassenname => Art laut Klassen-Docblock.
     *
     * @return array<string, string>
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
            $classes[$name] = self::kindOf(new ReflectionClass($name));
        }
        ksort($classes);

        return $classes;
    }

    /** Art der Klasse: kein @internal, @internal, oder @internal mit dem Vermerk Bauwerkzeug. */
    private static function kindOf(ReflectionClass $class): string
    {
        $doc = $class->getDocComment();
        if ($doc === false || preg_match('/(?:^\s*\*|\/\*\*)\s*@internal\b/m', $doc) !== 1) {
            return self::PUBLIC;
        }

        return preg_match('/(?:^\s*\*|\/\*\*)\s*@internal Nur für die CLI \(Bauwerkzeug\)/m', $doc) === 1
            ? self::TOOL
            : self::INTERNAL;
    }
}
