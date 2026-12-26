<?php

namespace LaveroAdmin\Admin\Translations\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslationStoreContract;

class TranslationRepository
{
    public const STATUS_COMPLETE = 'complete';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_MISSING = 'missing';

    protected LocaleManagerContract $locales;

    protected TranslationStoreContract $store;

    protected TranslationResolver $resolver;

    public function __construct(
        LocaleManagerContract $locales,
        TranslationStoreContract $store,
        TranslationResolver $resolver
    ) {
        $this->locales = $locales;
        $this->store = $store;
        $this->resolver = $resolver;
    }

    public function locales(): LocaleManagerContract
    {
        return $this->locales;
    }

    public function store(): TranslationStoreContract
    {
        return $this->store;
    }

    public function resolver(): TranslationResolver
    {
        return $this->resolver;
    }

    /**
     * Save translations for multiple locales atomically.
     *
     * @param array<string, array<string, mixed>|null> $translationsByLocale
     */
    public function saveMany(Model $model, array $translationsByLocale): void
    {
        $this->store->saveMany($model, $translationsByLocale);
    }

    /**
     * Compute real completion status for a locale based on attribute values,
     * never treating the mere presence of a DB row as "complete".
     *
     * @param array<int, string>|null $requiredAttributes
     *
     * @return array{status: string, filled: int, total: int, any_filled: bool, exists: bool}
     */
    public function completion(Model $model, string $locale, ?array $requiredAttributes = null): array
    {
        /** @var TranslatableContract&Model $model */
        $normalized = strtolower(trim(str_replace('_', '-', $locale)));
        $allAttributes = $model->getTranslatedAttributes();
        $required = $requiredAttributes !== null && !empty($requiredAttributes)
            ? array_values(array_unique($requiredAttributes))
            : $allAttributes;

        $row = $this->store->getForModel($model, $normalized);
        $pending = method_exists($model, 'getPendingTranslations') ? $model->getPendingTranslations() : [];
        $pendingRow = $pending[$normalized] ?? null;
        $exists = $row !== null || is_array($pendingRow);

        $read = static function (string $attr) use ($row, $pendingRow) {
            if (is_array($pendingRow) && array_key_exists($attr, $pendingRow)) {
                return $pendingRow[$attr];
            }

            return $row ? $row->getAttribute($attr) : null;
        };

        $anyFilled = false;
        foreach ($allAttributes as $attr) {
            if ($this->resolver->isFilledValue($read($attr))) {
                $anyFilled = true;
                break;
            }
        }

        $total = count($required);
        $filled = 0;
        foreach ($required as $attr) {
            if ($this->resolver->isFilledValue($read($attr))) {
                $filled++;
            }
        }

        if (!$anyFilled) {
            $status = self::STATUS_MISSING;
        } elseif ($total > 0 && $filled >= $total) {
            $status = self::STATUS_COMPLETE;
        } else {
            $status = self::STATUS_PARTIAL;
        }

        return [
            'status'     => $status,
            'filled'     => $filled,
            'total'      => $total,
            'any_filled' => $anyFilled,
            'exists'     => $exists,
        ];
    }

    /**
     * Build a locale => attributes array suitable for SSR Form Builder hydration.
     *
     * @param array<int, string>|null $fields
     *
     * @return array<string, array<string, mixed>>
     */
    public function extractValuesMap(Model $model, ?array $fields = null): array
    {
        /** @var TranslatableContract&Model $model */
        $attributes = $fields ?? $model->getTranslatedAttributes();
        $rows = $this->store->allForModel($model);
        $localeKey = $model->getLocaleKey();
        $map = [];

        foreach ($this->locales->enabled() as $code => $meta) {
            $map[$code] = [];
            foreach ($attributes as $attr) {
                $map[$code][$attr] = null;
            }
        }

        foreach ($rows as $row) {
            $code = strtolower(trim((string) $row->getAttribute($localeKey)));
            if ($code === '') {
                continue;
            }

            if (!isset($map[$code])) {
                $map[$code] = [];
            }

            foreach ($attributes as $attr) {
                $map[$code][$attr] = $row->getAttribute($attr);
            }
        }

        return $map;
    }

    /**
     * Get the list of persisted locale codes present on a model.
     *
     * @return array<int, string>
     */
    public function availableLocales(Model $model): array
    {
        /** @var TranslatableContract&Model $model */
        /** @var Collection $rows */
        $rows = $this->store->allForModel($model);
        $localeKey = $model->getLocaleKey();

        return $rows
            ->pluck($localeKey)
            ->map(static function ($code): string {
                return strtolower(trim((string) $code));
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
