<?php

declare(strict_types=1);

namespace Parisek\DefinitionKit\Drupal;

use Parisek\DefinitionKit\Support\KeyStyle;
use Symfony\Component\Yaml\Yaml;

/**
 * The `drupal:` section of a project's `definition-kit.yaml`. Every key is
 * optional:
 *
 * ```yaml
 * drupal:
 *   field_naming: generic          # generic (default) | prefixed
 *   bundle_aliases:                # paragraph bundle => component directory
 *     html: content
 *   bundles_without_component:     # bundles that render no component on purpose
 *     - from_library
 *   ignore_fields:                 # framework fields present on many bundles
 *     - field_wrapper_id
 *   # Generator only (fields-generate --target=drupal, ADR 0002):
 *   langcode: cs                   # langcode of new config entities (default en)
 *   text_format: basic             # allowed format of a new richtext instance
 *   media_bundles:                 # media kind => media types of a new media field
 *     image: [image]
 *   host_fields:                   # fields that get each new top-level paragraph type as a target
 *     - field.field.node.page.field_paragraphs
 *   translation: true              # new bundles get language.content_settings (content_translation)
 *   view_display: hidden           # where a new field goes on the view display: content (default) | hidden
 *   field_config_cardinality: true # an instance may narrow its storage's cardinality (contrib module)
 *   baseline: drupal-baseline.yaml # merged over schemas/drupal-defaults-baseline.yaml, relative to this file
 *   type_map: drupal-types.yaml    # merged over schemas/drupal-type-map.yaml, relative to this file
 *   top_level_fields:              # fields every NEW top-level paragraph type gets (storage must exist)
 *     field_wrapper_id: {label: ID, description: 'Creates an HTML anchor'}
 *   top_level_form_group:          # optional field_group for them on the new form display
 *     name: group_advanced
 *     label: Advanced
 *     open: false
 * ```
 *
 * `top_level_fields` also counts as `ignore_fields` for the definition
 * comparison, so a definition never declares them. `fields-lint-drupal`
 * reports a top-level paragraph type that lacks one. Top-level means what
 * the generator and the lint already use: a bundle the component itself
 * resolves to ({@see BundleResolver}), never a nested `list`, `object` or
 * layout target.
 *
 * `type_map` serves the migration, the lint and the generator alike: a
 * project maps a contrib field type the kit does not know without a kit
 * release.
 *
 * Discovery matches {@see KeyStyle::discoverFor()}: next to the components
 * root, then one directory up. A file without a `drupal:` key is skipped, so a
 * nearer file that only sets `key_style` does not mask a `drupal:` section one
 * level up. An unknown key or a wrong value type throws and names the file:
 * a silent fallback would change what the lint reports without any sign why.
 */
final class DrupalSettings
{
    public const NAMING_GENERIC = 'generic';
    public const NAMING_PREFIXED = 'prefixed';

    public const VIEW_CONTENT = 'content';
    public const VIEW_HIDDEN = 'hidden';

    private const KEYS = [
        'field_naming',
        'bundle_aliases',
        'bundles_without_component',
        'ignore_fields',
        'langcode',
        'text_format',
        'media_bundles',
        'host_fields',
        'translation',
        'view_display',
        'field_config_cardinality',
        'baseline',
        'type_map',
        'top_level_fields',
        'top_level_form_group',
    ];

    private const MACHINE_NAME = '/^[a-z][a-z0-9_]*$/';

    /**
     * @param array<string,string> $bundleAliases bundle => component
     * @param list<string> $bundlesWithoutComponent
     * @param list<string> $ignoreFields
     * @param array<string,list<string>> $mediaBundles media kind => media types
     * @param list<string> $hostFields config names of fields that host top-level paragraph types
     * @param string|null $baseline absolute path of the project baseline file
     * @param string|null $typeMap absolute path of the project type map overlay
     * @param array<string,array{label: string, description: string}> $topLevelFields field machine name => instance text
     * @param array{name: string, label: string, open: bool}|null $topLevelFormGroup
     */
    public function __construct(
        public readonly string $fieldNaming = self::NAMING_GENERIC,
        public readonly array $bundleAliases = [],
        public readonly array $bundlesWithoutComponent = [],
        public readonly array $ignoreFields = [],
        public readonly ?string $path = null,
        public readonly string $langcode = 'en',
        public readonly ?string $textFormat = null,
        public readonly array $mediaBundles = [],
        public readonly array $hostFields = [],
        public readonly bool $translation = false,
        public readonly string $viewDisplay = self::VIEW_CONTENT,
        public readonly bool $fieldConfigCardinality = false,
        public readonly ?string $baseline = null,
        public readonly ?string $typeMap = null,
        public readonly array $topLevelFields = [],
        public readonly ?array $topLevelFormGroup = null,
    ) {
        $where = null !== $path ? " in {$path}" : '';
        if (!in_array($fieldNaming, [self::NAMING_GENERIC, self::NAMING_PREFIXED], true)) {
            throw new \RuntimeException(sprintf(
                "Invalid drupal.field_naming '%s'%s — expected generic|prefixed.",
                $fieldNaming,
                $where,
            ));
        }
        if (!in_array($viewDisplay, [self::VIEW_CONTENT, self::VIEW_HIDDEN], true)) {
            throw new \RuntimeException("Invalid drupal.view_display '{$viewDisplay}'{$where} — expected content|hidden.");
        }
        foreach ($hostFields as $hostField) {
            if (1 !== preg_match('/^field\.field\.[a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+$/', $hostField)) {
                throw new \RuntimeException("drupal.host_fields{$where}: '{$hostField}' is not a field.field.<entity>.<bundle>.<field> config name.");
            }
        }
    }

