<?php

namespace LaveroAdmin\Admin\Translations\Grid;

use LaveroAdmin\Admin\Grid\Filter\AbstractFilter;

class TranslatableLikeFilter extends AbstractFilter
{
    protected $locale = null;

    protected $withFallback = null;

    public function __construct($column, $label = '', ?string $locale = null, ?bool $withFallback = null)
    {
        parent::__construct($column, $label);
        $this->locale = $locale;
        $this->withFallback = $withFallback;
    }

    public function locale(string $locale): self
    {
        $this->locale = $locale;

        return $this;
    }

    public function withoutFallback(): self
    {
        $this->withFallback = false;

        return $this;
    }

    protected function buildCondition()
    {
        $value = (string) $this->value;
        $pattern = strpos($value, '%') === false ? '%' . $value . '%' : $value;

        return [
            'whereTranslationLike' => [
                $this->column,
                $pattern,
                $this->locale,
                $this->withFallback,
            ],
        ];
    }
}
