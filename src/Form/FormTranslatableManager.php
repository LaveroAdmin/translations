<?php

namespace LaveroAdmin\Admin\Translations\Form;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Form\Field;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;
use LaveroAdmin\Admin\Translations\Support\TranslationRepository;
use LaveroAdmin\Admin\Translations\Support\TranslationResolver;

class FormTranslatableManager
{
    public const INPUT_KEY = '_translations';
    public const DELETE_KEY = '_translations_delete';

    /**
     * Active managers keyed by spl_object_id($form).
     *
     * @var array<int, self>
     */
    protected static array $instances = [];

    protected Form $form;

    /**
     * Registered translatable fields keyed by column name.
     *
     * @var array<string, array{field: Field, adapter: string, options: array<string, mixed>}>
     */
    protected array $fields = [];

    protected ?LocaleSwitcherField $switcher = null;

    protected bool $hooksAttached = false;

    /**
     * Whether assets have been injected during current lifecycle.
     */
    protected static bool $assetsInjected = false;

    protected function __construct(Form $form)
    {
        $this->form = $form;
    }

    public static function forForm(Form $form): self
    {
        $id = spl_object_id($form);
        if (!isset(static::$instances[$id])) {
            static::$instances[$id] = new self($form);
        }

        return static::$instances[$id];
    }

    public static function findForForm(Form $form): ?self
    {
        return static::$instances[spl_object_id($form)] ?? null;
    }

    public static function resetAll(): void
    {
        static::$instances = [];
        static::$assetsInjected = false;
    }

    /**
     * Register a Form Field as translatable.
     *
     * @param array<string, mixed> $options
     */
    public function registerField(Field $field, array $options = []): void
    {
        $column = $field->column();
        if (!is_string($column) || $column === '') {
            $this->warnUnsupported($field, is_array($column) ? implode(',', $column) : (string) $column);

            return;
        }

        $adapter = $options['adapter'] ?? FieldAdapterRegistry::resolve($field);
        if ($adapter === null) {
            $this->warnUnsupported($field, $column);

            return;
        }

        if (isset($this->fields[$column])) {
            return;
        }

        $this->fields[$column] = [
            'field'   => $field,
            'adapter' => (string) $adapter,
            'options' => $options,
        ];

        $this->form->ignore($column);
        $this->attachHooksIfNeeded();
        $this->mountSwitcherIfNeeded();
        $this->decorateField($field, $column, (string) $adapter, $options);
        $this->attachFieldValidator($field, $column, $options);
    }

    /**
     * @return array<string, array{field: Field, adapter: string, options: array<string, mixed>}>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * @return array<int, string>
     */
    public function getFieldColumns(): array
    {
        return array_keys($this->fields);
    }

    /**
     * Determine which registered translatable fields have a `required` rule.
     *
     * @return array<int, string>
     */
    public function getRequiredColumns(): array
    {
        $required = [];

        foreach ($this->fields as $column => $meta) {
            if (!empty($meta['options']['required'])) {
                $required[] = $column;
                continue;
            }

            if ($this->fieldHasRequiredRule($meta['field'])) {
                $required[] = $column;
            }
        }

        return $required;
    }

