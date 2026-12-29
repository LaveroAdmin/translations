<?php

namespace LaveroAdmin\Admin\Translations\Controllers;

use Illuminate\Support\Facades\Schema;
use LaveroAdmin\Admin\Controllers\AdminController;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Layout\Content;
use LaveroAdmin\Admin\Show;
use LaveroAdmin\Admin\Translations\Models\Locale;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;

class LocaleController extends AdminController
{
    protected function title(): string
    {
        return trans('lavero-admin-translations::translatable.locales_menu_title');
    }

    /**
     * Render the Content Locales index page, showing a setup notice if the table is not migrated yet.
     *
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function index(Content $content)
    {
        $locale = new Locale();
        $table = $locale->getTable();

        try {
            $tableExists = Schema::connection($locale->getConnectionName())->hasTable($table);
        } catch (\Throwable $e) {
            $tableExists = false;
        }

        if (!$tableExists) {
            $title = e(trans('lavero-admin-translations::translatable.locales_table_missing_title'));
            $body = e(trans('lavero-admin-translations::translatable.locales_table_missing_body', ['table' => $table]));
            $hint = e(trans('lavero-admin-translations::translatable.locales_table_missing_hint'));

            $html = <<<HTML
<div class="card">
    <div class="card-body">
        <div class="alert alert-warning mb-0" role="alert">
            <h5 class="alert-heading mb-2">{$title}</h5>
            <p class="mb-2">{$body}</p>
            <p class="mb-2"><code class="la-code">php artisan migrate</code></p>
            <p class="mb-0 small text-muted">{$hint}</p>
        </div>
    </div>
</div>
HTML;

            return $content
                ->title($this->title())
                ->description($this->description['index'] ?? trans('admin.list'))
                ->body($html);
        }

        return parent::index($content);
    }

    protected function grid(): Grid
    {
        $grid = new Grid(new Locale());
        $grid->model()->orderBy('sort_order')->orderBy('id');

        $grid->column('id', 'ID')->sortable();
        $grid->column('code', trans('lavero-admin-translations::translatable.locale_code'))
            ->display(function ($code): string {
                $flag = LocaleManager::flagEmoji((string) ($this->flag ?: $code));

                return trim($flag . ' <strong>' . e(strtoupper((string) $code)) . '</strong>');
            })
            ->sortable();
        $grid->column('name', trans('lavero-admin-translations::translatable.locale_name'))->sortable();
        $grid->column('native_name', trans('lavero-admin-translations::translatable.locale_native_name'));
        $grid->column('is_default', trans('lavero-admin-translations::translatable.locale_is_default'))->bool();
        $grid->column('is_fallback', trans('lavero-admin-translations::translatable.locale_is_fallback'))->bool();
        $grid->column('enabled', trans('lavero-admin-translations::translatable.locale_enabled'))->switch();
        $grid->column('sort_order', trans('lavero-admin-translations::translatable.locale_sort_order'))->sortable()->text();

        $grid->quickSearch('code', 'name', 'native_name');

        return $grid;
    }

    protected function detail($id): Show
    {
        $show = new Show(Locale::findOrFail($id));

        $show->field('id', 'ID');
        $show->field('code', trans('lavero-admin-translations::translatable.locale_code'));
        $show->field('name', trans('lavero-admin-translations::translatable.locale_name'));
        $show->field('native_name', trans('lavero-admin-translations::translatable.locale_native_name'));
        $show->field('flag', trans('lavero-admin-translations::translatable.locale_flag'));
        $show->field('is_default', trans('lavero-admin-translations::translatable.locale_is_default'))->as(function ($v): string {
            return $v ? 'Yes' : 'No';
        });
        $show->field('is_fallback', trans('lavero-admin-translations::translatable.locale_is_fallback'))->as(function ($v): string {
            return $v ? 'Yes' : 'No';
        });
        $show->field('enabled', trans('lavero-admin-translations::translatable.locale_enabled'))->as(function ($v): string {
            return $v ? 'Yes' : 'No';
        });
        $show->field('sort_order', trans('lavero-admin-translations::translatable.locale_sort_order'));

        return $show;
    }

    protected function form(): Form
    {
        $form = new Form(new Locale());

        $localeModel = new Locale();
        $connection = $localeModel->getConnectionName();
        $uniqueTarget = (is_string($connection) && $connection !== '')
            ? $connection . '.' . $localeModel->getTable()
            : $localeModel->getTable();

        $form->text('code', trans('lavero-admin-translations::translatable.locale_code'))
            ->creationRules(['required', 'string', 'max:16', 'unique:' . $uniqueTarget . ',code'])
            ->updateRules(['required', 'string', 'max:16', 'unique:' . $uniqueTarget . ',code,{{id}}'])
            ->help(trans('lavero-admin-translations::translatable.locale_code_help'));

        $form->text('name', trans('lavero-admin-translations::translatable.locale_name'))
            ->rules(['required', 'string', 'max:100']);

        $form->text('native_name', trans('lavero-admin-translations::translatable.locale_native_name'))
            ->rules(['nullable', 'string', 'max:100']);

        $form->text('flag', trans('lavero-admin-translations::translatable.locale_flag'))
            ->rules(['nullable', 'string', 'max:16'])
            ->help(trans('lavero-admin-translations::translatable.locale_flag_help'));

        $form->switch('is_default', trans('lavero-admin-translations::translatable.locale_is_default'))->default(0);
        $form->switch('is_fallback', trans('lavero-admin-translations::translatable.locale_is_fallback'))->default(0);
        $form->switch('enabled', trans('lavero-admin-translations::translatable.locale_enabled'))->default(1);
        $form->number('sort_order', trans('lavero-admin-translations::translatable.locale_sort_order'))->default(0);

        $form->saving(static function (Form $form): void {
            if ($form->code !== null) {
                $form->code = strtolower(trim(str_replace('_', '-', (string) $form->code)));
            }
            if ($form->flag !== null) {
                $form->flag = strtolower(trim((string) $form->flag));
            }
        });

        return $form;
    }
}
