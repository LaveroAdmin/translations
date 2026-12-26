<?php

namespace LaveroAdmin\Admin\Translations\Grid;

use Illuminate\Database\Eloquent\Model;
use LaveroAdmin\Admin\Grid\Displayers\AbstractDisplayer;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;

class TranslatableDisplayer extends AbstractDisplayer
{
    /**
     * Display translated attribute for current (or specified) content locale with fallback support.
     *
     * Usage:
     *   $grid->column('title')->translatable();
     *   $grid->column('title')->translatable('en');
     *   $grid->column('title')->translatable(['fallback' => false, 'empty' => 'N/A', 'show_fallback_badge' => true]);
     *
     * @param string|array<string, mixed>|null $localeOrOptions
     *
     * @return string
     */
    public function display($localeOrOptions = null)
    {
        $row = $this->row;
        if (!$row instanceof Model || !$row instanceof TranslatableContract) {
            return (string) ($this->value ?? '');
        }

        $options = is_array($localeOrOptions)
            ? $localeOrOptions
            : ($localeOrOptions !== null ? ['locale' => (string) $localeOrOptions] : []);

        $locale = isset($options['locale']) ? (string) $options['locale'] : $this->resolveLocale();
        $fallback = array_key_exists('fallback', $options) ? (bool) $options['fallback'] : null;
        $empty = array_key_exists('empty', $options)
            ? (string) $options['empty']
            : (string) (function_exists('config') ? config('translatable.grid.empty_placeholder', '—') : '—');
        $showFallbackBadge = array_key_exists('show_fallback_badge', $options)
            ? (bool) $options['show_fallback_badge']
            : (bool) (function_exists('config') ? config('translatable.grid.show_fallback_badge', false) : false);

        $columnName = $this->getName();
        $resolved = $row->getTranslationWithMeta($locale, $columnName, $fallback);
        $value = $resolved['value'];

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return $empty;
        }

        $escaped = e(is_array($value) ? implode(', ', $value) : (string) $value);

        if ($showFallbackBadge && !empty($resolved['is_fallback']) && !empty($resolved['locale'])) {
            $fbCode = strtoupper((string) $resolved['locale']);
            $title = e(trans('lavero-admin-translations::translatable.fallback_badge', ['locale' => $fbCode]));

            return $escaped . ' <span class="lvt-grid-fallback-tag" title="' . $title . '">' . e($fbCode) . '</span>';
        }

        return $escaped;
    }

    protected function resolveLocale(): string
    {
        if (function_exists('app') && app()->bound(LocaleManagerContract::class)) {
            return app(LocaleManagerContract::class)->current();
        }

        return (new LocaleManager())->current();
    }
}
