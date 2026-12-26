<?php

namespace LaveroAdmin\Admin\Translations\Grid;

use Illuminate\Database\Eloquent\Model;
use LaveroAdmin\Admin\Grid\Displayers\AbstractDisplayer;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Form\FormTranslatableManager;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;
use LaveroAdmin\Admin\Translations\Support\TranslationRepository;

class TranslationStatusDisplayer extends AbstractDisplayer
{
    /**
     * Render compact per-locale completion pills (green / yellow / gray) using eager-loaded translations.
     *
     * @param array<int, string>|null $requiredAttributes
     *
     * @return string
     */
    public function display($requiredAttributes = null)
    {
        $row = $this->row;
        if (!$row instanceof Model || !$row instanceof TranslatableContract) {
            return '—';
        }

        FormTranslatableManager::ensureAssetsInjected();

        $localeManager = function_exists('app') && app()->bound(LocaleManagerContract::class)
            ? app(LocaleManagerContract::class)
            : new LocaleManager();

        $repository = function_exists('app') && app()->bound(TranslationRepository::class)
            ? app(TranslationRepository::class)
            : null;

        $enabled = $localeManager->enabled();
        $required = is_array($requiredAttributes) ? $requiredAttributes : null;
        $pills = [];

        foreach ($enabled as $code => $meta) {
            $stats = $repository !== null
                ? $repository->completion($row, $code, $required)
                : $row->translationCompletion($code, $required);

            $status = $stats['status'];
            $statusLabel = trans('lavero-admin-translations::translatable.status_' . $status);
            $title = e(($meta['native_name'] ?? strtoupper($code)) . ' — ' . $statusLabel . ' (' . $stats['filled'] . '/' . $stats['total'] . ')');

            $pills[] = sprintf(
                '<span class="lvt-grid-pill lvt-pill-%s" title="%s">%s</span>',
                e($status),
                $title,
                e(strtoupper($code))
            );
        }

        return '<div class="lvt-grid-status-pills">' . implode('', $pills) . '</div>';
    }
}
