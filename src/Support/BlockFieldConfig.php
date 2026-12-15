<?php

namespace BlackpigCreatif\Atelier\Support;

use BlackpigCreatif\Truchement\Filament\LocalisedSwitcher;
use Filament\Schemas\Components\Section;

class BlockFieldConfig
{
    /**
     * Methods a per-resource configureField() or configureBlock() may call on a block field.
     * Apps add to it with config('atelier.configurable_methods'). Storage and upload policy
     * methods stay refused even if added there.
     */
    public const array CONFIGURABLE_METHODS = [
        'label', 'placeholder', 'helperText', 'hint', 'default', 'required', 'visible', 'hidden', 'disabled',
        'maxLength', 'minLength', 'minValue', 'maxValue', 'step', 'rows', 'columns', 'options', 'inline',
        'maxItems', 'minItems', 'defaultItems', 'reorderable', 'collapsible', 'collapsed', 'addActionLabel',
        'maxSize', 'minSize', 'maxFiles', 'minFiles', 'imageEditor', 'attribution', 'attributionRequired',
    ];

    public const array REFUSED_METHODS = [
        'disk', 'directory', 'visibility', 'acceptedFileTypes', 'getUploadedFileNameForStorageUsing',
        'saveUploadedFileUsing', 'preserveFilenames', 'storeFileNamesIn', 'preset',
    ];

    protected static array $configurations = [];

    protected static array $temporaryConfigurations = [];

    protected static array $schemaModifiers = [];

    /**
     * Register a field configuration for a block
     */
    public static function register(string $blockClass, string $fieldName, array $config): void
    {
        $key = static::makeKey($blockClass, $fieldName);
        static::$configurations[$key] = $config;
    }

    /**
     * Get configuration for a field
     * Temporary configurations (per-resource) override global configurations
     */
    public static function get(string $blockClass, string $fieldName): array
    {
        $key = static::makeKey($blockClass, $fieldName);

        // Temporary configs have priority
        if (isset(static::$temporaryConfigurations[$key])) {
            return static::$temporaryConfigurations[$key];
        }

        return static::$configurations[$key] ?? [];
    }

    /**
     * Check if a field has configuration
     */
    public static function has(string $blockClass, string $fieldName): bool
    {
        $key = static::makeKey($blockClass, $fieldName);

        return isset(static::$configurations[$key]);
    }

    /**
     * Get all global configurations for a specific block class
     * Returns array keyed by field name
     *
     * @return array<string, array>
     */
    public static function getAllForBlock(string $blockClass): array
    {
        $blockConfigs = [];
        $prefix = $blockClass . '::';
        $prefixLength = strlen($prefix);

        foreach (static::$configurations as $key => $config) {
            if (str_starts_with($key, $prefix)) {
                $fieldName = substr($key, $prefixLength);
                $blockConfigs[$fieldName] = $config;
            }
        }

        return $blockConfigs;
    }

    /**
     * Register multiple field configurations for a block at once
     * Convenience method for batch configuration
     *
     * @param  array<string, array>  $configurations  ['fieldName' => ['config' => 'value']]
     */
    public static function configure(string $blockClass, array $configurations): void
    {
        foreach ($configurations as $fieldName => $config) {
            static::register($blockClass, $fieldName, $config);
        }
    }

    /**
     * Helper to set select/radio options for a field
     * Common use case shorthand
     */
    public static function setOptions(string $blockClass, string $fieldName, array $options): void
    {
        static::register($blockClass, $fieldName, ['options' => $options]);
    }

    /**
     * Register a global schema modifier for a block class
     * Modifier receives the schema array and must return modified schema array
     */
    public static function modifySchema(string $blockClass, \Closure $modifier): void
    {
        if (! isset(static::$schemaModifiers[$blockClass])) {
            static::$schemaModifiers[$blockClass] = [];
        }
        static::$schemaModifiers[$blockClass][] = $modifier;
    }

    /**
     * Get all schema modifiers for a block class
     *
     * @return array<\Closure>
     */
    public static function getSchemaModifiers(string $blockClass): array
    {
        return static::$schemaModifiers[$blockClass] ?? [];
    }

    /**
     * Clear all schema modifiers (useful for testing)
     */
    public static function clearSchemaModifiers(): void
    {
        static::$schemaModifiers = [];
    }

