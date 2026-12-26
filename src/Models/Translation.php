<?php

namespace LaveroAdmin\Admin\Translations\Models;

use Illuminate\Database\Eloquent\Model;

class Translation extends Model
{
    /**
     * @var array<int, string>
     */
    protected $guarded = [];

    /**
     * @var bool
     */
    public $timestamps = true;

    /**
     * Preserve dynamic table and connection when Eloquent spawns new instances
     * (used by eager loading, create(), updateOrCreate(), etc.).
     *
     * @param array<string, mixed> $attributes
     * @param bool                 $exists
     *
     * @return static
     */
    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);

        if (!empty($this->table)) {
            $model->setTable($this->table);
        }

        if ($this->connection !== null) {
            $model->setConnection($this->connection);
        }

        return $model;
    }

    /**
     * Preserve table/connection when cloning from query builder hydration.
     *
     * @param array<string, mixed> $attributes
     * @param string|null          $connection
     *
     * @return static
     */
    public function newFromBuilder($attributes = [], $connection = null)
    {
        $model = parent::newFromBuilder($attributes, $connection);

        if (!empty($this->table)) {
            $model->setTable($this->table);
        }

        return $model;
    }
}
