<?php

namespace LaveroAdmin\Admin\Translations\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;

class TranslatableBuilder extends Builder
{
    /**
     * Temporarily disables automatic where/orderBy interception inside subqueries.
     */
    protected bool $bypassTranslationIntercept = false;

    /**
     * Resolve LocaleManager instance.
     */
    protected function resolveLocaleManager(): LocaleManagerContract
    {
        if (function_exists('app') && app()->bound(LocaleManagerContract::class)) {
            return app(LocaleManagerContract::class);
        }

        return new LocaleManager();
    }

    protected function resolveActiveLocale(?string $locale = null): string
    {
        $code = $locale !== null && trim($locale) !== ''
            ? $locale
            : $this->resolveLocaleManager()->current();

        return strtolower(trim(str_replace('_', '-', $code)));
    }

    protected function shouldInterceptColumn($column): bool
    {
        if ($this->bypassTranslationIntercept || !is_string($column)) {
            return false;
        }

        if (strpos($column, '.') !== false || strpos($column, '->') !== false || strpos($column, ' ') !== false) {
            return false;
        }

        if (function_exists('config') && !config('translatable.query.auto_intercept', true)) {
            return false;
        }

        $model = $this->getModel();
        if (!$model instanceof TranslatableContract) {
            return false;
        }

        return in_array($column, $model->getTranslatedAttributes(), true);
    }

    /**
     * Intercept bare translated column where() clauses and rewrite via whereHas('translations')
     * so JOINs never duplicate parent rows or break pagination counts.
     *
     * @param \Closure|string|array|\Illuminate\Contracts\Database\Query\Expression $column
     * @param mixed                                                                 $operator
     * @param mixed                                                                 $value
     * @param string                                                                $boolean
     *
     * @return $this
     */
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if ($this->shouldInterceptColumn($column)) {
            if (func_num_args() === 2) {
                $value = $operator;
                $operator = '=';
            }

            $searchFallback = function_exists('config')
                ? (bool) config('translatable.query.search_fallback', true)
                : true;

            return $this->whereTranslation(
                $column,
                $operator,
                $value,
                null,
                $searchFallback,
                $boolean
            );
        }