    /**
     * Register a temporary field configuration (per-resource override)
     * These take priority over global configurations and are cleared after use
     */
    public static function registerTemporary(string $blockClass, string $fieldName, array $config): void
    {
        $key = static::makeKey($blockClass, $fieldName);
        static::$temporaryConfigurations[$key] = $config;
    }

    /**
     * Clear temporary configurations
     * Called after schema is built to prevent configurations bleeding into other forms
     */
    public static function clearTemporary(): void
    {
        static::$temporaryConfigurations = [];
    }

    /**
     * Clear all configurations (global, temporary, and schema modifiers)
     */
    public static function clear(): void
    {
        static::$configurations = [];
        static::$temporaryConfigurations = [];
        static::$schemaModifiers = [];
    }

    /** @return list<string> */
    public static function configurableMethods(): array
    {
        $methods = [...self::CONFIGURABLE_METHODS, ...(array) config('atelier.configurable_methods', [])];

        return array_values(array_diff($methods, self::REFUSED_METHODS));
    }

    /**
     * Keeps only allowlisted methods whose values are scalars, null or arrays of them, so
     * per-resource configuration can neither reach storage settings nor carry a callable.
     *
     * @param  array<array-key, mixed>  $fields  field name => [method => value]
     * @return array<string, array<string, mixed>>
     */
    public static function sanitise(array $fields): array
    {
        $allowed = static::configurableMethods();
        $clean = [];

        foreach ($fields as $fieldName => $config) {
            if (! is_string($fieldName) || ! is_array($config)) {
                continue;
            }

            foreach ($config as $method => $value) {
                if (is_string($method) && in_array($method, $allowed, true) && static::isPlainValue($value)) {
                    $clean[$fieldName][$method] = $value;
                }
            }
        }

        return $clean;
    }

    // A localised field is a LocalisedSwitcher that forwards field methods to its per-locale
    // clones through __call, so method_exists() alone would skip them.
    public static function supportsMethod(object $component, string $method): bool
    {
        if (method_exists($component, $method)) {
            return true;
        }

        if (! $component instanceof LocalisedSwitcher) {
            return false;
        }

        $clone = array_values($component->getClones())[0] ?? null;

        return $clone !== null && method_exists($clone, $method);
    }

