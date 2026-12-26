<?php

namespace App\Admin\Controllers;

use App\Models\Article;
use LaveroAdmin\Admin\Controllers\AdminController;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Show;
use LaveroAdmin\Admin\Translations\Rules\UniqueTranslation;

class ArticleController extends AdminController
{
    protected $title = 'Articles';

    protected function grid(): Grid
    {
        $grid = new Grid(new Article());

        $grid->localeSwitcher();

        $grid->column('id', 'ID')->sortable();
        $grid->column('title', 'Title')
            ->translatable(['show_fallback_badge' => true])
            ->sortable()
            ->filter('like');
        $grid->column('slug', 'Slug')->translatable();
        $grid->translationStatus('Languages', ['title', 'slug']);
        $grid->column('status', 'Status')->using([
            'draft'     => 'Draft',
            'published' => 'Published',
        ])->label([
            'draft'     => 'warning',
            'published' => 'success',
        ]);
        $grid->column('created_at', 'Created')->sortable();

        $grid->quickSearch('title', 'slug');

        $grid->filter(static function (Grid\Filter $filter): void {
            $filter->translatableLike('title', 'Title');
            $filter->translatableEqual('slug', 'Slug');
            $filter->equal('status', 'Status')->select([
                'draft'     => 'Draft',
                'published' => 'Published',
            ]);
        });

        return $grid;
    }

    protected function detail($id): Show
    {
        $show = new Show(Article::with('translations')->findOrFail($id));

        $show->field('id', 'ID');
        $show->field('title', 'Title');
        $show->field('description', 'Description');
        $show->field('slug', 'Slug');
        $show->field('status', 'Status');
        $show->field('created_at', 'Created');

        return $show;
    }

    protected function form(): Form
    {
        $form = new Form(new Article());

        // Option 1: Grouped translatable block (renders ONE unified switcher at top)
        $form->translatable(function (Form $form): void {
            $form->text('title', 'Title')->rules('required|max:255');
            $form->textarea('description', 'Description');
            $form->ckeditor('content', 'Content'); // or $form->tiptap('content', 'Content')
            $form->text('slug', 'Slug')
                ->rules('nullable|max:191|unique:article_translations,slug,{{id}},article_id,locale,{{locale}}');
            $form->text('meta_title', 'Meta Title');
            $form->textarea('meta_description', 'Meta Description');
        });

        // Option 2: Per-field fluent API (equivalent architecture & switcher)
        // $form->text('title', 'Title')->translatable()->rules('required');

        // Shared non-translated fields stay fixed regardless of selected language
        $form->select('status', 'Status')->options([
            'draft'     => 'Draft',
            'published' => 'Published',
        ])->default('draft');
        $form->datetime('published_at', 'Published At');

        return $form;
    }
}
