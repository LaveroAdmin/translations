<?php

namespace LaveroAdmin\Admin\Translations\Support;

use Illuminate\Database\Eloquent\Model;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslationStoreContract;

class TranslationResolver
{
    public const STATE_FILLED = 'filled';
    public const STATE_EMPTY = 'empty';
    public const STATE_MISSING = 'missing';

    protected LocaleManagerContract $locales;

    protected TranslationStoreContract $store;

    public function __construct(LocaleManagerContract $locales, TranslationStoreContract $store)
    {
        $this->locales = $locales;
        $this->store = $store;
    }

    /**
     * Resolve a translated attribute value with explicit state metadata.
     *
     * Distinguishes three states strictly:
     * - filled: translation row exists and the attribute has a non-empty value
     * - empty: translation row exists, but the attribute is null or empty string
     * - missing: translation row does not exist for the requested locale
     *
     * @return array{value: mixed, locale: string|null, requested_locale: string, is_fallback: bool, state: string}
     */
    public function resolve(
        Model $model,
        string $attribute,
        ?string $locale = null,
        ?bool $useFallback = null
    ): array {
        /** @var TranslatableContract&Model $model */
        $requested = $this->normalizeLocale($locale ?: $this->locales->current());
        $primary = $this->readFromLocale($model, $attribute, $requested);

        $fallbackEnabled = $useFallback !== null
            ? $useFallback
            : $model->shouldUseFallback($attribute);

        $emptyAsMissing = $this->shouldTreatEmptyAsMissing($model);

        if ($primary['state'] === self::STATE_FILLED) {
            return [
                'value'            => $primary['value'],
                'locale'           => $requested,
                'requested_locale' => $requested,
                'is_fallback'      => false,
                'state'            => self::STATE_FILLED,
            ];
        }

        if ($primary['state'] === self::STATE_EMPTY && (!$fallbackEnabled || !$emptyAsMissing)) {
            return [
                'value'            => $primary['value'],
                'locale'           => $requested,
                'requested_locale' => $requested,
                'is_fallback'      => false,
                'state'            => self::STATE_EMPTY,
            ];
        }

        if ($fallbackEnabled) {
            $fallbackLocale = $this->normalizeLocale($model->getFallbackLocale());
            if ($fallbackLocale !== '' && $fallbackLocale !== $requested) {
                $fallback = $this->readFromLocale($model, $attribute, $fallbackLocale);
                if ($fallback['state'] !== self::STATE_MISSING) {
                    if ($fallback['state'] === self::STATE_FILLED || $primary['state'] === self::STATE_MISSING) {
                        return [
                            'value'            => $fallback['value'],
                            'locale'           => $fallbackLocale,
                            'requested_locale' => $requested,
                            'is_fallback'      => true,
                            'state'            => $fallback['state'],
                        ];
                    }
                }
            }
        }

        return [
            'value'            => $primary['value'],
            'locale'           => $primary['state'] === self::STATE_MISSING ? null : $requested,
            'requested_locale' => $requested,
            'is_fallback'      => false,
            'state'            => $primary['state'],
        ];
    }

    /**
     * Resolve the translation model for a locale, optionally falling back.
     */
    public function resolveModel(Model $model, ?string $locale = null, bool $withFallback = false): ?Model
    {
        /** @var TranslatableContract&Model $model */
        $requested = $this->normalizeLocale($locale ?: $this->locales->current());
        $translation = $this->store->getForModel($model, $requested);

        if ($translation !== null) {
            return $translation;
        }

        if ($withFallback) {
            $fallbackLocale = $this->normalizeLocale($model->getFallbackLocale());
            if ($fallbackLocale !== '' && $fallbackLocale !== $requested) {
                return $this->store->getForModel($model, $fallbackLocale);
            }
        }

        return null;
    }

    /**
     * Read raw value and state from pending in-memory edits or persisted store.
     *
     * @return array{value: mixed, state: string}
     */
    protected function readFromLocale(Model $model, string $attribute, string $locale): array
    {
        $hasPending = false;
        $pendingValue = null;

        if (method_exists($model, 'getPendingTranslations')) {
            $pending = $model->getPendingTranslations();
            if (array_key_exists($locale, $pending)) {
                $localeData = $pending[$locale];
                if ($localeData === null) {
                    return ['value' => null, 'state' => self::STATE_MISSING];
                }

                if (is_array($localeData) && array_key_exists($attribute, $localeData)) {
                    $hasPending = true;
                    $pendingValue = $localeData[$attribute];
                }
            }
        }

        if ($hasPending) {
            return [
                'value' => $pendingValue,
                'state' => $this->isFilledValue($pendingValue) ? self::STATE_FILLED : self::STATE_EMPTY,
            ];
        }

        $row = $this->store->getForModel($model, $locale);
        if ($row === null) {
            return ['value' => null, 'state' => self::STATE_MISSING];
        }

        $value = $row->getAttribute($attribute);

        return [
            'value' => $value,
            'state' => $this->isFilledValue($value) ? self::STATE_FILLED : self::STATE_EMPTY,
        ];
    }

    /**
     * Determine whether a translated value counts as genuinely filled.
     *
     * @param mixed $value
     */
    public function isFilledValue($value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_bool($value) || is_int($value) || is_float($value)) {
            return true;
        }

        if (is_array($value)) {
            return !empty($value);
        }

        $string = trim((string) $value);
        if ($string === '') {
            return false;
        }

        // Detect empty WYSIWYG markup such as "<p></p>", "<p><br></p>", "<p>&nbsp;</p>".
        if (strpos($string, '<') !== false) {
            $stripped = strip_tags($string, '<img><video><audio><iframe><svg><hr>');
            $stripped = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $stripped = str_replace("\xC2\xA0", ' ', $stripped);

            return trim($stripped) !== '';
        }

        return true;
    }

    protected function shouldTreatEmptyAsMissing(Model $model): bool
    {
        if (property_exists($model, 'treatEmptyTranslationAsMissing')) {
            return (bool) $model->treatEmptyTranslationAsMissing;
        }

        if (function_exists('config')) {
            return (bool) config('translatable.fallback.empty_as_missing', false);
        }

        return false;
    }

    protected function normalizeLocale(string $locale): string
    {
        return strtolower(trim(str_replace('_', '-', $locale)));
    }
}
