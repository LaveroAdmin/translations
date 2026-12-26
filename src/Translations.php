<?php

namespace LaveroAdmin\Admin\Translations;

use LaveroAdmin\Admin\Admin;
use LaveroAdmin\Admin\Extension;
use LaveroAdmin\Admin\Translations\Controllers\LocaleController;

class Translations extends Extension
{
    public $name = 'translations';

    public $views = __DIR__ . '/../resources/views';

    public $assets = __DIR__ . '/../resources/assets';

    public $migrations = __DIR__ . '/../database/migrations';

    /**
     * Bootstrap this package.
     *
     * @return void
     */
    public static function boot()
    {
        Admin::extend('translations', __CLASS__);

        if (static::disabled()) {
            return false;
        }

        static::registerRoutes();

        return true;
    }

    /**
     * Register routes for LaveroAdmin.
     *
     * @return void
     */
    protected static function registerRoutes()
    {
        parent::routes(function ($router) {
            /* @var \Illuminate\Routing\Router $router */
            $router->get('translations', 'LaveroAdmin\Admin\Translations\TranslationsController@index')->name('translations-index');
            $router->post('translations/save', 'LaveroAdmin\Admin\Translations\TranslationsController@save')->name('translations-save');
            $router->post('translations/add-key', 'LaveroAdmin\Admin\Translations\TranslationsController@addKey')->name('translations-add-key');
            $router->get('translations/export', 'LaveroAdmin\Admin\Translations\TranslationsController@export')->name('translations-export');
            $router->post('translations/import', 'LaveroAdmin\Admin\Translations\TranslationsController@import')->name('translations-import');

            $router->resource('translations/locales', LocaleController::class)
                ->names('admin.translations.locales');
        });
    }

    /**
     * {@inheritdoc}
     */
    public static function import()
    {
        $menuModel = config('admin.database.menu_model');

        if ($menuModel && class_exists($menuModel)) {
            $parent = $menuModel::where('title', 'Translations')->where('uri', '')->first();

            if (!$parent) {
                $existingFlat = $menuModel::where('uri', 'translations')->first();
                if ($existingFlat) {
                    $existingFlat->update([
                        'uri'  => '',
                        'icon' => 'icon-language',
                    ]);
                    $parent = $existingFlat;
                } else {
                    $maxOrder = (int) $menuModel::max('order');
                    $parent = $menuModel::create([
                        'parent_id' => 0,
                        'order'     => $maxOrder + 1,
                        'title'     => 'Translations',
                        'icon'      => 'icon-language',
                        'uri'       => '',
                    ]);
                }
            }

            $children = [
                ['title' => 'Language Files', 'uri' => 'translations', 'icon' => 'icon-language'],
                ['title' => 'Content Locales', 'uri' => 'translations/locales', 'icon' => 'icon-globe'],
            ];

            $order = (int) $menuModel::where('parent_id', $parent->getKey())->max('order');
            foreach ($children as $child) {
                $exists = $menuModel::where('uri', $child['uri'])
                    ->where('parent_id', $parent->getKey())
                    ->exists();
                if (!$exists) {
                    $menuModel::create([
                        'parent_id' => $parent->getKey(),
                        'order'     => ++$order,
                        'title'     => $child['title'],
                        'icon'      => $child['icon'],
                        'uri'       => $child['uri'],
                    ]);
                }
            }
        } else {
            parent::createMenu('Translations', '', 'icon-language', 0, [
                ['title' => 'Language Files', 'path' => 'translations', 'icon' => 'icon-language'],
                ['title' => 'Content Locales', 'path' => 'translations/locales', 'icon' => 'icon-globe'],
            ]);
        }

        parent::createPermission('Translations', 'ext.translations', 'translations*');
    }
}
