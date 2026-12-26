<?php

namespace LaveroAdmin\Admin\Translations\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslationStoreContract;
use LaveroAdmin\Admin\Translations\Eloquent\TranslatableBuilder;
use LaveroAdmin\Admin\Translations\Models\Translation;
use LaveroAdmin\Admin\Translations\Storage\DatabaseTranslationStore;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;
use LaveroAdmin\Admin\Translations\Support\TranslationRepository;
use LaveroAdmin\Admin\Translations\Support\TranslationResolver;

trait Translatable
{
    /**
     * Staged in-memory translations pending persistence on model save.
     * Format: ['en' => ['title' => '...'], 'de' => null] (null = delete locale row).
     *
     * @var array<string, array<string, mixed>|null>
     */
    protected array $pendingTranslations = [];

    /**
     * Boot the Translatable trait.
     */
    public static function bootTranslatable(): void
    {
        static::saved(static function (Model $model): void {
            if (method_exists($model, 'persistPendingTranslations')) {
                $model->persistPendingTranslations();
            }
        });

        static::deleting(static function (Model $model): void {
            $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($model), true);
            $isForceDeleting = !$usesSoftDeletes || (method_exists($model, 'isForceDeleting') && $model->isForceDeleting());

            if ($isForceDeleting && method_exists($model, 'deleteTranslations')) {
                $model->deleteTranslations();
            }
        });
    }

    /**
     * Return custom Eloquent builder with translation scopes and JOIN-free sorting/filtering.
     *
     * @param \Illuminate\Database\Query\Builder $query
     *
     * @return TranslatableBuilder
     */
    public function newEloquentBuilder($query)
    {
        return new TranslatableBuilder($query);
    }

    /**
     * Resolve LocaleManager (works both inside Laravel container and standalone).
     */
    protected function resolveLocaleManager(): LocaleManagerContract
    {
        if (function_exists('app') && app()->bound(LocaleManagerContract::class)) {
            return app(LocaleManagerContract::class);
        }

        return new LocaleManager();
    }

    /**
     * Resolve TranslationStore.
     */
    protected function resolveTranslationStore(): TranslationStoreContract
    {
        if (function_exists('app') && app()->bound(TranslationStoreContract::class)) {
            return app(TranslationStoreContract::class);
        }

        return new DatabaseTranslationStore();
    }

    /**
     * Resolve TranslationResolver.
     */
    protected function resolveTranslationResolver(): TranslationResolver
    {
        if (function_exists('app') && app()->bound(TranslationResolver::class)) {
            return app(TranslationResolver::class);
        }

        return new TranslationResolver($this->resolveLocaleManager(), $this->resolveTranslationStore());
    }

    /**
     * Resolve TranslationRepository.
     */
    protected function resolveTranslationRepository(): TranslationRepository
    {
        if (function_exists('app') && app()->bound(TranslationRepository::class)) {
            return app(TranslationRepository::class);
        }

        return new TranslationRepository(
            $this->resolveLocaleManager(),
            $this->resolveTranslationStore(),
            $this->resolveTranslationResolver()
        );
    }

    /**
     * Get the list of translatable attributes defined on the model.
     *
     * @return array<int, string>
     */
    public function getTranslatedAttributes(): array
    {
        if (property_exists($this, 'translatedAttributes') && is_array($this->translatedAttributes)) {
            return array_values($this->translatedAttributes);
        }

        return [];
    }

    public function isTranslatableAttribute(string $key): bool
    {
        return in_array($key, $this->getTranslatedAttributes(), true);
    }

    /**
     * Get the translation table name for this model.
     */
    public function getTranslationTable(): string
    {
        if (property_exists($this, 'translationTable') && is_string($this->translationTable) && $this->translationTable !== '') {
            return $this->translationTable;
        }

        $modelClass = $this->getTranslationModelClass();
        if ($modelClass !== Translation::class && class_exists($modelClass)) {
            $instance = new $modelClass();
            if ($instance instanceof Model) {
                return $instance->getTable();
            }
        }

        return Str::singular($this->getTable()) . '_translations';
    }

    /**
     * Get the foreign key column on the translation table referencing this model.
     */
    public function getTranslationForeignKey(): string
    {
        if (property_exists($this, 'translationForeignKey') && is_string($this->translationForeignKey) && $this->translationForeignKey !== '') {
            return $this->translationForeignKey;
        }

        return $this->getForeignKey();
    }

    /**
     * Get the locale column name on the translation table.
     */
    public function getLocaleKey(): string
    {
        if (property_exists($this, 'localeKey') && is_string($this->localeKey) && $this->localeKey !== '') {
            return $this->localeKey;
        }

        if (function_exists('config')) {
            return (string) config('translatable.locale_column', 'locale');
        }

        return 'locale';
    }

    /**
     * Get the translation model class (custom or auto-detected sibling, else dynamic Translation).
     */
    public function getTranslationModelClass(): string
    {
        if (property_exists($this, 'translationModel') && is_string($this->translationModel) && $this->translationModel !== '') {
            return $this->translationModel;
        }

        $siblingClass = static::class . 'Translation';
        if (class_exists($siblingClass) && is_subclass_of($siblingClass, Model::class)) {
            return $siblingClass;
        }

        return Translation::class;
    }

    /**
     * Instantiate a properly configured translation model bound to this model's table and connection.
     */
    public function newTranslationInstance(array $attributes = []): Model
    {
        $class = $this->getTranslationModelClass();

        /** @var Model $instance */
        $instance = new $class($attributes);
        $instance->setTable($this->getTranslationTable());

        if ($this->getConnectionName() !== null) {
            $instance->setConnection($this->getConnectionName());
        }

        return $instance;
    }

    /**
     * HasMany relation to all translations of this model.
     */
    public function translations(): HasMany
    {
        $related = $this->newTranslationInstance();

        return new HasMany(
            $related->newQuery(),
            $this,
            $related->getTable() . '.' . $this->getTranslationForeignKey(),
            $this->getKeyName()
        );
    }

    /**
     * HasOne relation scoped to the current content locale.
     */
    public function translation(): HasOne
    {
        $related = $this->newTranslationInstance();
        $locale = $this->resolveLocaleManager()->current();

        $relation = new HasOne(
            $related->newQuery(),
            $this,
            $related->getTable() . '.' . $this->getTranslationForeignKey(),
            $this->getKeyName()
        );

        return $relation->where($this->getLocaleKey(), $locale);
    }

    /**
     * Get the translation model for a locale (optionally using fallback locale).
     */
    public function translate(?string $locale = null, bool $withFallback = false): ?Model
    {
        return $this->resolveTranslationResolver()->resolveModel($this, $locale, $withFallback);
    }

    /**
     * Get an existing translation model for a locale or instantiate a new unsaved one.
     */
    public function translateOrNew(?string $locale = null): Model
    {
        $code = $this->normalizeTranslationLocale($locale ?: $this->resolveLocaleManager()->current());
        $existing = $this->translate($code, false);

        if ($existing !== null) {
            return $existing;
        }

        $instance = $this->newTranslationInstance([
            $this->getLocaleKey() => $code,
        ]);

        if ($this->exists) {
            $instance->setAttribute($this->getTranslationForeignKey(), $this->getKey());
        }

        return $instance;
    }

    /**
     * Alias for translate($locale, true).
     */
    public function translateOrDefault(?string $locale = null): ?Model
    {
        return $this->translate($locale, true);
    }

    /**
     * Get a single translated attribute value.
     *
     * @return mixed
     */
    public function getTranslation(?string $locale, string $attribute, ?bool $useFallback = null)
    {
        $resolved = $this->getTranslationWithMeta($locale, $attribute, $useFallback);

        return $resolved['value'];
    }

    /**
     * Get a translated attribute value with state & fallback metadata.
     *
     * @return array{value: mixed, locale: string|null, requested_locale: string, is_fallback: bool, state: string}
     */
    public function getTranslationWithMeta(?string $locale, string $attribute, ?bool $useFallback = null): array
    {
        return $this->resolveTranslationResolver()->resolve($this, $attribute, $locale, $useFallback);
    }

    /**
     * Stage a single translated attribute value for a locale.
     *
     * @param mixed $value
     *
     * @return $this
     */
    public function setTranslation(string $locale, string $attribute, $value): self
    {
        $code = $this->normalizeTranslationLocale($locale);
        if (!isset($this->pendingTranslations[$code]) || !is_array($this->pendingTranslations[$code])) {
            $this->pendingTranslations[$code] = [];
        }

        $this->pendingTranslations[$code][$attribute] = $value;

        return $this;
    }

    /**
     * Stage multiple translated attributes for a single locale.
     *
     * @param array<string, mixed> $attributes
     *
     * @return $this
     */
    public function setTranslations(string $locale, array $attributes): self
    {
        $code = $this->normalizeTranslationLocale($locale);
        $allowed = $this->getTranslatedAttributes();

        foreach ($attributes as $attribute => $value) {
            if (!empty($allowed) && !in_array($attribute, $allowed, true)) {
                continue;
            }
            $this->setTranslation($code, $attribute, $value);
        }

        return $this;
    }

    /**
     * Stage translations for multiple locales at once (['ru' => [...], 'en' => [...]]).
     *
     * @param array<string, array<string, mixed>|null> $translationsByLocale
     *
     * @return $this
     */
    public function fillTranslations(array $translationsByLocale): self
    {
        foreach ($translationsByLocale as $locale => $attributes) {
            $code = $this->normalizeTranslationLocale((string) $locale);
            if ($code === '') {
                continue;
            }

            if ($attributes === null) {
                $this->pendingTranslations[$code] = null;
                continue;
            }

            if (is_array($attributes)) {
                $this->setTranslations($code, $attributes);
            }
        }

        return $this;
    }

    /**
     * Persist staged translations (or a supplied map) immediately inside a transaction.
     *
     * @param array<string, array<string, mixed>|null>|null $translationsByLocale
     *
     * @return $this
     */
    public function saveTranslations(?array $translationsByLocale = null): self
    {
        if ($translationsByLocale !== null) {
            $this->fillTranslations($translationsByLocale);
        }

        $this->persistPendingTranslations();

        return $this;
    }

    /**
     * Persist any staged translations for this model and clear pending buffer.
     */
    public function persistPendingTranslations(): void
    {
        if (empty($this->pendingTranslations) || !$this->exists) {
            return;
        }

        $pending = $this->pendingTranslations;
        $this->pendingTranslations = [];

        $this->resolveTranslationStore()->saveMany($this, $pending);
    }

    /**
     * @return array<string, array<string, mixed>|null>
     */
    public function getPendingTranslations(): array
    {
        return $this->pendingTranslations;
    }

    public function clearPendingTranslations(): void
    {
        $this->pendingTranslations = [];
    }

    /**
     * Delete a single locale translation row.
     */
    public function deleteTranslation(string $locale): bool
    {
        $code = $this->normalizeTranslationLocale($locale);
        unset($this->pendingTranslations[$code]);

        return $this->resolveTranslationStore()->delete($this, $code);
    }

    /**
     * Delete translations for specific locales, or all locales when null.
     *
     * @param array<int, string>|null $locales
     */
    public function deleteTranslations(?array $locales = null): int
    {
        if ($locales === null) {
            $this->pendingTranslations = [];

            return $this->resolveTranslationStore()->deleteAll($this);
        }

        $count = 0;
        foreach ($locales as $locale) {
            if ($this->deleteTranslation($locale)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Check whether a translation row exists for the given locale.
     */
    public function hasTranslation(?string $locale = null): bool
    {
        $code = $this->normalizeTranslationLocale($locale ?: $this->resolveLocaleManager()->current());

        if (array_key_exists($code, $this->pendingTranslations)) {
            return is_array($this->pendingTranslations[$code]);
        }

        return $this->resolveTranslationStore()->getForModel($this, $code) !== null;
    }

    /**
     * Check whether all required translated attributes are genuinely filled for a locale.
     *
     * @param array<int, string>|null $requiredAttributes
     */
    public function hasFilledTranslation(string $locale, ?array $requiredAttributes = null): bool
    {
        $status = $this->resolveTranslationRepository()->completion($this, $locale, $requiredAttributes);

        return $status['status'] === TranslationRepository::STATUS_COMPLETE;
    }

    /**
     * Get translation completion status ('complete', 'partial', 'missing').
     *
     * @param array<int, string>|null $requiredAttributes
     */
    public function translationStatus(string $locale, ?array $requiredAttributes = null): string
    {
        return $this->resolveTranslationRepository()->completion($this, $locale, $requiredAttributes)['status'];
    }

    /**
     * Get detailed translation completion stats for a locale.
     *
     * @param array<int, string>|null $requiredAttributes
     *
     * @return array{status: string, filled: int, total: int, any_filled: bool, exists: bool}
     */
    public function translationCompletion(string $locale, ?array $requiredAttributes = null): array
    {
        return $this->resolveTranslationRepository()->completion($this, $locale, $requiredAttributes);
    }

    /**
     * Get all available locale codes persisted for this model.
     *
     * @return array<int, string>
     */
    public function availableLocales(): array
    {
        return $this->resolveTranslationRepository()->availableLocales($this);
    }

    /**
     * Determine whether fallback is enabled for this model or a specific attribute.
     */
    public function shouldUseFallback(?string $attribute = null): bool
    {
        if ($attribute !== null && property_exists($this, 'translationFallbackAttributes') && is_array($this->translationFallbackAttributes)) {
            if (array_key_exists($attribute, $this->translationFallbackAttributes)) {
                return (bool) $this->translationFallbackAttributes[$attribute];
            }
        }

        if (property_exists($this, 'useTranslationFallback') && is_bool($this->useTranslationFallback)) {
            return $this->useTranslationFallback;
        }

        if (function_exists('config')) {
            return (bool) config('translatable.fallback.enabled', true);
        }

        return true;
    }

    /**
     * Get the fallback locale code for this model.
     */
    public function getFallbackLocale(): string
    {
        if (property_exists($this, 'translationFallbackLocale') && is_string($this->translationFallbackLocale) && $this->translationFallbackLocale !== '') {
            return $this->normalizeTranslationLocale($this->translationFallbackLocale);
        }

        return $this->resolveLocaleManager()->fallbackLocale();
    }

    /**
     * Intercept magic attribute access for translated attributes.
     *
     * @param string $key
     *
     * @return mixed
     */
    public function getAttribute($key)
    {
        if (is_string($key) && $this->isTranslatableAttribute($key)) {
            if ($this->hasGetMutator($key)) {
                return parent::getAttribute($key);
            }

            if (array_key_exists($key, $this->attributes)) {
                return parent::getAttribute($key);
            }

            return $this->getTranslation(null, $key);
        }

        return parent::getAttribute($key);
    }

    /**
     * Intercept attribute writes for translated attributes (never written to parent table).
     *
     * @param string $key
     * @param mixed  $value
     *
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        if (is_string($key) && $this->isTranslatableAttribute($key)) {
            $locale = $this->resolveLocaleManager()->current();
            $this->setTranslation($locale, $key, $value);

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * Support mass assignment of nested locale arrays (e.g. $article->fill(['ru' => ['title' => '...']])).
     *
     * @param array<string, mixed> $attributes
     *
     * @return $this
     */
    public function fill(array $attributes)
    {
        $localeManager = $this->resolveLocaleManager();
        $knownLocales = array_keys($localeManager->all());
        $currentLocale = $localeManager->current();
        $translations = [];
        $remaining = [];

        foreach ($attributes as $key => $value) {
            if ($key === 'translations' && is_array($value)) {
                foreach ($value as $loc => $locData) {
                    $translations[$this->normalizeTranslationLocale((string) $loc)] = $locData;
                }
                continue;
            }

            if (is_string($key) && $this->isTranslatableAttribute($key)) {
                $translations[$currentLocale][$key] = $value;
                continue;
            }

            $normalizedKey = is_string($key) ? $this->normalizeTranslationLocale($key) : '';
            if ($normalizedKey !== '' && is_array($value) && in_array($normalizedKey, $knownLocales, true)) {
                $translations[$normalizedKey] = array_merge($translations[$normalizedKey] ?? [], $value);
                continue;
            }

            $remaining[$key] = $value;
        }

        parent::fill($remaining);

        if (!empty($translations)) {
            $this->fillTranslations($translations);
        }

        return $this;
    }

    /**
     * Ensure isset($model->title) works for translated attributes.
     *
     * @param string $offset
     */
    public function __isset($offset): bool
    {
        if (is_string($offset) && $this->isTranslatableAttribute($offset)) {
            return $this->getTranslation(null, $offset) !== null;
        }

        return parent::__isset($offset);
    }

    /**
     * Include resolved translated attributes in array/JSON serialization.
     *
     * @return array<string, mixed>
     */
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();
        $include = function_exists('config')
            ? (bool) config('translatable.to_array_include_translations', true)
            : true;

        if (!$include) {
            return $attributes;
        }

        $hidden = $this->getHidden();
        $visible = $this->getVisible();

        foreach ($this->getTranslatedAttributes() as $key) {
            if (in_array($key, $hidden, true)) {
                continue;
            }
            if (!empty($visible) && !in_array($key, $visible, true)) {
                continue;
            }

            $attributes[$key] = $this->getTranslation(null, $key);
        }

        return $attributes;
    }

    /**
     * Convenience helper: locate a model by localized slug.
     */
    public static function findBySlug(string $slug, ?string $locale = null, bool $withFallback = true): ?self
    {
        return static::query()->whereSlug($slug, $locale, $withFallback)->first();
    }

    /**
     * Convenience helper: locate a model by localized slug or throw ModelNotFoundException.
     */
    public static function findBySlugOrFail(string $slug, ?string $locale = null, bool $withFallback = true): self
    {
        /** @var self $model */
        $model = static::query()->whereSlug($slug, $locale, $withFallback)->firstOrFail();

        return $model;
    }

    protected function normalizeTranslationLocale(string $locale): string
    {
        return strtolower(trim(str_replace('_', '-', $locale)));
    }
}
