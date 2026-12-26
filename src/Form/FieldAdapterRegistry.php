<?php

namespace LaveroAdmin\Admin\Translations\Form;

use LaveroAdmin\Admin\Form\Field;

class FieldAdapterRegistry
{
    /**
     * Explicit PHP Field class => JS adapter name mappings.
     * Checked in registration order (most specific subclasses first).
     *
     * @var array<string, string>
     */
    protected static array $adapters = [
        // Official WYSIWYG editor extensions (checked before Textarea subclass fallback)
        'LaveroAdmin\\Admin\\CKEditor\\Editor' => 'ckeditor5',
        'LaveroAdmin\\Admin\\TipTap\\Editor'   => 'tiptap',

        // Core rich/multi-line inputs
        'LaveroAdmin\\Admin\\Form\\Field\\Textarea' => 'textarea',

        // Choice/selection inputs
        'LaveroAdmin\\Admin\\Form\\Field\\MultipleSelect' => 'select-multiple',
        'LaveroAdmin\\Admin\\Form\\Field\\Tags'           => 'tags',
        'LaveroAdmin\\Admin\\Form\\Field\\Select'         => 'select',

        // Boolean / multi-choice inputs
        'LaveroAdmin\\Admin\\Form\\Field\\SwitchField'    => 'switch',
        'LaveroAdmin\\Admin\\Form\\Field\\CheckboxButton' => 'checkbox',
        'LaveroAdmin\\Admin\\Form\\Field\\CheckboxCard'   => 'checkbox',
        'LaveroAdmin\\Admin\\Form\\Field\\Checkbox'       => 'checkbox',
        'LaveroAdmin\\Admin\\Form\\Field\\RadioButton'    => 'radio',
        'LaveroAdmin\\Admin\\Form\\Field\\RadioCard'      => 'radio',
        'LaveroAdmin\\Admin\\Form\\Field\\Radio'          => 'radio',

        // Plain & text-like inputs
        'LaveroAdmin\\Admin\\Form\\Field\\Text'     => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Url'      => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Email'    => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Ip'       => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Color'    => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Number'   => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Decimal'  => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Currency' => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Date'     => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Datetime' => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Time'     => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Year'     => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Month'    => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Slider'   => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Rate'     => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Icon'     => 'text',
        'LaveroAdmin\\Admin\\Form\\Field\\Hidden'   => 'text',
    ];

    /**
     * Explicitly unsupported structural / relational / binary field classes.
     *
     * @var array<int, string>
     */
    protected static array $unsupported = [
        'LaveroAdmin\\Admin\\Form\\Field\\HasMany',
        'LaveroAdmin\\Admin\\Form\\Field\\BelongsTo',
        'LaveroAdmin\\Admin\\Form\\Field\\BelongsToMany',
        'LaveroAdmin\\Admin\\Form\\Field\\Embeds',
        'LaveroAdmin\\Admin\\Form\\Field\\Table',
        'LaveroAdmin\\Admin\\Form\\Field\\Captcha',
        'LaveroAdmin\\Admin\\Form\\Field\\Id',
        'LaveroAdmin\\Admin\\Form\\Field\\Display',
        'LaveroAdmin\\Admin\\Form\\Field\\Divider',
        'LaveroAdmin\\Admin\\Form\\Field\\Button',
        'LaveroAdmin\\Admin\\Form\\Field\\Html',
        'LaveroAdmin\\Admin\\Form\\Field\\File',
        'LaveroAdmin\\Admin\\Form\\Field\\Image',
        'LaveroAdmin\\Admin\\Form\\Field\\MultipleFile',
        'LaveroAdmin\\Admin\\Form\\Field\\MultipleImage',
        'LaveroAdmin\\Admin\\Form\\Field\\Map',
        'LaveroAdmin\\Admin\\Form\\Field\\Password',
        'LaveroAdmin\\Admin\\Form\\Field\\Nullable',
        LocaleSwitcherField::class,
        TranslatableGroupField::class,
    ];

    /**
     * Register a custom PHP field class => JS adapter mapping (prepended for subclass priority).
     */
    public static function register(string $fieldClass, string $adapter): void
    {
        $clean = ltrim($fieldClass, '\\');
        static::$adapters = array_merge([$clean => $adapter], static::$adapters);

        static::$unsupported = array_values(array_filter(
            static::$unsupported,
            static function (string $cls) use ($clean): bool {
                return $cls !== $clean;
            }
        ));
    }

    /**
     * Mark a field class as explicitly unsupported for translatable mode.
     */
    public static function markUnsupported(string $fieldClass): void
    {
        $clean = ltrim($fieldClass, '\\');
        if (!in_array($clean, static::$unsupported, true)) {
            static::$unsupported[] = $clean;
        }
    }

    /**
     * Check whether a Field instance (or class name) supports translatable mode.
     *
     * @param Field|string $field
     */
    public static function supports($field): bool
    {
        return static::resolve($field) !== null;
    }

    /**
     * Resolve the JS adapter identifier for a Field instance (or class name), or null if unsupported.
     *
     * @param Field|string $field
     */
    public static function resolve($field): ?string
    {
        $class = is_object($field) ? get_class($field) : ltrim((string) $field, '\\');

        foreach (static::$unsupported as $blocked) {
            if ($class === $blocked || is_a($class, $blocked, true)) {
                return null;
            }
        }

        if (isset(static::$adapters[$class])) {
            return static::$adapters[$class];
        }

        foreach (static::$adapters as $registeredClass => $adapter) {
            if (is_a($class, $registeredClass, true)) {
                return $adapter;
            }
        }

        return null;
    }

    /**
     * Get all registered adapters.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return static::$adapters;
    }
}
