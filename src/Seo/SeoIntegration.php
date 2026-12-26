<?php

namespace LaveroAdmin\Admin\Translations\Seo;

use Illuminate\Database\Eloquent\Model;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;

class SeoIntegration
{
    /**
     * Push localized meta tags and hreflang alternates into laveroadmin/seo's SeoManager
     * when the SEO extension is installed and bound as 'lavero.seo'.
     */
    public static function applyToManager(
        Model $model,
        ?string $locale = null,
        ?callable $urlResolver = null
    ): bool {
        if (!function_exists('app') || !app()->bound('lavero.seo')) {
            return false;
        }

        $manager = app('lavero.seo');
        if (!is_object($manager)) {
            return false;
        }

        $localeManager = app()->bound(LocaleManagerContract::class)
            ? app(LocaleManagerContract::class)
            : new LocaleManager();

        $activeLocale = $locale ?: $localeManager->current();

        $seoData = [];
        if (method_exists($model, 'getLocalizedSeoData')) {
            $seoData = $model->getLocalizedSeoData($activeLocale);
        } elseif ($model instanceof TranslatableContract) {
            $metaTitle = $model->getTranslation($activeLocale, 'meta_title');
            $metaDesc = $model->getTranslation($activeLocale, 'meta_description');
            $seoData = [
                'locale'      => $activeLocale,
                'title'       => ($metaTitle !== null && trim((string) $metaTitle) !== '') ? $metaTitle : $model->getTranslation($activeLocale, 'title'),
                'description' => ($metaDesc !== null && trim((string) $metaDesc) !== '') ? $metaDesc : $model->getTranslation($activeLocale, 'description'),
                'keywords'    => $model->getTranslation($activeLocale, 'meta_keywords'),
            ];
        }

        if (!empty($seoData['title']) && method_exists($manager, 'setTitle')) {
            $manager->setTitle((string) $seoData['title']);
        }

        if (!empty($seoData['description']) && method_exists($manager, 'setDescription')) {
            $manager->setDescription((string) $seoData['description']);
        }

        if (!empty($seoData['keywords']) && method_exists($manager, 'setKeywords')) {
            $manager->setKeywords((string) $seoData['keywords']);
        }

        if (method_exists($manager, 'setOg')) {
            $og = ['og_locale' => $activeLocale];
            if (!empty($seoData['title'])) {
                $og['og_title'] = (string) $seoData['title'];
            }
            if (!empty($seoData['description'])) {
                $og['og_description'] = (string) $seoData['description'];
            }
            $manager->setOg($og);
        }

        if ($urlResolver !== null && method_exists($model, 'getAlternateUrls') && method_exists($manager, 'setAlternates')) {
            $alternates = $model->getAlternateUrls($urlResolver);
            if (!empty($alternates)) {
                $manager->setAlternates($alternates);
            }
        }

        return true;
    }
}
