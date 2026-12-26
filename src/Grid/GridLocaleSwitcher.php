<?php

namespace LaveroAdmin\Admin\Translations\Grid;

use Illuminate\Support\Arr;
use LaveroAdmin\Admin\Grid\Tools\AbstractTool;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Form\FormTranslatableManager;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;

class GridLocaleSwitcher extends AbstractTool
{
    protected string $queryKey;

    public function __construct(?string $queryKey = null)
    {
        $this->queryKey = $queryKey ?: (string) (function_exists('config')
            ? config('translatable.grid.locale_query_key', '_locale')
            : '_locale');
    }

    public function render()
    {
        FormTranslatableManager::ensureAssetsInjected();

        $localeManager = function_exists('app') && app()->bound(LocaleManagerContract::class)
            ? app(LocaleManagerContract::class)
            : new LocaleManager();

        $active = $localeManager->current();
        $locales = [];
        $currentQuery = function_exists('request') ? request()->query() : [];

        foreach ($localeManager->enabled() as $code => $meta) {
            $query = array_merge($currentQuery, [$this->queryKey => $code]);
            Arr::forget($query, ['_pjax', 'page']);

            $url = function_exists('request')
                ? request()->url() . '?' . http_build_query($query)
                : '?' . http_build_query($query);

            $locales[$code] = [
                'code'       => $code,
                'short'      => strtoupper($code),
                'label'      => (string) ($meta['native_name'] ?? $meta['name'] ?? strtoupper($code)),
                'flag_emoji' => LocaleManager::flagEmoji((string) ($meta['flag'] ?? $code)),
                'url'        => $url,
                'active'     => $code === $active,
            ];
        }

        return view('lavero-admin-translations::grid.locale-switcher', [
            'locales' => $locales,
            'active'  => $active,
        ])->render();
    }
}