    private static function isPlainValue(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (! static::isPlainValue($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    /**
     * Make a unique key for a block field
     */
    protected static function makeKey(string $blockClass, string $fieldName): string
    {
        return $blockClass . '::' . $fieldName;
    }

    // ========================================
    // Schema Manipulation Helpers
    // ========================================

    /**
     * Remove field(s) from schema by name (recursive - searches nested components)
     * Modifies components in-place to avoid cloning issues
     */
    public static function removeFields(array $schema, array | string $fieldNames): array
    {
        $fieldsToRemove = is_array($fieldNames) ? $fieldNames : [$fieldNames];

        // First pass: recursively filter nested children in container components
        foreach ($schema as $component) {
            if (property_exists($component, 'childComponents')) {
                try {
                    $reflection = new \ReflectionProperty($component, 'childComponents');
                    $reflection->setAccessible(true);
                    $childComponents = $reflection->getValue($component);

                    if (is_array($childComponents) && ! empty($childComponents)) {
                        foreach ($childComponents as $key => $children) {
                            if (is_array($children)) {
                                // Recursively filter children
                                $childComponents[$key] = static::removeFields($children, $fieldsToRemove);
                            }
                        }
                        // Update the component's children in-place
                        $reflection->setValue($component, $childComponents);
                    }
                } catch (\Exception $e) {
                    // Continue if we can't access the property
                }
            }
        }

        // Second pass: filter top-level components
        return array_values(array_filter($schema, function ($component) use ($fieldsToRemove) {
            if (! method_exists($component, 'getName')) {
                return true;
            }

            return ! in_array($component->getName(), $fieldsToRemove);
        }));
    }

    /**
     * Add field(s) to the end of schema
     */
    public static function addFields(array $schema, array $fields): array
    {
        return [...$schema, ...$fields];
    }

    /**
     * Insert field(s) at the beginning of schema
     */
    public static function prependFields(array $schema, array $fields): array
    {
        return [...$fields, ...$schema];
    }

    /**
     * Insert field(s) before a specific field, searching recursively through nested containers.
     */
    public static function insertBefore(array $schema, string $beforeFieldName, array $fields): array
    {
        $inserted = false;
        static::insertNestedOnce($schema, $beforeFieldName, $fields, 'before', $inserted);

        return $schema;
    }

    /**
     * Insert field(s) after a specific field, searching recursively through nested containers.
     */
    public static function insertAfter(array $schema, string $afterFieldName, array $fields): array
    {
        $inserted = false;
        static::insertNestedOnce($schema, $afterFieldName, $fields, 'after', $inserted);

        return $schema;
    }

    /**
     * Recursively search for a field and insert new fields before/after it exactly once.
     * Returns the (possibly modified) array for the current level.
     *
     * @param  array  $schema  Passed by reference so top-level insertions propagate back
     * @param  string  $position  'before'|'after'
     * @param  bool  $inserted  Shared flag — set to true once the insertion is made
     */
    protected static function insertNestedOnce(array &$schema, string $targetField, array $fields, string $position, bool &$inserted): array
    {
        if ($inserted) {
            return $schema;
        }

        $index = static::findFieldIndex($schema, $targetField);

        if ($index !== null) {
            $offset = $position === 'before' ? $index : $index + 1;
            $schema = [
                ...array_slice($schema, 0, $offset),
                ...$fields,
                ...array_slice($schema, $offset),
            ];
            $inserted = true;

            return $schema;
        }

        // Not at this level — recurse into Sections only.
        // We deliberately skip Groups (used by the translatable macro and other layout
        // utilities) to avoid matching cloned locale-variant fields inside them.
        foreach ($schema as $component) {
            if ($inserted) {
                break;
            }

            if (! ($component instanceof Section)) {
                continue;
            }

            if (! property_exists($component, 'childComponents')) {
                continue;
            }

            try {
                $reflection = new \ReflectionProperty($component, 'childComponents');
                $reflection->setAccessible(true);
                $childComponents = $reflection->getValue($component);

                if (! is_array($childComponents)) {
                    continue;
                }

                foreach ($childComponents as $key => $children) {
                    if ($inserted || ! is_array($children)) {
                        continue;
                    }

                    static::insertNestedOnce($children, $targetField, $fields, $position, $inserted);

                    if ($inserted) {
                        $childComponents[$key] = $children;
                        $reflection->setValue($component, $childComponents);

                        break;
                    }
                }
            } catch (\Exception $e) {
                // Continue if we can't access the property
            }
        }

        return $schema;
    }

    /**
     * Remove container components (e.g. Sections) by their heading label.
     */
    public static function removeSections(array $schema, array $headings): array
    {
        return array_values(array_filter($schema, function ($component) use ($headings) {
            if (method_exists($component, 'getHeading') && in_array($component->getHeading(), $headings)) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Move a field to a different position
     */
    public static function moveField(array $schema, string $fieldName, int $newPosition): array
    {
        $index = static::findFieldIndex($schema, $fieldName);

        if ($index === null) {
            return $schema;
        }

        $field = $schema[$index];
        unset($schema[$index]);
        $schema = array_values($schema);

        return [
            ...array_slice($schema, 0, $newPosition),
            $field,
            ...array_slice($schema, $newPosition),
        ];
    }

    /**
     * Find the index of a component by field name within a flat array.
     * Checks getName() for plain Fields and the raw $key property for keyed
     * containers such as the Group wrapper produced by the old translatable macro.
     * We read $key directly rather than calling getKey() to avoid accessing
     * $container before the component is mounted in a schema.
     */
    protected static function findFieldIndex(array $schema, string $fieldName): ?int
    {
        foreach ($schema as $index => $component) {
            if (method_exists($component, 'getName') && $component->getName() === $fieldName) {
                return $index;
            }

            if (property_exists($component, 'key')) {
                try {
                    $r = new \ReflectionProperty($component, 'key');
                    $r->setAccessible(true);
                    if ($r->getValue($component) === $fieldName) {
                        return $index;
                    }
                } catch (\Exception $e) {
                    // Continue
                }
            }
        }

        return null;
    }
}
