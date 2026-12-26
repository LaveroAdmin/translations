<?php

namespace LaveroAdmin\Admin\Translations\Form;

use Closure;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Form\Field;

class TranslatableGroupField extends Field
{
    public const COLUMN_NAME = '__lavero_translatable_group';

    protected ?Closure $groupCallback = null;

    /**
     * @var array<string, mixed>
     */
    protected array $groupOptions = [];

    /**
     * Invoked via $form->translatable(function ($form) { ... }, $options = []).
     *
     * @param mixed                $column
     * @param array<int, mixed>    $arguments
     */
    public function __construct($column = '', $arguments = [])
    {
        parent::__construct(self::COLUMN_NAME, ['']);

        if ($column instanceof Closure) {
            $this->groupCallback = $column;
            if (isset($arguments[0]) && is_array($arguments[0])) {
                $this->groupOptions = $arguments[0];
            }
        } elseif (isset($arguments[0]) && $arguments[0] instanceof Closure) {
            $this->groupCallback = $arguments[0];
            if (isset($arguments[1]) && is_array($arguments[1])) {
                $this->groupOptions = $arguments[1];
            }
        }

        $this->setDisplay(false);
    }

    /**
     * Run the group closure and mark every newly added field as translatable.
     *
     * @return $this
     */
    public function setForm(?Form $form = null)
    {
        parent::setForm($form);

        if ($form === null || $this->groupCallback === null) {
            return $this;
        }

        $form->ignore(self::COLUMN_NAME);

        // Snapshot object IDs of fields already present before running group closure.
        $existingIds = [];
        foreach ($form->fields() as $existingField) {
            $existingIds[spl_object_id($existingField)] = true;
        }

        $closure = $this->groupCallback;
        $this->groupCallback = null;

        call_user_func($closure, $form);

        $manager = FormTranslatableManager::forForm($form);

        foreach ($form->fields() as $field) {
            if (isset($existingIds[spl_object_id($field)]) || $field === $this || $field instanceof LocaleSwitcherField) {
                continue;
            }

            if ($field instanceof Field\Divider || $field instanceof Field\Html) {
                continue;
            }

            $manager->registerField($field, $this->groupOptions);
        }

        return $this;
    }

    public function render()
    {
        return '';
    }
}