        return parent::where($column, $operator, $value, $boolean);
    }

    /**
     * Intercept bare translated column orWhere() clauses.
     *
     * @param \Closure|string|array|\Illuminate\Contracts\Database\Query\Expression $column
     * @param mixed                                                                 $operator
     * @param mixed                                                                 $value
     *
     * @return $this
     */
    public function orWhere($column, $operator = null, $value = null)
    {
        if ($this->shouldInterceptColumn($column)) {
            if (func_num_args() === 2) {
                $value = $operator;
                $operator = '=';
            }

            return $this->where($column, $operator, $value, 'or');
        }

        return parent::orWhere($column, $operator, $value);
    }

    /**
     * Intercept bare translated column orderBy() using a portable correlated scalar subquery.
     * Zero JOINs, zero duplicate rows, exact pagination on SQLite / MySQL / PostgreSQL / SQL Server.
     *
     * @param \Closure|QueryBuilder|Builder|\Illuminate\Contracts\Database\Query\Expression|string $column
     * @param string                                                                               $direction
     *
     * @return $this
     */
    public function orderBy($column, $direction = 'asc')
    {
        if ($this->shouldInterceptColumn($column)) {
            $sortFallback = function_exists('config')
                ? (bool) config('translatable.query.sort_fallback', true)
                : true;

            return $this->orderByTranslation($column, $direction, null, $sortFallback);
        }

        return parent::orderBy($column, $direction);
    }

    /**
     * Filter records by a translated attribute value using EXISTS (whereHas).
     *
     * @param mixed $operator
     * @param mixed $value
     *
     * @return $this
     */
    public function whereTranslation(
        string $attribute,
        $operator = null,
        $value = null,
        ?string $locale = null,
        ?bool $withFallback = null,
        string $boolean = 'and'
    ) {
        if ($value === null && !in_array(strtolower((string) $operator), ['=', '!=', '<>', 'is', 'is not'], true)) {
            $value = $operator;
            $operator = '=';
        }

        /** @var TranslatableContract&Model $model */
        $model = $this->getModel();
        $activeLocale = $this->resolveActiveLocale($locale);
        $useFallback = $withFallback !== null ? $withFallback : $model->shouldUseFallback($attribute);
        $fallbackLocale = strtolower(trim(str_replace('_', '-', $model->getFallbackLocale())));
        $localeKey = $model->getLocaleKey();
        $transTable = $model->getTranslationTable();
        $parentTable = $model->getTable();
        $parentKey = $model->getKeyName();
        $fk = $model->getTranslationForeignKey();

        $driver = $model->getConnection()->getDriverName();
        $normalizedOp = strtolower(trim((string) $operator));
        if ($normalizedOp === 'like' && $driver === 'pgsql') {
            $operator = 'ilike';
        }

        $method = strtolower($boolean) === 'or' ? 'orWhere' : 'where';

        return $this->{$method}(function (Builder $query) use (
            $attribute,
            $operator,
            $value,
            $activeLocale,
            $useFallback,
            $fallbackLocale,
            $localeKey,
            $transTable,
            $parentTable,
            $parentKey,
            $fk
        ): void {
            $query->whereHas('translations', function (Builder $t) use ($attribute, $operator, $value, $localeKey, $activeLocale): void {
                $t->where($localeKey, $activeLocale)
                    ->where($attribute, $operator, $value);
            });

            if ($useFallback && $fallbackLocale !== '' && $fallbackLocale !== $activeLocale) {
                $query->orWhere(function (Builder $fb) use (
                    $attribute,
                    $operator,
                    $value,
                    $activeLocale,
                    $fallbackLocale,
                    $localeKey,
                    $transTable,
                    $parentTable,
                    $parentKey,
                    $fk
                ): void {
                    $fb->whereNotExists(function (QueryBuilder $sub) use ($transTable, $parentTable, $parentKey, $fk, $localeKey, $activeLocale): void {
                        $sub->selectRaw('1')
                            ->from($transTable)
                            ->whereColumn("{$transTable}.{$fk}", "{$parentTable}.{$parentKey}")
                            ->where("{$transTable}.{$localeKey}", $activeLocale);
                    })->whereHas('translations', function (Builder $t) use ($attribute, $operator, $value, $localeKey, $fallbackLocale): void {
                        $t->where($localeKey, $fallbackLocale)
                            ->where($attribute, $operator, $value);
                    });
                });
            }
        });
    }

    /**
     * @param mixed $operator
     * @param mixed $value
     *
     * @return $this
     */
    public function orWhereTranslation(
        string $attribute,
        $operator = null,
        $value = null,
        ?string $locale = null,
        ?bool $withFallback = null
    ) {
        return $this->whereTranslation($attribute, $operator, $value, $locale, $withFallback, 'or');
    }

    /**
     * @return $this
     */
    public function whereTranslationLike(
        string $attribute,
        string $value,
        ?string $locale = null,
        ?bool $withFallback = null,
        string $boolean = 'and'
    ) {
        $pattern = (strpos($value, '%') === false) ? '%' . $value . '%' : $value;

        return $this->whereTranslation($attribute, 'like', $pattern, $locale, $withFallback, $boolean);
    }

    /**
     * @return $this
     */
    public function orWhereTranslationLike(
        string $attribute,
        string $value,
        ?string $locale = null,
        ?bool $withFallback = null
    ) {
        return $this->whereTranslationLike($attribute, $value, $locale, $withFallback, 'or');
    }

    /**
     * Sort records by a translated attribute using a correlated scalar subquery.
     *
     * @return $this
     */
    public function orderByTranslation(
        string $attribute,
        string $direction = 'asc',
        ?string $locale = null,
        ?bool $withFallback = null
    ) {
        $dir = strtolower(trim($direction)) === 'desc' ? 'desc' : 'asc';

        /** @var TranslatableContract&Model $model */
        $model = $this->getModel();
        $grammar = $this->getQuery()->getGrammar();

        $activeLocale = $this->resolveActiveLocale($locale);
        $useFallback = $withFallback !== null ? $withFallback : $model->shouldUseFallback($attribute);
        $fallbackLocale = strtolower(trim(str_replace('_', '-', $model->getFallbackLocale())));

        $transTable = $grammar->wrapTable($model->getTranslationTable());
        $parentTable = $grammar->wrapTable($model->getTable());
        $parentKey = $grammar->wrap($model->getKeyName());
        $fk = $grammar->wrap($model->getTranslationForeignKey());
        $localeCol = $grammar->wrap($model->getLocaleKey());
        $attrCol = $grammar->wrap($attribute);

        $subPrimary = "(SELECT {$transTable}.{$attrCol} FROM {$transTable} WHERE {$transTable}.{$fk} = {$parentTable}.{$parentKey} AND {$transTable}.{$localeCol} = ? LIMIT 1)";

        if ($useFallback && $fallbackLocale !== '' && $fallbackLocale !== $activeLocale) {
            $subFallback = "(SELECT {$transTable}.{$attrCol} FROM {$transTable} WHERE {$transTable}.{$fk} = {$parentTable}.{$parentKey} AND {$transTable}.{$localeCol} = ? LIMIT 1)";
            $sql = "COALESCE({$subPrimary}, {$subFallback}) {$dir}";
            $bindings = [$activeLocale, $fallbackLocale];
        } else {
            $sql = "{$subPrimary} {$dir}";
            $bindings = [$activeLocale];
        }

        return $this->orderByRaw($sql, $bindings);
    }

    /**
     * Eager load translations (optionally filtered to a specific locale list).
     *
     * @param string|array<int, string>|null $locales
     *
     * @return $this
     */
    public function withTranslation($locales = null)
    {
        if ($locales === null) {
            return $this->with('translations');
        }

        $localeList = array_map(static function ($code): string {
            return strtolower(trim(str_replace('_', '-', (string) $code)));
        }, (array) $locales);

        /** @var TranslatableContract&Model $model */
        $localeKey = $this->getModel()->getLocaleKey();

        return $this->with([
            'translations' => static function ($query) use ($localeKey, $localeList): void {
                $query->whereIn($localeKey, $localeList);
            },
        ]);
    }

    /**
     * Scope to models having a translation row in the specified locale.
     *
     * @return $this
     */
    public function translatedIn(?string $locale = null)
    {
        $activeLocale = $this->resolveActiveLocale($locale);
        $localeKey = $this->getModel()->getLocaleKey();

        return $this->whereHas('translations', static function (Builder $query) use ($localeKey, $activeLocale): void {
            $query->where($localeKey, $activeLocale);
        });
    }

    /**
     * Scope to models missing a translation row in the specified locale.
     *
     * @return $this
     */
    public function notTranslatedIn(?string $locale = null)
    {
        $activeLocale = $this->resolveActiveLocale($locale);
        $localeKey = $this->getModel()->getLocaleKey();

        return $this->whereDoesntHave('translations', static function (Builder $query) use ($localeKey, $activeLocale): void {
            $query->where($localeKey, $activeLocale);
        });
    }

    /**
     * Scope to locate a model by localized slug (with optional fallback).
     *
     * @return $this
     */
    public function whereSlug(string $slug, ?string $locale = null, bool $withFallback = true, string $column = 'slug')
    {
        return $this->whereTranslation($column, '=', $slug, $locale, $withFallback);
    }

    /**
     * Run a callback without automatic translation query interception.
     *
     * @return mixed
     */
    public function withoutTranslationIntercept(callable $callback)
    {
        $previous = $this->bypassTranslationIntercept;
        $this->bypassTranslationIntercept = true;

        try {
            return $callback($this);
        } finally {
            $this->bypassTranslationIntercept = $previous;
        }
    }
}
