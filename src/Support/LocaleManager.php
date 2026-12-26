<?php

namespace LaveroAdmin\Admin\Translations\Support;

use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Models\Locale;

class LocaleManager implements LocaleManagerContract
{
    /**
     * Optional in-memory config override (useful for standalone usage & tests).
     *
     * @var array<string, mixed>|null
     */
    protected ?array $configOverride = null;

    /**
     * Cached normalized locales for current request lifecycle.
     *
     * @var array<string, array<string, mixed>>|null
     */
    protected ?array $resolvedLocales = null;

    /**
     * Current active content locale (never touches app.locale).
     */
    protected ?string $currentLocale = null;

    /**
     * Override configuration array (primarily for testing or standalone use).
     *
     * @param array<string, mixed> $config
     */
    public function setConfig(array $config): void
    {
        $this->configOverride = $config;
        $this->resolvedLocales = null;
        $this->currentLocale = null;
    }

    public function flushCache(): void
    {
        $this->resolvedLocales = null;
        Locale::flushCache();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getConfig(): array
    {
        if ($this->configOverride !== null) {
            return $this->configOverride;
        }

        if (function_exists('config')) {
            $cfg = config('translatable', []);
            if (is_array($cfg)) {
                return $cfg;
            }
        }

        return [
            'default_locale'   => 'ru',
            'fallback_locale'  => 'ru',
            'database_locales' => false,
            'locales'          => [
                'ru' => ['name' => 'Russian', 'native_name' => 'Русский', 'flag' => 'ru', 'enabled' => true],
                'en' => ['name' => 'English', 'native_name' => 'English', 'flag' => 'gb', 'enabled' => true],
            ],
        ];
    }

    public function all(): array
    {
        if ($this->resolvedLocales !== null) {
            return $this->resolvedLocales;
        }

        $config = $this->getConfig();
        $locales = [];

        if (!empty($config['database_locales'])) {
            $dbLocales = Locale::allCached();
            if (!empty($dbLocales)) {
                $locales = $dbLocales;
            }
        }

        if (empty($locales)) {
            $raw = isset($config['locales']) && is_array($config['locales']) ? $config['locales'] : [];
            $order = 0;

            foreach ($raw as $code => $meta) {
                $normalized = $this->normalizeCode((string) $code);
                if ($normalized === '') {
                    continue;
                }

                if (is_string($meta)) {
                    $meta = ['name' => $meta, 'native_name' => $meta];
                }

                if (!is_array($meta)) {
                    continue;
                }

                $name = (string) ($meta['name'] ?? strtoupper($normalized));
                $locales[$normalized] = [
                    'code'        => $normalized,
                    'name'        => $name,
                    'native_name' => (string) ($meta['native_name'] ?? $name),
                    'flag'        => (string) ($meta['flag'] ?? $normalized),
                    'is_default'  => (bool) ($meta['is_default'] ?? ($normalized === $this->normalizeCode((string) ($config['default_locale'] ?? '')))),
                    'is_fallback' => (bool) ($meta['is_fallback'] ?? ($normalized === $this->normalizeCode((string) ($config['fallback_locale'] ?? '')))),
                    'enabled'     => array_key_exists('enabled', $meta) ? (bool) $meta['enabled'] : true,
                    'sort_order'  => isset($meta['sort_order']) ? (int) $meta['sort_order'] : $order++,
                ];
            }
        }

        return $this->resolvedLocales = $locales;
    }

    public function enabled(): array
    {
        return array_filter($this->all(), static function (array $meta): bool {
            return !empty($meta['enabled']);
        });
    }

    public function codes(): array
    {
        return array_keys($this->enabled());
    }

    public function has(string $locale): bool
    {
        $enabled = $this->enabled();

        return array_key_exists($this->normalizeCode($locale), $enabled);
    }

    public function get(string $locale): ?array
    {
        $all = $this->all();
        $code = $this->normalizeCode($locale);

        return $all[$code] ?? null;
    }

    public function defaultLocale(): string
    {
        $all = $this->enabled();

        foreach ($all as $code => $meta) {
            if (!empty($meta['is_default'])) {
                return $code;
            }
        }

        $configured = $this->normalizeCode((string) ($this->getConfig()['default_locale'] ?? ''));
        if ($configured !== '' && isset($all[$configured])) {
            return $configured;
        }

        if (!empty($all)) {
            return (string) array_key_first($all);
        }

        return $configured !== '' ? $configured : 'en';
    }

    public function fallbackLocale(): string
    {
        $all = $this->all();

        foreach ($all as $code => $meta) {
            if (!empty($meta['is_fallback'])) {
                return $code;
            }
        }

        $configured = $this->normalizeCode((string) ($this->getConfig()['fallback_locale'] ?? ''));
        if ($configured !== '' && isset($all[$configured])) {
            return $configured;
        }

        return $this->defaultLocale();
    }

    public function current(): string
    {
        if ($this->currentLocale !== null && $this->currentLocale !== '') {
            return $this->currentLocale;
        }

        return $this->defaultLocale();
    }

    public function setCurrent(string $locale): void
    {
        $normalized = $this->normalizeCode($locale);
        if ($normalized !== '') {
            $this->currentLocale = $normalized;
        }
    }

    public function resetCurrent(): void
    {
        $this->currentLocale = null;
    }

    public function withLocale(string $locale, callable $callback)
    {
        $previous = $this->currentLocale;
        $this->setCurrent($locale);

        try {
            return $callback();
        } finally {
            $this->currentLocale = $previous;
        }
    }

    /**
     * Normalize a locale code for consistent array lookups and DB storage.
     */
    public function normalizeCode(string $locale): string
    {
        return strtolower(trim(str_replace('_', '-', $locale)));
    }

    /**
     * Resolve a display label for a locale code.
     */
    public function label(string $locale, bool $native = true): string
    {
        $meta = $this->get($locale);
        if ($meta === null) {
            return strtoupper($locale);
        }

        return $native ? (string) ($meta['native_name'] ?: $meta['name']) : (string) $meta['name'];
    }

    /**
     * Convert a 2-letter flag/country code (e.g. "ru", "gb", "de") into a Unicode flag emoji.
     */
    public static function flagEmoji(string $flagCode): string
    {
        $code = strtolower(trim($flagCode));
        $aliases = [
            'en' => 'gb',
            'uk' => 'ua',
            'ja' => 'jp',
            'zh' => 'cn',
            'ko' => 'kr',
            'cs' => 'cz',
            'el' => 'gr',
            'he' => 'il',
            'kk' => 'kz',
            'be' => 'by',
        ];
        if (isset($aliases[$code])) {
            $code = $aliases[$code];
        }

        if (strlen($code) !== 2 || !ctype_alpha($code)) {
            return '';
        }

        $code = strtoupper($code);
        $first = 0x1F1E6 + (ord($code[0]) - ord('A'));
        $second = 0x1F1E6 + (ord($code[1]) - ord('A'));

        if (function_exists('mb_chr')) {
            return mb_chr($first, 'UTF-8') . mb_chr($second, 'UTF-8');
        }

        return html_entity_decode('&#' . $first . ';&#' . $second . ';', ENT_NOQUOTES, 'UTF-8');
    }
}