    public static function discoverFor(string $componentsRoot): self
    {
        $componentsRoot = rtrim($componentsRoot, '/');
        foreach ([$componentsRoot, \dirname($componentsRoot)] as $directory) {
            $candidate = $directory . '/' . KeyStyle::CONFIG_FILENAME;
            if (!is_file($candidate)) {
                continue;
            }
            $parsed = Yaml::parseFile($candidate);
            if (!is_array($parsed) || !array_key_exists('drupal', $parsed)) {
                continue;
            }

            return self::fromArray($parsed['drupal'], $candidate);
        }

        return new self();
    }

    public static function fromArray(mixed $section, ?string $path = null): self
    {
        $where = null !== $path ? " in {$path}" : '';
        if (null === $section) {
            return new self(path: $path);
        }
        if (!is_array($section) || array_is_list($section) && [] !== $section) {
            throw new \RuntimeException("drupal:{$where} must be a map.");
        }
        $unknown = array_diff(array_map('strval', array_keys($section)), self::KEYS);
        if ([] !== $unknown) {
            throw new \RuntimeException(sprintf(
                'Unknown drupal: key(s)%s: %s — expected: %s.',
                $where,
                implode(', ', $unknown),
                implode(', ', self::KEYS),
            ));
        }

        $naming = $section['field_naming'] ?? self::NAMING_GENERIC;
        if (!is_string($naming)) {
            throw new \RuntimeException("drupal.field_naming{$where} must be a string.");
        }

        $aliases = $section['bundle_aliases'] ?? [];
        if (!is_array($aliases) || (array_is_list($aliases) && [] !== $aliases)) {
            throw new \RuntimeException("drupal.bundle_aliases{$where} must be a map of bundle => component.");
        }
        $bundleAliases = [];
        foreach ($aliases as $bundle => $component) {
            if (!is_string($component) || '' === $component) {
                throw new \RuntimeException("drupal.bundle_aliases.{$bundle}{$where} must name a component directory.");
            }
            $bundleAliases[(string) $bundle] = $component;
        }

        $mediaBundles = [];
        $media = $section['media_bundles'] ?? [];
        if (!is_array($media) || (array_is_list($media) && [] !== $media)) {
            throw new \RuntimeException("drupal.media_bundles{$where} must be a map of media kind => media types.");
        }
        foreach ($media as $kind => $types) {
            $mediaBundles[(string) $kind] = self::stringList($media, (string) $kind, $where, 'media_bundles.');
        }

        $baseline = self::relativeToFile(self::optionalString($section, 'baseline', $where), $path);
        $typeMap = self::relativeToFile(self::optionalString($section, 'type_map', $where), $path);

        return new self(
            fieldNaming: $naming,
            bundleAliases: $bundleAliases,
            bundlesWithoutComponent: self::stringList($section, 'bundles_without_component', $where),
            ignoreFields: self::stringList($section, 'ignore_fields', $where),
            path: $path,
            langcode: self::optionalString($section, 'langcode', $where) ?? 'en',
            textFormat: self::optionalString($section, 'text_format', $where),
            mediaBundles: $mediaBundles,
            hostFields: self::stringList($section, 'host_fields', $where),
            translation: self::optionalBool($section, 'translation', $where) ?? false,
            viewDisplay: self::optionalString($section, 'view_display', $where) ?? self::VIEW_CONTENT,
            fieldConfigCardinality: self::optionalBool($section, 'field_config_cardinality', $where) ?? false,
            baseline: $baseline,
            typeMap: $typeMap,
            topLevelFields: self::topLevelFields($section['top_level_fields'] ?? null, $where),
            topLevelFormGroup: self::topLevelFormGroup($section, $where),
        );
    }

    /** @return array<string,array{label: string, description: string}> */
    private static function topLevelFields(mixed $value, string $where): array
    {
        if (null === $value) {
            return [];
        }
        if (!is_array($value) || (array_is_list($value) && [] !== $value)) {
            throw new \RuntimeException("drupal.top_level_fields{$where} must be a map of field name => {label, description}.");
        }
        $fields = [];
        foreach ($value as $name => $entry) {
            $name = (string) $name;
            $at = "drupal.top_level_fields.{$name}{$where}";
            if (1 !== preg_match(self::MACHINE_NAME, $name)) {
                throw new \RuntimeException("drupal.top_level_fields{$where}: '{$name}' is not a field machine name.");
            }
            if (!is_array($entry) || array_is_list($entry)) {
                throw new \RuntimeException("{$at} must be a map with label and description.");
            }
            $unknown = array_diff(array_map('strval', array_keys($entry)), ['label', 'description']);
            if ([] !== $unknown) {
                throw new \RuntimeException("Unknown key(s) in {$at}: " . implode(', ', $unknown) . ' — expected: label, description.');
            }
            $label = $entry['label'] ?? null;
            if (!is_string($label) || '' === trim($label)) {
                throw new \RuntimeException("{$at}: label must be a non-empty string.");
            }
            $description = $entry['description'] ?? '';
            if (!is_string($description)) {
                throw new \RuntimeException("{$at}: description must be a string.");
            }
            $fields[$name] = ['label' => $label, 'description' => $description];
        }

        return $fields;
    }

