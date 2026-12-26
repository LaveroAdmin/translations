<?php

namespace LaveroAdmin\Admin\Translations\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;

class UniqueTranslation implements Rule
{
    protected string $table;

    protected string $column;

    protected string $locale;

    protected string $localeColumn;

    /**
     * @var mixed
     */
    protected $ignoreId = null;

    protected string $ignoreColumn = 'id';

    protected ?string $connection = null;

    /**
     * Create a new unique-within-locale translation rule.
     *
     * @param string      $tableOrModel Translation table name or FQCN/instance of a Translatable model
     * @param string      $column       Translated column to check (e.g. 'slug')
     * @param string      $locale       Locale code to scope uniqueness to
     * @param string|null $localeColumn Locale column name (defaults to config or 'locale')
     */
    public function __construct(
        string $tableOrModel,
        string $column,
        string $locale,
        ?string $localeColumn = null
    ) {
        if (class_exists($tableOrModel) && is_subclass_of($tableOrModel, Model::class)) {
            $instance = new $tableOrModel();
            if ($instance instanceof TranslatableContract) {
                $this->table = $instance->getTranslationTable();
                $this->localeColumn = $localeColumn ?: $instance->getLocaleKey();
                $this->ignoreColumn = $instance->getTranslationForeignKey();
                $this->connection = $instance->getConnectionName();
            } else {
                $this->table = $instance->getTable();
                $this->localeColumn = $localeColumn ?: 'locale';
                $this->connection = $instance->getConnectionName();
            }
        } else {
            $this->table = $tableOrModel;
            $this->localeColumn = $localeColumn ?: (string) (function_exists('config') ? config('translatable.locale_column', 'locale') : 'locale');
        }

        $this->column = $column;
        $this->locale = strtolower(trim(str_replace('_', '-', $locale)));
    }

    /**
     * Ignore an existing parent model (or specific row) during update validation.
     *
     * @param mixed       $id
     * @param string|null $column
     *
     * @return $this
     */
    public function ignore($id, ?string $column = null): self
    {
        $this->ignoreId = $id;
        if ($column !== null && $column !== '') {
            $this->ignoreColumn = $column;
        }

        return $this;
    }

    public function connection(?string $connection): self
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * @param string $attribute
     * @param mixed  $value
     */
    public function passes($attribute, $value): bool
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $query = DB::connection($this->connection)
            ->table($this->table)
            ->where($this->localeColumn, $this->locale)
            ->where($this->column, (string) $value);

        if ($this->ignoreId !== null && $this->ignoreId !== '') {
            $query->where($this->ignoreColumn, '!=', $this->ignoreId);
        }

        return !$query->exists();
    }

    public function message(): string
    {
        $msg = trans('lavero-admin-translations::translatable.locale_unique_error', [
            'attribute' => $this->column,
            'locale'    => strtoupper($this->locale),
        ]);

        if ($msg === 'lavero-admin-translations::translatable.locale_unique_error') {
            return "This {$this->column} is already used for the " . strtoupper($this->locale) . ' locale.';
        }

        return $msg;
    }
}
