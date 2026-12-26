<?php

namespace LaveroAdmin\Admin\Translations\Storage;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslationStoreContract;

class DatabaseTranslationStore implements TranslationStoreContract
{
    public function getForModel(Model $model, string $locale): ?Model
    {
        /** @var TranslatableContract&Model $model */
        $localeKey = $model->getLocaleKey();
        $normalized = $this->normalizeLocale($locale);

        if ($model->relationLoaded('translations')) {
            return $model->getRelation('translations')
                ->first(static function (Model $row) use ($localeKey, $normalized): bool {
                    return strtolower((string) $row->getAttribute($localeKey)) === $normalized;
                });
        }

        if (!$model->exists) {
            return null;
        }

        return $model->translations()
            ->where($localeKey, $normalized)
            ->first();
    }

    public function allForModel(Model $model): Collection
    {
        /** @var TranslatableContract&Model $model */
        if ($model->relationLoaded('translations')) {
            return $model->getRelation('translations');
        }

        if (!$model->exists) {
            return new EloquentCollection();
        }

        $rows = $model->translations()->get();
        $model->setRelation('translations', $rows);

        return $rows;
    }

    public function save(Model $model, string $locale, array $attributes): Model
    {
        /** @var TranslatableContract&Model $model */
        if (!$model->exists) {
            throw new \RuntimeException('Cannot persist translations for an unsaved model instance.');
        }

        $localeKey = $model->getLocaleKey();
        $foreignKey = $model->getTranslationForeignKey();
        $normalized = $this->normalizeLocale($locale);
        $allowed = $model->getTranslatedAttributes();

        $payload = empty($allowed)
            ? Arr::except($attributes, [$model->getKeyName(), $foreignKey, $localeKey, 'id'])
            : Arr::only($attributes, $allowed);

        /** @var Model $translation */
        $translation = $model->translations()->updateOrCreate(
            [
                $foreignKey => $model->getKey(),
                $localeKey  => $normalized,
            ],
            $payload
        );

        $this->syncLoadedRelation($model, $translation);

        return $translation;
    }

    public function saveMany(Model $model, array $translationsByLocale): void
    {
        /** @var TranslatableContract&Model $model */
        if (empty($translationsByLocale)) {
            return;
        }

        $connection = $model->getConnectionName() ?: DB::getDefaultConnection();

        DB::connection($connection)->transaction(function () use ($model, $translationsByLocale): void {
            foreach ($translationsByLocale as $locale => $attributes) {
                $normalized = $this->normalizeLocale((string) $locale);
                if ($normalized === '') {
                    continue;
                }

                if ($attributes === null) {
                    $this->delete($model, $normalized);
                    continue;
                }

                if (!is_array($attributes)) {
                    continue;
                }

                $this->save($model, $normalized, $attributes);
            }
        });
    }

    public function delete(Model $model, string $locale): bool
    {
        /** @var TranslatableContract&Model $model */
        $localeKey = $model->getLocaleKey();
        $normalized = $this->normalizeLocale($locale);

        if (!$model->exists) {
            return false;
        }

        $deleted = $model->translations()
            ->where($localeKey, $normalized)
            ->delete() > 0;

        if ($deleted && $model->relationLoaded('translations')) {
            $filtered = $model->getRelation('translations')
                ->reject(static function (Model $row) use ($localeKey, $normalized): bool {
                    return strtolower((string) $row->getAttribute($localeKey)) === $normalized;
                })
                ->values();

            $model->setRelation('translations', $filtered);
        }

        return $deleted;
    }

    public function deleteAll(Model $model): int
    {
        /** @var TranslatableContract&Model $model */
        if (!$model->exists) {
            return 0;
        }

        $count = (int) $model->translations()->delete();

        if ($model->relationLoaded('translations')) {
            $model->setRelation('translations', new EloquentCollection());
        }

        return $count;
    }

    protected function syncLoadedRelation(Model $model, Model $saved): void
    {
        if (!$model->relationLoaded('translations')) {
            return;
        }

        /** @var TranslatableContract&Model $model */
        $localeKey = $model->getLocaleKey();
        $savedLocale = $this->normalizeLocale((string) $saved->getAttribute($localeKey));

        /** @var Collection $collection */
        $collection = $model->getRelation('translations');
        $index = $collection->search(static function (Model $row) use ($localeKey, $savedLocale): bool {
            return strtolower((string) $row->getAttribute($localeKey)) === $savedLocale;
        });

        if ($index !== false) {
            $collection->put($index, $saved);
        } else {
            $collection->push($saved);
        }
    }

    protected function normalizeLocale(string $locale): string
    {
        return strtolower(trim(str_replace('_', '-', $locale)));
    }
}
