<?php

namespace LaveroAdmin\Admin\Translations\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

interface TranslationStoreContract
{
    /**
     * Fetch the translation model for a given model and locale.
     */
    public function getForModel(Model $model, string $locale): ?Model;

    /**
     * Fetch all translation models for a given model.
     */
    public function allForModel(Model $model): Collection;

    /**
     * Persist attributes for a single locale.
     *
     * @param array<string, mixed> $attributes
     */
    public function save(Model $model, string $locale, array $attributes): Model;

    /**
     * Persist translations for multiple locales atomically.
     *
     * @param array<string, array<string, mixed>|null> $translationsByLocale
     */
    public function saveMany(Model $model, array $translationsByLocale): void;

    /**
     * Delete translation for a single locale.
     */
    public function delete(Model $model, string $locale): bool;

    /**
     * Delete all translations for the given model.
     */
    public function deleteAll(Model $model): int;
}
