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

    protected $table = 'articles';

    protected $fillable = [
        'status',
        'author_id',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    /**
     * Attributes stored in `article_translations`.
     * Shared fields (`status`, `author_id`, `published_at`) remain on `articles`.
     *
     * @var array<int, string>
     */
    public array $translatedAttributes = [
        'title',
        'description',
        'content',
        'slug',
        'meta_title',
        'meta_description',
    ];

    /**
     * Optional per-attribute fallback override.
     *
     * @var array<string, bool>
     */
    public array $translationFallbackAttributes = [
        'title'       => true,
        'description' => true,
        'slug'        => false,
    ];
}