    /**
     * @param array<mixed> $section
     * @return array{name: string, label: string, open: bool}|null
     */
    private static function topLevelFormGroup(array $section, string $where): ?array
    {
        $value = $section['top_level_form_group'] ?? null;
        if (null === $value) {
            return null;
        }
        $at = "drupal.top_level_form_group{$where}";
        if (!is_array($value) || array_is_list($value)) {
            throw new \RuntimeException("{$at} must be a map with name, label and open.");
        }
        $unknown = array_diff(array_map('strval', array_keys($value)), ['name', 'label', 'open']);
        if ([] !== $unknown) {
            throw new \RuntimeException("Unknown key(s) in {$at}: " . implode(', ', $unknown) . ' — expected: name, label, open.');
        }
        if ([] === ($section['top_level_fields'] ?? [])) {
            throw new \RuntimeException("{$at} needs drupal.top_level_fields: the group holds those fields.");
        }
        $name = $value['name'] ?? null;
        if (!is_string($name) || 1 !== preg_match(self::MACHINE_NAME, $name)) {
            throw new \RuntimeException("{$at}: name must be a field_group machine name.");
        }
        $label = $value['label'] ?? null;
        if (!is_string($label) || '' === trim($label)) {
            throw new \RuntimeException("{$at}: label must be a non-empty string.");
        }
        $open = $value['open'] ?? false;
        if (!is_bool($open)) {
            throw new \RuntimeException("{$at}: open must be true or false.");
        }

        return ['name' => $name, 'label' => $label, 'open' => $open];
    }

    private static function relativeToFile(?string $file, ?string $settingsPath): ?string
    {
        if (null === $file || str_starts_with($file, '/')) {
            return $file;
        }

        return (null !== $settingsPath ? \dirname($settingsPath) : (string) getcwd()) . '/' . $file;
    }

    /** @param array<mixed> $section */
    private static function optionalString(array $section, string $key, string $where): ?string
    {
        $value = $section[$key] ?? null;
        if (null === $value) {
            return null;
        }
        if (!is_string($value) || '' === $value) {
            throw new \RuntimeException("drupal.{$key}{$where} must be a non-empty string.");
        }

        return $value;
    }

    /** @param array<mixed> $section */
    private static function optionalBool(array $section, string $key, string $where): ?bool
    {
        $value = $section[$key] ?? null;
        if (null !== $value && !is_bool($value)) {
            throw new \RuntimeException("drupal.{$key}{$where} must be true or false.");
        }

        return $value;
    }

    /**
     * True for `ignore_fields` and for `top_level_fields`: the definition
     * comparison and the migration skip both.
     */
    public function ignores(string $fieldName): bool
    {
        return in_array($fieldName, $this->ignoreFields, true) || isset($this->topLevelFields[$fieldName]);
    }

    /**
     * The Drupal field machine name a definition field maps to when it
     * carries no `drupal.field` pin. `generic` shares storage across bundles
     * (`field_<leaf>`); `prefixed` is the per-bundle storage of tailwind-base
     * ADR-0005 (`field_<bundle>_<leaf>`).
     */
    public function conventionalFieldName(string $leaf, string $bundle): string
    {
        return self::NAMING_PREFIXED === $this->fieldNaming
            ? "field_{$bundle}_{$leaf}"
            : "field_{$leaf}";
    }

    /**
     * The definition field name a Drupal field gets when nothing better is
     * known — the inverse of {@see conventionalFieldName()}.
     */
    public function leafName(string $fieldName, string $bundle): string
    {
        $prefix = self::NAMING_PREFIXED === $this->fieldNaming ? "field_{$bundle}_" : 'field_';
        if (str_starts_with($fieldName, $prefix) && strlen($fieldName) > strlen($prefix)) {
            return substr($fieldName, strlen($prefix));
        }
        if (str_starts_with($fieldName, 'field_') && strlen($fieldName) > 6) {
            return substr($fieldName, 6);
        }

        return $fieldName;
    }

    /**
     * @param array<mixed> $section
     * @return list<string>
     */
    private static function stringList(array $section, string $key, string $where, string $prefix = ''): array
    {
        $value = $section[$key] ?? [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new \RuntimeException("drupal.{$prefix}{$key}{$where} must be a list.");
        }
        $list = [];
        foreach ($value as $item) {
            if (!is_string($item) || '' === $item) {
                throw new \RuntimeException("drupal.{$prefix}{$key}{$where} must list non-empty strings.");
            }
            $list[] = $item;
        }

        return $list;
    }
}
