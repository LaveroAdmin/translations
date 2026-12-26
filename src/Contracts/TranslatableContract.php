<?php

namespace LaveroAdmin\Admin\Translations\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

interface TranslatableContract
{
    /**
     * Get the list of translatable attribute names.
     *
     * @return array<int, string>
     */
    public function getTranslatedAttributes(): array;

    /**
     * Get the translation table name for this model.
     */
    public function getTranslationTable(): string;

    /**
     * Get the foreign key column on the translation table referencing this model.
     */
    public function getTranslationForeignKey(): string;

    /**
     * Get the locale column name on the translation table.
     */
    public function getLocaleKey(): string;

    /**
     * Get the translation model class name.
     */
    public function getTranslationModelClass(): string;

    /**
     * Translations HasMany relation.
     */
    public function translations(): HasMany;

    /**
     * Get the translation model for a locale (optionally falling back).
     */
    public function translate(?string $locale = null, bool $withFallback = false): ?Model;

    /**
     * Get a single translated attribute value.
     *
     * @return mixed
     */
    public function getTranslation(?string $locale, string $attribute, ?bool $useFallback = null);

    /**
     * Stage a translated attribute value for a locale.
     *
     * @param mixed $value
     *
     * @return $this
     */
    public function setTranslation(string $locale, string $attribute, $value);

    /**
     * Check whether a translation row exists for the given locale.
     */
    public function hasTranslation(?string $locale = null): bool;

    /**
     * Get all locale codes that have a translation row for this model.
     *
     * @return array<int, string>
     */
    public function availableLocales(): array;

    /**
     * Determine whether fallback is enabled for this model or a specific attribute.
     */
    public function shouldUseFallback(?string $attribute = null): bool;

    /**
     * Get the fallback locale code for this model.
     */
    public function getFallbackLocale(): string;
}
