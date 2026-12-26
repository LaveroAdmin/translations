<?php

namespace LaveroAdmin\Admin\Translations\Seo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait HasTranslatableSeo
{
    /**
     * Resolve localized SEO metadata for the given (or current) content locale,
     * applying per-field fallback when enabled on the model/config.
     *
     * @return array<string, mixed>
     */
    public function getLocalizedSeoData(?string $locale = null): array
    {
        $activeLocale = $locale ?: $this->resolveLocaleManager()->current();

        $metaTitle = $this->getTranslationWithMeta($activeLocale, 'meta_title');
        $titleFallback = $this->getTranslationWithMeta($activeLocale, 'title');
        $metaDescription = $this->getTranslationWithMeta($activeLocale, 'meta_description');
        $descFallback = $this->getTranslationWithMeta($activeLocale, 'description');
        $metaKeywords = $this->isTranslatableAttribute('meta_keywords')
            ? $this->getTranslationWithMeta($activeLocale, 'meta_keywords')
            : ['value' => $this->getAttribute('meta_keywords'), 'locale' => $activeLocale, 'is_fallback' => false];
        $slug = $this->isTranslatableAttribute('slug')
            ? $this->getTranslationWithMeta($activeLocale, 'slug')
            : ['value' => $this->getAttribute('slug'), 'locale' => $activeLocale, 'is_fallback' => false];

        $resolvedTitle = ($metaTitle['value'] !== null && trim((string) $metaTitle['value']) !== '')
            ? $metaTitle
            : $titleFallback;

        $resolvedDesc = ($metaDescription['value'] !== null && trim((string) $metaDescription['value']) !== '')
            ? $metaDescription
            : $descFallback;

        return [
            'locale'      => $activeLocale,
            'title'       => $resolvedTitle['value'],
            'description' => $resolvedDesc['value'],
            'keywords'    => $metaKeywords['value'],
            'slug'        => $slug['value'],
            'is_fallback' => (bool) (
                !empty($resolvedTitle['is_fallback'])
                || !empty($resolvedDesc['is_fallback'])
                || !empty($slug['is_fallback'])
            ),
        ];
    }

    /**
     * Build hreflang alternate URL map for all available translations of this model.
     *
     * @param callable $urlResolver fn (string $locale, string|null $slug, self $model): string
     *
     * @return array<string, string>
     */
    public function getAlternateUrls(callable $urlResolver, bool $includeXDefault = true): array
    {
        $alternates = [];
        $available = $this->availableLocales();
        $fallback = $this->getFallbackLocale();

        foreach ($available as $locale) {
            $slug = $this->isTranslatableAttribute('slug')
                ? $this->getTranslation($locale, 'slug', false)
                : $this->getAttribute('slug');

            $url = (string) call_user_func($urlResolver, $locale, $slug, $this);
            if ($url !== '') {
                $alternates[$locale] = $url;
            }
        }

        if ($includeXDefault && isset($alternates[$fallback])) {
            $alternates['x-default'] = $alternates[$fallback];
        }

        return $alternates;
    }

    /**
     * Explicit opt-in helper to generate a unique localized slug for a given locale.
     * Never mutates URLs automatically.
     */
    public function generateUniqueSlug(string $source, string $locale, string $column = 'slug'): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'item';
        }

        $code = strtolower(trim(str_replace('_', '-', $locale)));
        $table = $this->getTranslationTable();
        $localeCol = $this->getLocaleKey();
        $fk = $this->getTranslationForeignKey();
        $connection = $this->getConnectionName();

        $candidate = $base;
        $suffix = 1;

        while (true) {
            $query = DB::connection($connection)
                ->table($table)
                ->where($localeCol, $code)
                ->where($column, $candidate);

            if ($this->exists) {
                $query->where($fk, '!=', $this->getKey());
            }

            if (!$query->exists()) {
                return $candidate;
            }

            $candidate = $base . '-' . (++$suffix);
        }
    }

    /**
     * Compatible hook with laveroadmin/seo's HasSeo::getSeoData().
     *
     * @return array<string, mixed>
     */
    public function getSeoData(): array
    {
        $localized = $this->getLocalizedSeoData();

        return array_filter([
            'title'       => $localized['title'] ?? null,
            'description' => $localized['description'] ?? null,
            'keywords'    => $localized['keywords'] ?? null,
            'og_locale'   => $localized['locale'] ?? null,
        ], static function ($value): bool {
            return $value !== null && $value !== '';
        });
    }
}