    public function getSwitcher(): ?LocaleSwitcherField
    {
        return $this->switcher;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function resolveLocaleManager(): LocaleManagerContract
    {
        if (function_exists('app') && app()->bound(LocaleManagerContract::class)) {
            return app(LocaleManagerContract::class);
        }

        return new LocaleManager();
    }

    public function resolveRepository(): TranslationRepository
    {
        if (function_exists('app') && app()->bound(TranslationRepository::class)) {
            return app(TranslationRepository::class);
        }

        $locales = $this->resolveLocaleManager();
        $store = new \LaveroAdmin\Admin\Translations\Storage\DatabaseTranslationStore();

        return new TranslationRepository($locales, $store, new TranslationResolver($locales, $store));
    }

    /**
     * Build the full SSR payload passed to the switcher Blade view & JS controller.
     *
     * @return array<string, mixed>
     */
    public function buildSwitcherPayload(): array
    {
        $localeManager = $this->resolveLocaleManager();
        $repository = $this->resolveRepository();
        $model = $this->form->model();

        $enabledLocales = $localeManager->enabled();
        $defaultLocale = $localeManager->defaultLocale();
        $fallbackLocale = $localeManager->fallbackLocale();
        $fields = $this->getFieldColumns();
        $requiredFields = $this->getRequiredColumns();

        $values = [];
        $existingLocales = [];

        foreach ($enabledLocales as $code => $meta) {
            $values[$code] = [];
            foreach ($fields as $col) {
                $values[$code][$col] = null;
            }
        }

        if ($model instanceof Model && $model->exists && $model instanceof TranslatableContract) {
            if (!$model->relationLoaded('translations')) {
                $model->load('translations');
            }

            $extracted = $repository->extractValuesMap($model, $fields);
            foreach ($extracted as $code => $rowData) {
                if (!isset($values[$code])) {
                    continue;
                }
                $existingLocales[$code] = true;
                foreach ($fields as $col) {
                    $values[$code][$col] = $rowData[$col] ?? null;
                }
            }
        }

        // Merge old() input after validation redirect so user input is never lost.
        $oldTranslations = null;
        if (function_exists('old')) {
            $oldTranslations = old(self::INPUT_KEY);
        }

        if (is_array($oldTranslations)) {
            foreach ($oldTranslations as $code => $rowData) {
                $norm = strtolower(trim(str_replace('_', '-', (string) $code)));
                if (!isset($values[$norm]) || !is_array($rowData)) {
                    continue;
                }
                foreach ($fields as $col) {
                    if (array_key_exists($col, $rowData)) {
                        $values[$norm][$col] = $rowData[$col];
                    }
                }
            }
        }

        // Determine validation errors per locale to highlight pills & pick initial locale.
        $errorsByLocale = [];
        $errorBag = $this->resolveErrorBag();
        if ($errorBag instanceof MessageBag && $errorBag->any()) {
            foreach ($errorBag->messages() as $key => $messages) {
                if (preg_match('/^' . preg_quote(self::INPUT_KEY, '/') . '\.([^.]+)\.(.+)$/', (string) $key, $m) === 1) {
                    $errLocale = strtolower($m[1]);
                    $errorsByLocale[$errLocale][$m[2]] = $messages;
                }
            }
        }

        // Choose initial active locale: first locale with validation error, or default locale.
        $activeLocale = $defaultLocale;
        if (!empty($errorsByLocale)) {
            $firstErr = (string) array_key_first($errorsByLocale);
            if (isset($enabledLocales[$firstErr])) {
                $activeLocale = $firstErr;
            }
        } elseif (!isset($enabledLocales[$activeLocale]) && !empty($enabledLocales)) {
            $activeLocale = (string) array_key_first($enabledLocales);
        }

        $fieldMeta = [];
        foreach ($this->fields as $column => $meta) {
            $fieldMeta[$column] = [
                'column'   => $column,
                'label'    => $meta['field']->label(),
                'adapter'  => $meta['adapter'],
                'required' => in_array($column, $requiredFields, true),
                'id'       => (string) $meta['field']->getId(),
            ];
        }

        $localeItems = [];
        $resolver = $repository->resolver();
        $completedCount = 0;

        foreach ($enabledLocales as $code => $meta) {
            $row = $values[$code] ?? [];
            $anyFilled = false;
            foreach ($fields as $col) {
                if ($resolver->isFilledValue($row[$col] ?? null)) {
                    $anyFilled = true;
                    break;
                }
            }

            $reqTotal = count($requiredFields);
            $reqFilled = 0;
            if ($reqTotal > 0) {
                foreach ($requiredFields as $reqCol) {
                    if ($resolver->isFilledValue($row[$reqCol] ?? null)) {
                        $reqFilled++;
                    }
                }
            } else {
                $reqTotal = count($fields);
                foreach ($fields as $col) {
                    if ($resolver->isFilledValue($row[$col] ?? null)) {
                        $reqFilled++;
                    }
                }
            }

            if (!$anyFilled) {
                $status = TranslationRepository::STATUS_MISSING;
            } elseif ($reqTotal > 0 && $reqFilled >= $reqTotal) {
                $status = TranslationRepository::STATUS_COMPLETE;
                $completedCount++;
            } else {
                $status = TranslationRepository::STATUS_PARTIAL;
            }

            $localeItems[$code] = [
                'code'        => $code,
                'short'       => strtoupper($code),
                'name'        => (string) ($meta['name'] ?? strtoupper($code)),
                'native_name' => (string) ($meta['native_name'] ?? $meta['name'] ?? strtoupper($code)),
                'flag'        => (string) ($meta['flag'] ?? $code),
                'flag_emoji'  => LocaleManager::flagEmoji((string) ($meta['flag'] ?? $code)),
                'status'      => $status,
                'filled'      => $reqFilled,
                'total'       => $reqTotal,
                'exists'      => !empty($existingLocales[$code]),
                'has_errors'  => !empty($errorsByLocale[$code]),
                'is_default'  => $code === $defaultLocale,
                'is_fallback' => $code === $fallbackLocale,
            ];
        }

        return [
            'uid'             => 'lvt-' . substr(md5((string) spl_object_id($this->form)), 0, 8),
            'inputKey'        => self::INPUT_KEY,
            'deleteKey'       => self::DELETE_KEY,
            'activeLocale'    => $activeLocale,
            'defaultLocale'   => $defaultLocale,
            'fallbackLocale'  => $fallbackLocale,
            'locales'         => $localeItems,
            'fields'          => $fieldMeta,
            'requiredFields'  => $requiredFields,
            'values'          => $values,
            'errorsByLocale'  => $errorsByLocale,
            'completedCount'  => $completedCount,
            'totalLocales'    => count($localeItems),
            'showFieldBadge'  => (bool) (function_exists('config') ? config('translatable.form.show_field_locale_badge', true) : true),
            'translations'    => [
                'content_language'        => trans('lavero-admin-translations::translatable.content_language'),
                'completed_summary'       => trans('lavero-admin-translations::translatable.completed_summary'),
                'translation_not_created' => trans('lavero-admin-translations::translatable.translation_not_created'),
                'copy_from'               => trans('lavero-admin-translations::translatable.copy_from'),
                'copy_from_locale'        => trans('lavero-admin-translations::translatable.copy_from_locale'),
                'copy_confirm'            => trans('lavero-admin-translations::translatable.copy_confirm'),
                'copied_notice'           => trans('lavero-admin-translations::translatable.copied_notice'),
                'no_source_translations'  => trans('lavero-admin-translations::translatable.no_source_translations'),
                'status_complete'         => trans('lavero-admin-translations::translatable.status_complete'),
                'status_partial'          => trans('lavero-admin-translations::translatable.status_partial'),
                'status_missing'          => trans('lavero-admin-translations::translatable.status_missing'),
                'required_count'          => trans('lavero-admin-translations::translatable.required_count'),
                'delete_translation'      => trans('lavero-admin-translations::translatable.delete_translation'),
                'clear_confirm'           => trans('lavero-admin-translations::translatable.clear_confirm'),
            ],
        ];
    }

    /**
     * Prepare submitted translation input for atomic model persistence.
     *
     * @param array<string, mixed> $inputData
     *
     * @return array<string, array<string, mixed>|null>
     */
    public function extractSubmittedTranslations(array $inputData): array
    {
        $localeManager = $this->resolveLocaleManager();
        $repository = $this->resolveRepository();
        $resolver = $repository->resolver();
        $enabledCodes = $localeManager->codes();
        $defaultLocale = $localeManager->defaultLocale();
        $model = $this->form->model();

        $raw = $inputData[self::INPUT_KEY] ?? null;
        if (!is_array($raw)) {
            // Graceful fallback for direct flat form submissions without JS switcher payload.
            $raw = [];
            $flat = [];
            foreach ($this->fields as $column => $meta) {
                if (array_key_exists($column, $inputData)) {
                    $flat[$column] = $inputData[$column];
                }
            }
            if (!empty($flat)) {
                $raw[$defaultLocale] = $flat;
            }
        }

        $deleteList = [];
        if (isset($inputData[self::DELETE_KEY])) {
            $deleteList = is_array($inputData[self::DELETE_KEY])
                ? $inputData[self::DELETE_KEY]
                : array_filter(explode(',', (string) $inputData[self::DELETE_KEY]));
            $deleteList = array_map(static function ($code): string {
                return strtolower(trim(str_replace('_', '-', (string) $code)));
            }, $deleteList);
        }

        $existingLocales = [];
        if ($model instanceof Model && $model->exists && $model instanceof TranslatableContract) {
            $existingLocales = $model->availableLocales();
        }

        $prepared = [];

        foreach ($raw as $locale => $localeData) {
            $code = strtolower(trim(str_replace('_', '-', (string) $locale)));
            if ($code === '' || (!empty($enabledCodes) && !in_array($code, $enabledCodes, true))) {
                continue;
            }

            if (in_array($code, $deleteList, true)) {
                $prepared[$code] = null;
                continue;
            }

            if (!is_array($localeData)) {
                continue;
            }

            $fieldsData = [];
            $anyFilled = false;

            foreach ($this->fields as $column => $meta) {
                if (!array_key_exists($column, $localeData)) {
                    continue;
                }

                $val = $meta['field']->prepare($localeData[$column]);
                $fieldsData[$column] = $val;

                if ($resolver->isFilledValue($val)) {
                    $anyFilled = true;
                }
            }

            if (empty($fieldsData)) {
                continue;
            }

            // Do not create an empty translation row for a locale that does not yet exist.
            if (!$anyFilled && !in_array($code, $existingLocales, true)) {
                continue;
            }

            $prepared[$code] = $fieldsData;
        }

        // Handle explicit deletion for locales absent from $raw.
        foreach ($deleteList as $code) {
            if ($code !== '' && !array_key_exists($code, $prepared)) {
                $prepared[$code] = null;
            }
        }

        return $prepared;
    }

    protected function attachHooksIfNeeded(): void
    {
        if ($this->hooksAttached) {
            return;
        }

        $this->hooksAttached = true;

        $this->form->editing(function (Form $form): void {
            $model = $form->model();
            if (!$model instanceof Model || !$model->exists || !$model instanceof TranslatableContract) {
                return;
            }

            if (!$model->relationLoaded('translations')) {
                $model->load('translations');
            }

            $payload = $this->buildSwitcherPayload();
            $activeLocale = $payload['activeLocale'];
            $activeValues = $payload['values'][$activeLocale] ?? [];

            foreach ($this->fields as $column => $meta) {
                $meta['field']->value($activeValues[$column] ?? null);
            }
        });

        $this->form->saving(function (Form $form): void {
            $model = $form->model();
            if (!$model instanceof TranslatableContract) {
                return;
            }

            $inputData = [];
            if (function_exists('request')) {
                $inputData = request()->all();
            }

            $formTranslations = $form->input(self::INPUT_KEY);
            if (is_array($formTranslations)) {
                $inputData[self::INPUT_KEY] = $formTranslations;
            }

            $formDeletes = $form->input(self::DELETE_KEY);
            if ($formDeletes !== null) {
                $inputData[self::DELETE_KEY] = $formDeletes;
            }

            foreach (array_keys($this->fields) as $col) {
                $val = $form->input($col);
                if ($val !== null && !array_key_exists($col, $inputData)) {
                    $inputData[$col] = $val;
                }
            }

            $prepared = $this->extractSubmittedTranslations($inputData);
            if (!empty($prepared)) {
                $model->fillTranslations($prepared);
            }
        });
    }

    protected function mountSwitcherIfNeeded(): void
    {
        if ($this->switcher !== null) {
            return;
        }

        $this->switcher = new LocaleSwitcherField($this);
        $this->switcher->setForm($this->form);
        $this->form->ignore(LocaleSwitcherField::COLUMN_NAME);

        if (method_exists($this->form, 'topPanel')) {
            $this->switcher->setMountTarget('form-top-panel');
            $switcher = $this->switcher;
            $this->form->topPanel(static function () use ($switcher): string {
                return (string) $switcher->render();
            }, [
                'key'      => 'lavero-translatable-switcher',
                'variant'  => 'flush',
                'priority' => 10,
            ]);

            return;
        }

        $hasTabs = $this->form->getTab() !== null;
        $hasRows = $this->form->builder()->hasRows();

        if (!$hasTabs && !$hasRows) {
            $columns = $this->form->getLayout()->columns();
            $firstCol = $columns->first();
            if ($firstCol !== null) {
                $firstCol->fields()->prepend($this->switcher);
                $this->form->fields()->prepend($this->switcher);

                return;
            }
        }

        $this->switcher->setMountTarget('card-body-top');
        $this->form->builder()->addHiddenField($this->switcher);
    }

    /**
     * Add data attributes used by the pure Vanilla JS controller.
     *
     * @param array<string, mixed> $options
     */
    protected function decorateField(Field $field, string $column, string $adapter, array $options): void
    {
        $field->setGroupClass('lavero-translatable-field-group');
        $field->setLabelClass(['lavero-translatable-label']);
        $field->attribute('data-translatable', '1');
        $field->attribute('data-translatable-field', $column);
        $field->attribute('data-translatable-adapter', $adapter);

        if (isset($options['fallback']) && $options['fallback'] === false) {
            $field->attribute('data-translatable-fallback', '0');
        }

        if (!empty($options['required'])) {
            $field->attribute('data-translatable-required', '1');
        }
    }

    /**
     * Attach per-locale validation closure to the field.
     * Rules are resolved lazily at validation time so chaining ->rules() after ->translatable() works!
     *
     * @param array<string, mixed> $options
     */
    protected function attachFieldValidator(Field $field, string $column, array $options): void
    {
        $manager = $this;

        $field->validator(function (array $input) use ($manager, $column, $options) {
            /** @var Field $this */
            $rules = Closure::bind(function () {
                return $this->getRules();
            }, $this, Field::class)();

            if (empty($rules)) {
                return false;
            }

            $localeManager = $manager->resolveLocaleManager();
            $repository = $manager->resolveRepository();
            $resolver = $repository->resolver();
            $defaultLocale = $localeManager->defaultLocale();
            $enabledCodes = $localeManager->codes();
            $translations = $input[FormTranslatableManager::INPUT_KEY] ?? null;

            // Graceful fallback when non-JS tests/forms submit flat column directly.
            if (!is_array($translations)) {
                if (!Arr::has($input, $column)) {
                    return false;
                }

                return Validator::make(
                    $input,
                    [$column => $rules],
                    $this->getValidationMessages(),
                    [$column => $this->label()]
                );
            }

            $validateAll = !empty($options['validate_all_locales']);
            $targetLocales = [];

            foreach ($enabledCodes as $code) {
                $row = $translations[$code] ?? null;
                $hasAnyData = false;
                if (is_array($row)) {
                    foreach ($manager->getFieldColumns() as $fCol) {
                        if ($resolver->isFilledValue($row[$fCol] ?? null)) {
                            $hasAnyData = true;
                            break;
                        }
                    }
                }

                if ($validateAll || $code === $defaultLocale || $hasAnyData) {
                    $targetLocales[] = $code;
                }
            }

            $model = $manager->getForm()->model();
            if ($model instanceof Model && $model->exists && $model instanceof TranslatableContract) {
                foreach ($model->availableLocales() as $existingCode) {
                    if (in_array($existingCode, $enabledCodes, true) && !in_array($existingCode, $targetLocales, true)) {
                        $targetLocales[] = $existingCode;
                    }
                }
            }

            if (empty($targetLocales)) {
                return false;
            }

            $validatorRules = [];
            $validatorData = [];
            $validatorAttributes = [];
            $customMessages = [];
            $fieldMessages = (array) $this->getValidationMessages();

            foreach ($targetLocales as $locale) {
                $errorKey = FormTranslatableManager::INPUT_KEY . ".{$locale}.{$column}";
                $preparedRules = $manager->rewriteLocaleRules($rules, $locale, $model);

                $validatorRules[$errorKey] = $preparedRules;
                $validatorData[FormTranslatableManager::INPUT_KEY][$locale][$column] = $translations[$locale][$column] ?? null;
                $validatorAttributes[$errorKey] = '[' . strtoupper($locale) . '] ' . $this->label();

                foreach ($fieldMessages as $ruleKey => $msg) {
                    $customMessages["{$errorKey}.{$ruleKey}"] = '[' . strtoupper($locale) . '] ' . $msg;
                }
            }

            return Validator::make($validatorData, $validatorRules, $customMessages, $validatorAttributes);
        });
    }

    /**
     * Allow {{locale}} placeholder inside validation rules (e.g. unique:article_translations,slug,{{id}},article_id,locale,{{locale}}).
     *
     * @param array<int, mixed>|string $rules
     * @param mixed                    $model
     *
     * @return array<int, mixed>
     */
    public function rewriteLocaleRules($rules, string $locale, $model): array
    {
        $list = is_array($rules) ? $rules : array_filter(explode('|', (string) $rules));
        $rewritten = [];

        foreach ($list as $rule) {
            if (is_string($rule)) {
                $rule = str_replace('{{locale}}', $locale, $rule);
                if ($model instanceof Model && $model->exists) {
                    $rule = str_replace('{{id}}', (string) $model->getKey(), $rule);
                }
            }
            $rewritten[] = $rule;
        }

        return $rewritten;
    }

    /**
     * Inspect whether a field currently carries a `required` rule.
     */
    public function fieldHasRequiredRule(Field $field): bool
    {
        $rules = Closure::bind(function () {
            $mode = $this->data === null ? 'create' : 'update';
            if ($mode === 'create' && !empty($this->creationRules)) {
                return $this->creationRules;
            }
            if ($mode === 'update' && !empty($this->updateRules)) {
                return $this->updateRules;
            }

            return $this->rules;
        }, $field, Field::class)();

        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }

        if (!is_array($rules)) {
            return false;
        }

        foreach ($rules as $rule) {
            if (is_string($rule)) {
                $name = strtolower(trim(explode(':', $rule, 2)[0]));
                if ($name === 'required') {
                    return true;
                }
            }
        }

        return false;
    }

