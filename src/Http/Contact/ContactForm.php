<?php

namespace Gaksash\Runtime\Contact;

use Gaksash\Runtime\SchemaValidator;
use RuntimeException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Formularschema der Vorlage: Felder des Kontaktformulars mit Art und
 * Pflicht. Die CAPTCHA-Felder gehören dem Gerüst.
 */
final class ContactForm
{
    /** Felder des Gerüsts; kein Schemafeld trägt ihren Namen. */
    public const CAPTCHA_FIELDS = ['captcha_id', 'captcha_answer'];

    /**
     * @param list<array{
     *     name: string, type: string, required: bool
     * }> $fields
     */
    private function __construct(private readonly array $fields)
    {
    }

    /** Muster gültiger Formularnamen; dasselbe gilt in site.schema.json. */
    public const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

    /** Name des Formulars, wenn die Vorlage keinen nennt. */
    public const DEFAULT_NAME = 'contact';

    /**
     * @param string $templateRoot aufgelöste Vorlagenwurzel
     * @param string $packageRoot Paketwurzel (Schema des Gerüsts)
     * @param string $name Formularname; das Schema liegt unter
     *     build/<name>-form.yaml
     */
    public static function load(
        string $templateRoot,
        string $packageRoot,
        string $name = self::DEFAULT_NAME
    ): self {
        self::assertName($name, "build/{$name}-form.yaml");
        $path = Path::join($templateRoot, 'build', "{$name}-form.yaml");
        $schemaPath = Path::join(
            $packageRoot,
            'src/resources/schemas/contact-form.schema.json'
        );
        if (!is_file($path)) {
            throw new RuntimeException(
                "Formularschema fehlt: {$path} (Formular {$name})"
            );
        }

        try {
            $data = Yaml::parseFile($path, Yaml::PARSE_OBJECT_FOR_MAP);
        } catch (ParseException $e) {
            throw new RuntimeException(
                "Formularschema: YAML-Fehler ({$path}): "
                    . $e->getMessage(),
                0,
                $e
            );
        }

        $errors = (new SchemaValidator($schemaPath))->validate($data);
        if ($errors !== []) {
            throw new RuntimeException(
                "Formularschema ungültig ({$path}): "
                    . implode('; ', $errors)
            );
        }

        return new self(self::readFields($data->fields, $path));
    }

    /**
     * Ein Formularname ist ein Dateiname ohne Pfadzeichen (Muster
     * {@see self::NAME_PATTERN}); sonst brächte
     * er den erwarteten Pfad aus der Vorlage heraus.
     *
     * @param string $expected erwarteter Pfad unter der Vorlagenwurzel
     */
    public static function assertName(string $name, string $expected): void
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new RuntimeException(
                "Formularname ungültig: {$name} "
                    . "(erwartet {$expected}; erlaubt sind Buchstaben, "
                    . 'Ziffern, - und _, ohne Pfadzeichen)'
            );
        }
    }

    /**
     * @param list<object{
     *     name: string, type: string, required?: bool
     * }> $entries geprüfte Feldeinträge
     * @return list<array{name: string, type: string, required: bool}>
     */
    private static function readFields(
        array $entries,
        string $path
    ): array {
        $fields = [];
        foreach ($entries as $index => $entry) {
            $name = $entry->name;
            $reason = null;
            if (in_array($name, self::CAPTCHA_FIELDS, true)) {
                $reason = 'CAPTCHA-Feld des Gerüsts';
            } elseif (isset($fields[$name])) {
                $reason = 'doppeltes Feld';
            }
            if ($reason !== null) {
                throw new RuntimeException(
                    "Formularschema: Feld {$name} in fields[{$index}]: "
                        . "{$reason} ({$path})"
                );
            }
            $fields[$name] = [
                'name' => $name,
                'type' => $entry->type,
                'required' => $entry->required ?? false,
            ];
        }
        return array_values($fields);
    }

    /**
     * @return list<array{name: string, type: string, required: bool}>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * Werte der Schemafelder aus dem POST, getrimmt; andere Schlüssel
     * fallen weg.
     *
     * @param array<mixed> $post
     * @return array<string, string>
     */
    public function extract(array $post): array
    {
        $values = [];
        foreach ($this->fields as $field) {
            $raw = $post[$field['name']] ?? '';
            $values[$field['name']] = is_scalar($raw)
                ? trim((string) $raw)
                : '';
        }
        return $values;
    }

    /** @param array<string, string> $values */
    public function isValid(array $values): bool
    {
        foreach ($this->fields as $field) {
            $value = $values[$field['name']] ?? '';
            if (!self::isFieldValid($field, $value)) {
                return false;
            }
        }
        return true;
    }

    /** @param array{name: string, type: string, required: bool} $field */
    private static function isFieldValid(
        array $field,
        string $value
    ): bool {
        if ($value === '') {
            return !$field['required'];
        }
        return $field['type'] !== 'email'
            || filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @return array<string, string> */
    public function emptyValues(): array
    {
        return array_fill_keys(array_column($this->fields, 'name'), '');
    }
}
