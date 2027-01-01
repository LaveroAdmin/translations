# LaveroAdmin Translations & Multilingual Content

Unified official localization extension (`laveroadmin/translations`) for **LaveroAdmin** and **Laravel Eloquent**.

Combines two complementary tools in one package:

1. **Language Files Manager** — side-by-side editor for PHP (`lang/{locale}/*.php`) and JSON (`lang/{locale}.json`) interface localization files with missing keys detection, progress metrics, and JSON export/import.
2. **Multilingual Eloquent Content** — dedicated `{model}_translations` tables, Artisan migration generators, a **single unified Form Builder language switcher** (no per-language tabs, no page reload), JOIN-free Grid sorting/filtering/search, explicit fallback resolver, Content Locales admin UI, and SEO integration.

---

## Requirements & Compatibility

- **PHP:** `>= 8.0`
- **Laravel:** `^7.0 | ^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0`
- **LaveroAdmin:** `^1.0`

---

## Installation

```bash
composer require laveroadmin/translations
```

Publish configuration (`config/translatable.php`):

```bash
php artisan vendor:publish --tag=lavero-admin-translations-config
```

Create the optional `translatable_locales` table and import the admin menu (**Translations -> Language Files / Content Locales**):

```bash
php artisan migrate
php artisan admin:import translations
```

Optional publish tags:

```bash
php artisan admin:publish translations
php artisan vendor:publish --tag=lavero-admin-translations-views
php artisan vendor:publish --tag=lavero-admin-translations-lang
php artisan vendor:publish --tag=lavero-admin-translations-assets
php artisan vendor:publish --tag=lavero-admin-translations-migrations
```

---

## Part 1: Language Files Manager (`/admin/translations`)

- Side-by-side comparison of source and target locales.
- Edits nested PHP arrays (`lang/{locale}/*.php`), published extension language files (`lang/vendor/{namespace}/{locale}/*.php`, shown as `vendor/{namespace}/{group}`), and root JSON files (`lang/{locale}.json`) with atomic file writes.
- Progress metrics showing total, translated, and missing keys.
- Filter by untranslated keys and live search.
- Add new keys directly from the UI.
- Export and import translation groups as JSON.

---

## Part 2: Multilingual Eloquent Content

### Configuration (`config/translatable.php`)

Content locales are completely independent from `app.locale` and `app.fallback_locale`:

```php
return [
    'default_locale'  => 'ru',
    'fallback_locale' => 'ru',

    'locales' => [
        'ru' => ['name' => 'Russian', 'native_name' => 'Русский', 'flag' => 'ru', 'enabled' => true],
        'en' => ['name' => 'English', 'native_name' => 'English', 'flag' => 'gb', 'enabled' => true],
        'de' => ['name' => 'German',  'native_name' => 'Deutsch', 'flag' => 'de', 'enabled' => true],
    ],

    'fallback' => [
        'enabled'          => true,
        'empty_as_missing' => false,
    ],

    'database_locales'       => true,
    'database_locales_table' => 'translatable_locales',
];
```

You can also manage content locales in the admin panel at `/admin/translations/locales` (cached via `Cache::rememberForever()` with automatic invalidation).

### Connecting a Model

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Seo\HasTranslatableSeo;
use LaveroAdmin\Admin\Translations\Traits\Translatable;

class Article extends Model implements TranslatableContract
{
    use SoftDeletes;
    use Translatable;
    use HasTranslatableSeo;

    protected $fillable = ['status', 'author_id'];

    public array $translatedAttributes = [
        'title',
        'description',
        'content',
        'slug',
        'meta_title',
        'meta_description',
    ];
}
```

### Generating Migrations

```bash
php artisan translatable:make-migrations
php artisan translatable:make-migration Article
php artisan translatable:make-migration Article --table=custom_article_translations
php artisan translatable:make-migration Article --dry-run
php artisan translatable:make-migration Article --add-columns
php artisan translatable:make-migration Article --anonymous
php artisan translatable:make-migration Article --force