    protected function warnUnsupported(Field $field, string $column): void
    {
        $warn = function_exists('config') ? (bool) config('translatable.form.warn_unsupported_fields', true) : true;
        if (!$warn) {
            return;
        }

        $message = trans('lavero-admin-translations::translatable.unsupported_field', [
            'field'  => class_basename($field),
            'column' => $column,
        ]);

        if (function_exists('admin_warning')) {
            admin_warning('Translatable', $message);
        }

        try {
            Log::warning('[LaveroAdmin Translatable] ' . $message);
        } catch (\Throwable $e) {
            // Ignore logging failures in minimal environments.
        }
    }

    protected function resolveErrorBag(): ?MessageBag
    {
        if (function_exists('app') && app()->bound('session.store')) {
            $errors = app('session.store')->get('errors');
            if ($errors && method_exists($errors, 'getBag')) {
                return $errors->getBag('default');
            }
        }

        return null;
    }

    /**
     * Inject CSS and JS assets directly into LaveroAdmin asset stacks so the package
     * works immediately even before vendor:publish is executed.
     */
    public static function ensureAssetsInjected(): void
    {
        if (!class_exists('LaveroAdmin\\Admin\\Admin')) {
            return;
        }

        $cssPath = __DIR__ . '/../../resources/assets/css/translatable.css';
        $jsPath = __DIR__ . '/../../resources/assets/js/translatable.js';

        if (is_file($cssPath)) {
            $css = file_get_contents($cssPath);
            if (is_string($css) && $css !== '') {
                \LaveroAdmin\Admin\Admin::style($css);
            }
        }

        if (is_file($jsPath)) {
            $js = file_get_contents($jsPath);
            if (is_string($js) && $js !== '') {
                \LaveroAdmin\Admin\Admin::script($js);
            }
        }

        static::$assetsInjected = true;
    }
}
