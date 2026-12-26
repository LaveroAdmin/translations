<?php

namespace LaveroAdmin\Admin\Translations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Locale extends Model
{
    public const CACHE_KEY = 'lavero_translatable_locales';

    protected $guarded = ['id'];

    protected $casts = [
        'is_default'  => 'bool',
        'is_fallback' => 'bool',
        'enabled'     => 'bool',
        'sort_order'  => 'int',
    ];

    /**
     * Create a new Eloquent model instance using the admin database connection.
     *
     * @param array<string, mixed> $attributes Initial model attributes.
     */
    public function __construct(array $attributes = [])
    {
        if (function_exists('config')) {
            $connection = config('admin.database.connection') ?: config('database.default');
            if (is_string($connection) && $connection !== '') {
                $this->setConnection($connection);
            }
        }

        parent::__construct($attributes);
    }

    public function getTable(): string
    {
        return (string) config('translatable.database_locales_table', 'translatable_locales');
    }

    protected static function booted(): void
    {
        static::saved(static function (self $locale): void {
            if ($locale->is_default) {
                static::query()
                    ->whereKeyNot($locale->getKey())
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            if ($locale->is_fallback) {
                static::query()
                    ->whereKeyNot($locale->getKey())
                    ->where('is_fallback', true)
                    ->update(['is_fallback' => false]);
            }

            static::flushCache();
        });

        static::deleted(static function (): void {
            static::flushCache();
        });
    }

    /**
     * Load all locales from database using permanent cache when table exists.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function allCached(): array
    {
        try {
            $instance = new static();
            if (!Schema::connection($instance->getConnectionName())->hasTable($instance->getTable())) {
                return [];
            }

            $cached = Cache::rememberForever(self::CACHE_KEY, static function (): array {
                return static::query()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(static function (self $row): array {
                        $code = strtolower(trim((string) $row->code));

                        return [
                            $code => [
                                'code'        => $code,
                                'name'        => (string) $row->name,
                                'native_name' => (string) ($row->native_name ?: $row->name),
                                'flag'        => (string) ($row->flag ?: $code),
                                'is_default'  => (bool) $row->is_default,
                                'is_fallback' => (bool) $row->is_fallback,
                                'enabled'     => (bool) $row->enabled,
                                'sort_order'  => (int) $row->sort_order,
                            ],
                        ];
                    })
                    ->all();
            });

            return is_array($cached) ? $cached : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function flushCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // Ignore cache driver issues during early bootstrap/CLI.
        }
    }
}