php artisan migrate
```

No DDL is executed automatically at runtime. Existing migrations are never overwritten without `--force`.

### Eloquent API

```php
$article->translate('ru')->title;
$article->getTranslation('en', 'title');
$article->getTranslation('de', 'title', false);
$article->setTranslation('en', 'title', 'Article title');
$article->hasTranslation('en');
$article->availableLocales();
$article->translations;

// Atomic batch save
$article->saveTranslations([
    'ru' => ['title' => 'Привет', 'slug' => 'privet'],
    'en' => ['title' => 'Hello', 'slug' => 'hello'],
]);

// Eager loading (zero N+1)
$articles = Article::with('translations')->get();

// JOIN-free querying & sorting
$articles = Article::query()
    ->where('title', 'like', '%Laravel%')
    ->orderBy('title', 'asc')
    ->paginate(20);
```

### Form Builder Integration

Both APIs share one architecture and render a **single unified language switcher** above the form (no per-language tabs, live green/yellow/gray completion badges based on required fields, copy-from-locale, state preserved across `RU → EN → RU`, pure Vanilla JS without jQuery, atomic transaction saving):

```php
// Grouped API
$form->translatable(function (Form $form) {
    $form->text('title', 'Title')->rules('required');
    $form->textarea('description', 'Description');
    $form->ckeditor('content', 'Content'); // or $form->tiptap('content', 'Content')
    $form->text('slug', 'Slug');
});

// Or fluent per-field API
$form->text('title', 'Title')->translatable()->rules('required');

// Shared field stays fixed across languages
$form->select('status', 'Status')->options([
    'draft'     => 'Draft',
    'published' => 'Published',
]);
```

Register custom JS field adapters:

```php
use LaveroAdmin\Admin\Translations\Form\FieldAdapterRegistry;

FieldAdapterRegistry::register(\App\Admin\Fields\MyEditor::class, 'my-editor');
```

### Grid Integration

```php
$grid->localeSwitcher();
$grid->column('title', 'Title')
    ->translatable(['show_fallback_badge' => true])
    ->sortable()
    ->filter('like');
$grid->translationStatus('Languages', ['title', 'slug']);
$grid->quickSearch('title', 'slug');

$grid->filter(function (Grid\Filter $filter) {
    $filter->translatableLike('title', 'Title');
    $filter->translatableEqual('slug', 'Slug');
});
```

Translations are automatically eager-loaded via `Grid::init()`. Sorting uses correlated scalar subqueries so pagination totals remain exact without JOIN duplicates.

### Fallback

Explicitly distinguishes `filled`, `empty`, and `missing` states:
- Missing translation row falls back to `fallback_locale` (when enabled).
- Existing row with empty value stays empty by default (configurable via `translatable.fallback.empty_as_missing = true`).
- Override per model (`$useTranslationFallback`) or per field (`$translationFallbackAttributes`).

### SEO & Localized URLs

```php
$article = Article::findBySlug('laravel-guide', 'en');

$rule = (new \LaveroAdmin\Admin\Translations\Rules\UniqueTranslation(Article::class, 'slug', 'en'))
    ->ignore($article->id);

$seo = $article->getLocalizedSeoData('en');
$alternates = $article->getAlternateUrls(fn (string $locale, ?string $slug) => route('articles.show', [$locale, $slug]));

// Soft integration with laveroadmin/seo
\LaveroAdmin\Admin\Translations\Seo\SeoIntegration::applyToManager(
    $article,
    'en',
    fn (string $locale, ?string $slug) => route('articles.show', [$locale, $slug])
);
```

See full examples in [`examples/Article.php`](examples/Article.php) and [`examples/ArticleController.php`](examples/ArticleController.php).

---

## Testing

```bash
./vendor/bin/phpunit
```

---

## License

MIT License. See [LICENSE](LICENSE).
